<?php

namespace App\Services;

use App\Enums\AccionAuditoria;
use App\Models\CambioUsuarioHc;
use App\Models\IdentidadUsuarioHc;
use App\Models\UsuarioHc;
use App\Notifications\FallecidaConEstadiaActiva;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * DOC-26 (plan D7): los guardados de una ficha, con historial y auditoría.
 * UHC-12 deja la identificación y el estado vital; UHC-09 y UHC-14 agregan la
 * foto y la caracterización con este mismo servicio.
 */
class FichasUsuariosHc
{
    /** Los campos de la identificación que se corrigen, con la etiqueta que va al historial y a la auditoría. */
    public const IDENTIFICACION = [
        'tipo_documento' => 'Tipo de documento',
        'numero_documento' => 'Número de documento',
        'numero_ficha' => 'Número de ficha',
        'primer_nombre' => 'Primer nombre',
        'segundo_nombre' => 'Segundo nombre',
        'primer_apellido' => 'Primer apellido',
        'segundo_apellido' => 'Segundo apellido',
        'alias' => 'Alias',
        'estado_vital' => 'Estado vital',
        'fecha_fallecimiento' => 'Fecha de fallecimiento',
    ];

    public function __construct(private readonly Auditor $auditor, private readonly ContextoDependencia $contexto) {}

    /**
     * Corrige la identificación y el estado vital desde el formulario. Autoriza, comprueba la
     * revisión, compara, exige el motivo y guarda, todo en una transacción. Devuelve las
     * etiquetas de lo que cambió; sin cambios no escribe nada y devuelve [].
     * El componente de registro no se toca (CA-20).
     *
     * @param  array<string, mixed>  $datos  los campos de IDENTIFICACION que llegaron del formulario
     * @return list<string>
     */
    public function corregir(UsuarioHc $ficha, array $datos, int $revision, ?string $motivo): array
    {
        Gate::authorize('update', $ficha);

        return DB::transaction(function () use ($ficha, $datos, $revision, $motivo) {
            $this->exigirRevision($ficha, $revision);

            $nuevos = $this->nuevosValores($ficha, $datos);
            if (array_key_exists('estado_vital', $nuevos)) {
                $this->exigirEstado($nuevos['estado_vital']);
            }
            $filas = $this->comparar($ficha, $nuevos);
            if ($filas === []) {
                return [];
            }

            $motivo = $this->exigirMotivo($motivo);

            // Atómico en cualquier motor: si otra persona guardó entre la apertura y ahora, da 0.
            if (UsuarioHc::whereKey($ficha->getKey())->where('revision', $revision)->increment('revision') === 0) {
                $this->rechazarRevision();
            }

            $antes = ['nombre' => $ficha->nombre_completo, 'documento' => $ficha->numero_documento,
                'tipo' => $ficha->tipo_documento, 'ficha' => $ficha->numero_ficha];

            if (isset($nuevos['tipo_documento']) && $nuevos['tipo_documento'] !== $ficha->tipo_documento) {
                $ficha->tipo_documento_texto = config("repositorio.usuarios_hc.tipos_documento.opciones.{$nuevos['tipo_documento']}");
            }
            $ficha->forceFill($nuevos + ['revision' => $revision + 1, 'actualizado_por' => auth()->id()])->save();

            $this->guardarIdentidades($ficha, $antes);
            $this->historial($ficha, $filas, $motivo);

            // CA-26: no se egresa; se avisa para que lo haga quien corresponde.
            if ($ficha->wasChanged('estado_vital') && $ficha->estaFallecida()
                && $estadia = $ficha->estadiaActiva()->first()) {
                FallecidaConEstadiaActiva::enviar($ficha, $estadia);
            }

            return $this->auditar($ficha, array_column($filas, 'etiqueta'), $motivo);
        });
    }

