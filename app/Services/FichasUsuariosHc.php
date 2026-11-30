<?php

namespace App\Services;

use App\Enums\AccionAuditoria;
use App\Models\CambioUsuarioHc;
use App\Models\FotoUsuarioHc;
use App\Models\IdentidadUsuarioHc;
use App\Models\UsuarioHc;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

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

    /** Archivos escritos en el trabajo en curso, para quitarlos si este falla. */
    private array $escritas = [];

    public function __construct(private readonly Auditor $auditor, private readonly ContextoDependencia $contexto) {}

    /**
     * Corrige la identificación y el estado vital desde el formulario. Autoriza, comprueba la
     * revisión, compara, exige el motivo y guarda, todo en una transacción. Devuelve las
     * etiquetas de lo que cambió; sin cambios no escribe nada y devuelve [].
     * El componente de registro no se toca (CA-20).
     *
     * La foto (D10) entra en el mismo guardado: una foto nueva la cambia, $quitarFoto la quita (con
     * una foto nueva, esta manda). Es identificación: lleva motivo, historial y revisión como lo demás.
     *
     * @param  array<string, mixed>  $datos  los campos de IDENTIFICACION que llegaron del formulario
     * @return list<string>
     */
    public function corregir(UsuarioHc $ficha, array $datos, int $revision, ?string $motivo, ?UploadedFile $foto = null, bool $quitarFoto = false): array
    {
        Gate::authorize('update', $ficha);

        $jpeg = $foto !== null ? $this->comoJpeg($foto) : null;
        $quitar = $jpeg === null && $quitarFoto && $ficha->foto_id !== null;

        return $this->protegiendoArchivos(fn () => DB::transaction(function () use ($ficha, $datos, $revision, $motivo, $jpeg, $quitar) {
            $this->exigirRevision($ficha, $revision);

            $nuevos = $this->nuevosValores($ficha, $datos);
            if (array_key_exists('estado_vital', $nuevos)) {
                $this->exigirEstado($nuevos['estado_vital']);
            }
            $filas = $this->comparar($ficha, $nuevos);
            if ($jpeg !== null || $quitar) {
                $filas['foto'] = ['etiqueta' => 'Foto', 'campo' => 'foto', 'seccion' => 'foto', 'codigo_antes' => null,
                    'codigo_despues' => null, 'antes' => $ficha->foto_id ? 'Con foto' : 'Sin foto',
                    'despues' => $jpeg !== null ? 'Foto nueva' : 'Sin foto'];
            }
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
            if ($jpeg !== null || $quitar) {
                $nuevos['foto_id'] = $jpeg !== null ? $this->guardarFoto($ficha, $jpeg)->getKey() : null;
            }
            $ficha->forceFill($nuevos + ['revision' => $revision + 1, 'actualizado_por' => auth()->id()])->save();

            $this->guardarIdentidades($ficha, $antes);
            $this->historial($ficha, $filas, $motivo);

            return $this->auditar($ficha, array_column($filas, 'etiqueta'), $motivo);
        }));
    }

    /**
     * La foto de una ficha recién creada (no lleva motivo: es la creación). Para quien ya autorizó y
     * corre dentro de su transacción y de protegiendoArchivos().
     */
    public function ponerFotoInicial(UsuarioHc $ficha, string $jpeg): void
    {
        $foto = $this->guardarFoto($ficha, $jpeg);
        $ficha->forceFill(['foto_id' => $foto->getKey()])->save();
    }

    /** La foto lista para guardar, antes de abrir la transacción: decodificarla toma tiempo y memoria. */
    public function prepararFoto(UploadedFile $foto): string
    {
        return $this->comoJpeg($foto);
    }

    /** Si el trabajo falla, los archivos que alcanzó a escribir se quitan: sin fila no hay a qué apuntar. */
    public function protegiendoArchivos(Closure $trabajo): mixed
    {
        $this->escritas = [];
        try {
            return $trabajo();
        } catch (Throwable $e) {
            Storage::disk(config('repositorio.disco'))->delete($this->escritas);
            throw $e;
        }
    }

    /**
     * La foto como JPEG, vuelta a codificar con GD: así se va el EXIF, coordenadas incluidas, aunque no
     * haya pasado por el navegador (CA-32). Sin GD se rechaza, no se guarda con su ubicación (P-18).
     * Lo transparente se pasa a fondo blanco.
     */
    private function comoJpeg(UploadedFile $foto): string
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagejpeg')) {
            throw ValidationException::withMessages(['foto' => 'El servidor no puede procesar fotos en este momento; avisa a soporte.']);
        }

        // GD descomprime la imagen entera y lo que no es JPEG se copia a un lienzo blanco: con una foto
        // de 4096 px no cabe en 128 MB. Se calcula antes, para no caer en un 500. Medido (2026-11-30):
        // JPEG ~5 bytes por píxel (4096 px: 64-74 MB); PNG con el lienzo ~12 (4096 px: 194 MB).
        $medidas = @getimagesize($foto->getRealPath());
        if ($medidas === false) {
            throw ValidationException::withMessages(['foto' => 'No se pudo leer la foto. Prueba con otra imagen.']);
        }
        $porPixel = $foto->getMimeType() === 'image/jpeg' ? 5 : 12;
        $this->asegurarMemoria($medidas[0] * $medidas[1] * $porPixel + 2 * (int) $foto->getSize() + 16 * 1024 * 1024);

        $origen = @imagecreatefromstring((string) file_get_contents($foto->getRealPath()));
        if ($origen === false) {
            throw ValidationException::withMessages(['foto' => 'No se pudo leer la foto. Prueba con otra imagen.']);
        }

        // Un JPEG no tiene transparencia: se codifica tal cual, sin una segunda copia en memoria
        // (una foto de 4096 px son ~64 MB por copia).
        if ($foto->getMimeType() !== 'image/jpeg') {
            $lienzo = imagecreatetruecolor(imagesx($origen), imagesy($origen));
            imagefill($lienzo, 0, 0, imagecolorallocate($lienzo, 255, 255, 255));
            imagecopy($lienzo, $origen, 0, 0, 0, 0, imagesx($origen), imagesy($origen));
            $origen = $lienzo;
            unset($lienzo);
        }

        ob_start();
        imagejpeg($origen, null, 85);

        return (string) ob_get_clean();
    }

    /**
     * Si a esta petición no le alcanza la memoria para la foto, la sube solo para ella, hasta el tope
     * de la configuración. Si ni así alcanza, rechaza con un mensaje claro.
     */
    private function asegurarMemoria(int $bytes): void
    {
        $limite = $this->enBytes((string) ini_get('memory_limit'));
        $necesita = memory_get_usage(true) + $bytes;
        if ($limite < 0 || $necesita <= $limite) {
            return;
        }

        $tope = (int) config('repositorio.memoria_maxima_foto_mb', 512) * 1024 * 1024;
        if ($necesita > $tope || ini_set('memory_limit', (string) (int) ceil($necesita / 1048576).'M') === false) {
            throw ValidationException::withMessages(['foto' => 'La foto es demasiado grande para procesarla. Prueba con una más pequeña o tómala con la cámara desde aquí.']);
        }
    }

    /** «128M», «1G», «-1» → bytes (-1 = sin límite). */
    private function enBytes(string $valor): int
    {
        $valor = trim($valor);
        if ($valor === '' || $valor === '-1') {
            return -1;
        }
        $numero = (int) $valor;

        return match (strtolower(substr($valor, -1))) {
            'g' => $numero * 1024 ** 3,
            'm' => $numero * 1024 ** 2,
            'k' => $numero * 1024,
            default => $numero,
        };
    }

    /** Archivo nuevo y fila nueva: nunca se sobrescribe ni se borra una foto anterior (CA-22). */
    private function guardarFoto(UsuarioHc $ficha, string $jpeg): FotoUsuarioHc
    {
        $ruta = "usuarios-hc/{$ficha->dependencia_id}/{$ficha->getKey()}/".Str::uuid().'.jpg';
        if (! Storage::disk(config('repositorio.disco'))->put($ruta, $jpeg)) {
            throw ValidationException::withMessages(['foto' => 'No se pudo guardar la foto. Inténtalo de nuevo.']);
        }
        $this->escritas[] = $ruta;

        return FotoUsuarioHc::create(['usuario_hc_id' => $ficha->getKey(), 'ruta' => $ruta,
            'tamano' => strlen($jpeg), 'subida_por' => auth()->id()]);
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
     * hora. Sección «identificacion» (o «foto») y el componente del contexto (para el líder, donde está parado).
     */
    private function historial(UsuarioHc $ficha, array $filas, string $motivo): void
    {
        foreach ($filas as $fila) {
            CambioUsuarioHc::create([
                'usuario_hc_id' => $ficha->getKey(),
                'user_id' => auth()->id(),
                'componente_id' => $this->contexto->componenteId(),
                'seccion' => $fila['seccion'] ?? 'identificacion',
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