    /**
     * Para quien ya autorizó y ya bloqueó la ficha (DOC-27 al registrar, corregir, reabrir o anular
     * una estadía; plan D7). No autoriza ni compara la revisión del formulario: corre en la
     * transacción de quien llama. «Viva» deja la fecha en nulo. Si nada cambia, no escribe.
     */
    public function cambiarEstadoVital(UsuarioHc $ficha, string $estado, ?CarbonInterface $fecha, string $motivo): void
    {
        DB::transaction(function () use ($ficha, $estado, $fecha, $motivo) {
            $this->exigirEstado($estado);
            $nuevos = ['estado_vital' => $estado,
                'fecha_fallecimiento' => $estado === UsuarioHc::VIVA ? null : $fecha?->format('Y-m-d')];

            $filas = $this->comparar($ficha, $nuevos);
            if ($filas === []) {
                return;
            }
            $motivo = $this->exigirMotivo($motivo);

            $ficha->forceFill($nuevos + ['actualizado_por' => auth()->id()])->save();

            // Atómico, sobre lo que hay en la base y no sobre la instancia en memoria: con una
            // instancia vieja la revisión nunca retrocede y los formularios abiertos quedan viejos (CA-15).
            UsuarioHc::whereKey($ficha->getKey())->increment('revision');
            $ficha->revision = (int) UsuarioHc::whereKey($ficha->getKey())->value('revision');
            $ficha->syncOriginalAttribute('revision');

            $this->historial($ficha, $filas, $motivo);
            $this->auditar($ficha, array_column($filas, 'etiqueta'), $motivo);
        });
    }

    /** Aviso claro si la ficha cambió desde que se abrió el formulario (CA-15). */
    private function exigirRevision(UsuarioHc $ficha, int $revision): void
    {
        if ((int) $ficha->revision !== $revision) {
            $this->rechazarRevision();
        }
    }

    /** La identificación siempre pide motivo (PA-04, CA-37). También el espacio duro cuenta como vacío. */
    private function exigirMotivo(?string $motivo): string
    {
        $motivo = preg_replace('/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', (string) $motivo) ?? '';
        if ($motivo === '') {
            throw ValidationException::withMessages(['motivo' => 'Escribe el motivo de la corrección.']);
        }

        return $motivo;
    }

    /** Solo «viva» o «fallecida», también para quien llama sin pasar por el formulario (DOC-27). */
    private function exigirEstado(mixed $estado): void
    {
        if (! in_array($estado, [UsuarioHc::VIVA, UsuarioHc::FALLECIDA], true)) {
            throw ValidationException::withMessages(['estado_vital' => 'Elige «Viva» o «Fallecida».']);
        }
    }

    private function rechazarRevision(): never
    {
        throw ValidationException::withMessages([
            'revision' => 'Otra persona cambió esta ficha mientras la editabas. Recarga la página para ver sus cambios.',
        ]);
    }

    /**
     * Solo los campos de identificación que llegaron. «Viva» deja la fecha en nulo; el texto vacío,
     * nulo (la ficha en mayúsculas y recortada ya viene del formulario).
     *
     * @return array<string, mixed>
     */
    private function nuevosValores(UsuarioHc $ficha, array $datos): array
    {
        $nuevos = array_intersect_key($datos, self::IDENTIFICACION);
        foreach ($nuevos as $campo => $valor) {
            $nuevos[$campo] = is_string($valor) && trim($valor) === '' ? null : $valor;
        }

        $estado = $nuevos['estado_vital'] ?? $ficha->estado_vital;
        if ($estado === UsuarioHc::VIVA) {
            $nuevos['fecha_fallecimiento'] = null;
        }
        // Con «Sin documento» el número queda vacío (§2); el formulario ya lo exige.
        if (($nuevos['tipo_documento'] ?? $ficha->tipo_documento) === UsuarioHc::SIN_DOCUMENTO) {
            $nuevos['numero_documento'] = null;
        }

        return $nuevos;
    }

    /**
     * Los campos que de verdad cambian: [campo => fila del historial sin autor ni motivo].
     *
     * @return array<string, array<string, mixed>>
     */
    private function comparar(UsuarioHc $ficha, array $nuevos): array
    {
        $filas = [];

        // En el orden de IDENTIFICACION, no en el que llegó el formulario.
        foreach (array_intersect_key(self::IDENTIFICACION, $nuevos) as $campo => $_) {
            $despues = $nuevos[$campo];
            $antes = $campo === 'fecha_fallecimiento' ? $ficha->fecha_fallecimiento?->format('Y-m-d') : $ficha->{$campo};
            if ((string) $antes === (string) $despues) {
                continue;
            }

            $fila = ['etiqueta' => self::IDENTIFICACION[$campo], 'campo' => $campo, 'codigo_antes' => null,
                'codigo_despues' => null, 'antes' => $antes, 'despues' => $despues];

            // Lo legible: el texto del tipo de documento y «Viva»/«Fallecida», con el código aparte.
            if ($campo === 'tipo_documento') {
                $fila['codigo_antes'] = $antes;
                $fila['codigo_despues'] = $despues;
                $fila['antes'] = $ficha->tipo_documento_texto;
                $fila['despues'] = config("repositorio.usuarios_hc.tipos_documento.opciones.{$despues}", $despues);
            } elseif ($campo === 'estado_vital') {
                $fila['antes'] = $antes === UsuarioHc::FALLECIDA ? 'Fallecida' : 'Viva';
                $fila['despues'] = $despues === UsuarioHc::FALLECIDA ? 'Fallecida' : 'Viva';
            }

            $filas[$campo] = $fila;
        }

        return $filas;
    }

    /**
     * El historial, igual para cualquier guardado: una fila por campo, con el mismo autor, motivo y
     * hora. Sección «identificacion» y el componente del contexto (para el líder, donde está parado).
     */
    private function historial(UsuarioHc $ficha, array $filas, string $motivo): void
    {
        foreach ($filas as $fila) {
            CambioUsuarioHc::create([
                'usuario_hc_id' => $ficha->getKey(),
                'user_id' => auth()->id(),
                'componente_id' => $this->contexto->componenteId(),
                'seccion' => 'identificacion',
                'campo' => $fila['campo'],
                'codigo_antes' => $fila['codigo_antes'],
                'codigo_despues' => $fila['codigo_despues'],
                'antes' => $fila['antes'],
                'despues' => $fila['despues'],
                'motivo' => $motivo,
            ]);
        }
    }

    /**
     * Auditoría sin valores (CA-30): solo las etiquetas y el motivo, planos (la pantalla de
     * Auditoría hace implode de cada valor; un arreglo anidado daría error 500).
     *
     * @param  list<string>  $etiquetas
     * @return list<string>
     */
    private function auditar(UsuarioHc $ficha, array $etiquetas, string $motivo): array
    {
        $this->auditor->registrar(AccionAuditoria::UsuarioHcActualizado, $ficha,
            // Sin el nombre: si lo corregido es el nombre, la descripción diría el valor nuevo (CA-30).
            "Corrigió la ficha n.º {$ficha->getKey()}", ['cambios' => $etiquetas, 'motivo' => $motivo]);

        return $etiquetas;
    }

    /**
     * El nombre completo, el documento (tipo o número) o la ficha que cambian quedan como dato
     * anterior buscable (CA-04); el número de ficha viejo queda libre para otra persona (§1).
     */
    private function guardarIdentidades(UsuarioHc $ficha, array $antes): void
    {
        $anteriores = [
            IdentidadUsuarioHc::NOMBRE => $ficha->nombre_completo !== $antes['nombre'] ? $antes['nombre'] : null,
            IdentidadUsuarioHc::DOCUMENTO => ($ficha->numero_documento !== $antes['documento'] || $ficha->tipo_documento !== $antes['tipo'])
                ? $antes['documento'] : null,
            IdentidadUsuarioHc::FICHA => $ficha->numero_ficha !== $antes['ficha'] ? $antes['ficha'] : null,
        ];

        foreach (array_filter($anteriores, fn ($valor) => filled($valor)) as $campo => $valor) {
            IdentidadUsuarioHc::create(['usuario_hc_id' => $ficha->getKey(), 'campo' => $campo, 'valor' => $valor,
                'user_id' => auth()->id(), 'componente_id' => $this->contexto->componenteId()]);
        }
    }
}
