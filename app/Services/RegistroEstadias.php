<?php

namespace App\Services;

use App\Enums\AccionAuditoria;
use App\Models\Estadia;
use App\Models\Sede;
use App\Models\UsuarioHc;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * DOC-27 (plan D5): por aquí pasa toda escritura de una estadía. Cada método corre en una
 * transacción que bloquea primero a la persona (y después la sede), relee, autoriza sobre lo
 * releído, valida y escribe. Una regla que falla lanza ValidationException y no queda nada.
 * Quien llama (acciones de Filament, IYE-05) muestra el primer mensaje de la excepción.
 */
class RegistroEstadias
{
    /** Campo => [lista de repositorio.ingresos_egresos, cómo se nombra en los mensajes]. */
    private const LISTAS = [
        'procedencia' => ['componentes_hc', 'la procedencia'],
        'proyeccion' => ['componentes_hc', 'la proyección de egreso'],
        'orientacion' => ['orientacion', 'la orientación'],
        'motivo_egreso' => ['motivos_egreso', 'el motivo de egreso'],
        'destino' => ['componentes_hc', 'el componente destino'],
    ];

    public function __construct(
        private readonly Auditor $auditor,
        private readonly ContextoDependencia $contexto,
        private readonly FichasUsuariosHc $fichas,
    ) {}

    /**
     * Registra el ingreso de una persona en una sede del componente de la sesión.
     *
     * @param  array{usuario_hc_id: int, sede_id: int, ingreso_en: CarbonInterface|string, procedencia: string, comuna?: ?string, proyeccion?: ?string, condiciones?: list<string>, orientacion?: ?string, observacion_ingreso?: ?string}  $datos
     * @return array{0: Estadia, 1: ?string} la estadía y el aviso de capacidad (null si no aplica)
     */
    public function registrarIngreso(array $datos): array
    {
        try {
            return DB::transaction(fn () => $this->ingresar($datos));
        } catch (UniqueConstraintViolationException) {
            throw $this->yaActiva($this->activaDe((int) $datos['usuario_hc_id']));
        }
    }

    /**
     * Cierra una estadía activa. $revision es la que tenía el formulario al abrirse.
     *
     * @param  array{egreso_en: CarbonInterface|string, motivo_egreso: string, destino?: ?string, fecha_fallecimiento?: CarbonInterface|string|null, observacion_egreso?: ?string}  $datos
     */
    public function registrarEgreso(int $estadiaId, int $revision, array $datos): Estadia
    {
        return DB::transaction(function () use ($estadiaId, $revision, $datos) {
            $persona = $this->bloquearPersona(Estadia::findOrFail($estadiaId)->usuario_hc_id);
            $estadia = Estadia::findOrFail($estadiaId);
            // Doble envío o egreso de otra persona: a quien puede verla, un aviso en vez del 403 (CA-08).
            if ($estadia->estado !== Estadia::ACTIVA && Gate::allows('view', $estadia)) {
                throw $this->error('revision', 'Esta estadía ya no está activa: ya tiene egreso o fue anulada. Recarga para ver cómo quedó.');
            }
            $this->autorizar('registrarEgreso', $estadia);
            $this->exigirRevision($estadia, $revision);

            [$motivo, $motivoTexto] = $this->opcion('motivo_egreso', $datos['motivo_egreso'] ?? null, true);
            $derivacion = $motivo === Estadia::MOTIVO_DERIVACION;
            if (! $derivacion && filled($datos['destino'] ?? null)) {
                throw $this->error('destino', 'El componente destino solo se pide con «Derivación a otro componente».');
            }
            [$destino, $destinoTexto] = $this->opcion('destino', $datos['destino'] ?? null, $derivacion);

            $egreso = $this->hora($datos['egreso_en']);
            if ($egreso->lt($estadia->ingreso_en)) {
                throw $this->error('egreso_en', 'La salida no puede ser anterior a la llegada.');
            }
            $this->exigirSinCruces($persona->id, $estadia->ingreso_en, $egreso, $estadia->id);
            $this->exigirFechaPermitida($egreso, 'egreso_en');

            $estadia->forceFill([
                'estado' => Estadia::EGRESADA,
                'activa_usuario_hc_id' => null,
                'egreso_en' => $egreso,
                'motivo_egreso' => $motivo,
                'motivo_egreso_texto' => $motivoTexto,
                'destino' => $destino,
                'destino_texto' => $destinoTexto,
                'observacion_egreso' => $this->texto($datos['observacion_egreso'] ?? null),
                'egreso_registrado_por' => auth()->id(),
                'egreso_registrado_en' => now(),
                'revision' => $revision + 1,
            ])->save();

            if ($motivo === Estadia::MOTIVO_FALLECIMIENTO) {
                $fecha = filled($datos['fecha_fallecimiento'] ?? null) ? $this->hora($datos['fecha_fallecimiento']) : null;
                $this->fichas->cambiarEstadoVital($persona, UsuarioHc::FALLECIDA, $fecha,
                    "Egreso por fallecimiento en {$estadia->sede_nombre} (Ingresos y egresos)");
            }

            $this->auditor->registrar(AccionAuditoria::EstadiaEgreso, $estadia,
                "Registró el egreso de la estadía n.º {$estadia->id}", ['motivo' => $motivoTexto]);

            return $estadia;
        });
    }

    private function ingresar(array $datos): array
    {
        $persona = $this->bloquearPersona((int) $datos['usuario_hc_id']);
        $this->autorizar('create', Estadia::class);
        $sede = $this->bloquearSedeActiva((int) $datos['sede_id']);

        if ($persona->estado_vital === UsuarioHc::FALLECIDA) {
            throw $this->error('usuario_hc_id', 'Esta persona está registrada como fallecida: no admite ingresos nuevos.');
        }

        $campos = $this->camposDelIngreso($datos);
        $condiciones = $this->condiciones($datos['condiciones'] ?? []);
        $ingreso = $this->hora($datos['ingreso_en']);

        if ($activa = $this->activaDe($persona->id)) {
            throw $this->yaActiva($activa);
        }
        $this->exigirIngresoPosteriorAlUltimoEgreso($persona->id, $ingreso);
        $this->exigirFechaPermitida($ingreso, 'ingreso_en');

        $estadia = (new Estadia($campos + [
            'dependencia_id' => $persona->dependencia_id,
            'usuario_hc_id' => $persona->id,
            'sede_id' => $sede->id,
            'sede_nombre' => $sede->nombre,
            'ingreso_en' => $ingreso,
            'observacion_ingreso' => $this->texto($datos['observacion_ingreso'] ?? null),
        ]))->forceFill([
            'componente_id' => $this->contexto->componenteId(),
            'estado' => Estadia::ACTIVA,
            'activa_usuario_hc_id' => $persona->id,
            'registrado_por' => auth()->id(),
        ]);
        $estadia->save();

        $estadia->respuestas()->createMany(collect($condiciones)->map(fn (string $texto, string $codigo) => [
            'campo' => 'condiciones', 'fuente' => 'condiciones', 'opcion' => $codigo, 'texto' => $texto,
        ])->values()->all());

        $deOtroComponente = (int) $persona->componente_registro_id !== (int) $estadia->componente_id;
        $this->auditor->registrar(AccionAuditoria::EstadiaIngreso, $estadia,
            "Registró el ingreso de la ficha n.º {$persona->id} en {$sede->nombre}".($deOtroComponente ? ' (ficha creada por otro componente)' : ''),
            ['sede' => $sede->nombre]);

        return [$estadia, $this->avisoDeCapacidad($sede, $ingreso)];
    }

    /** Paso 1: la fila de la persona, con los filtros de dependencia (otra dependencia: 404). */
    private function bloquearPersona(int $id): UsuarioHc
    {
        return UsuarioHc::whereKey($id)->lockForUpdate()->firstOrFail();
    }

    /** Paso 4: la sede se bloquea después de la persona y debe seguir activa (CA-26, CA-34). */
    private function bloquearSedeActiva(int $id): Sede
    {
        $sede = Sede::whereKey($id)->lockForUpdate()->firstOrFail();
        if (! $sede->activa) {
            throw $this->error('sede_id', "{$sede->nombre} está inactiva: elige otra sede.");
        }

        return $sede;
    }

    /** Paso 2: la Policy sobre lo releído y la cuenta todavía activa (CA-34). */
    private function autorizar(string $habilidad, Estadia|string $objetivo): void
    {
        Gate::authorize($habilidad, $objetivo);

        if (! auth()->user()->activo) {
            throw $this->error('usuario', 'Tu cuenta está desactivada: no se guardó nada.');
        }
    }

    /** Paso 3: atómico en los dos motores; da 0 si otra persona guardó entre la apertura y ahora (CA-13). */
    private function exigirRevision(Estadia $estadia, int $revision): void
    {
        if (Estadia::whereKey($estadia->id)->where('revision', $revision)->increment('revision') === 0) {
            throw $this->error('revision', 'Otra persona cambió esta estadía mientras la editabas. Recarga para ver sus cambios.');
        }
    }

    /** @return array<string, ?string> las columnas de las listas de una opción del ingreso, con su texto */
    private function camposDelIngreso(array $datos): array
    {
        $campos = [];
        foreach (['procedencia' => true, 'proyeccion' => false, 'orientacion' => false] as $campo => $obligatoria) {
            [$campos[$campo], $campos["{$campo}_texto"]] = $this->opcion($campo, $datos[$campo] ?? null, $obligatoria);
        }
        [$campos['comuna'], $campos['comuna_texto']] = $this->comuna($datos['comuna'] ?? null, $campos['procedencia']);

        return $campos;
    }

    /**
     * El código y el texto de una opción vigente de las listas de la configuración (CA-33).
     * Sin respuesta: [null, null], o error si es obligatoria.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function opcion(string $campo, ?string $codigo, bool $obligatoria = false): array
    {
        [$lista, $nombre] = self::LISTAS[$campo];

        if (blank($codigo)) {
            if ($obligatoria) {
                throw $this->error($campo, "Elige {$nombre}.");
            }

            return [null, null];
        }

        $texto = UsuarioHc::opciones(config("repositorio.ingresos_egresos.{$lista}"))[$codigo] ?? null;
        if ($texto === null) {
            throw $this->error($campo, "La opción elegida para {$nombre} ya no está disponible: elige otra.");
        }

        return [$codigo, $texto];
    }

    /** La comuna solo se pide con procedencia «Intervención calle» (CA-10). */
    private function comuna(?string $codigo, string $procedencia): array
    {
        if (blank($codigo)) {
            return [null, null];
        }
        if ($procedencia !== Estadia::PROCEDENCIA_CALLE) {
            throw $this->error('comuna', 'La comuna solo se pide con la procedencia «Intervención calle».');
        }

        $texto = config("repositorio.comunas.{$codigo}");
        if ($texto === null) {
            throw $this->error('comuna', 'Elige una comuna o corregimiento de la lista.');
        }

        return [(string) $codigo, $texto];
    }

    /**
     * Las condiciones vigentes que se eligieron, código => texto, sin las excluyentes combinadas (CA-09).
     *
     * @param  list<string>  $codigos
     * @return array<string, string>
     */
    private function condiciones(array $codigos): array
    {
        $lista = config('repositorio.ingresos_egresos.condiciones');
        $opciones = UsuarioHc::opciones($lista);
        $codigos = array_values(array_unique($codigos));

        if (array_diff($codigos, array_keys($opciones)) !== []) {
            throw $this->error('condiciones', 'Una de las condiciones elegidas ya no está disponible: quítala o elige otra.');
        }
        if (UsuarioHc::chocanExcluyentes($lista, $codigos)) {
            $excluyentes = collect($lista['excluyentes'])->map(fn (string $c) => "«{$opciones[$c]}»")->join(', ', ' y ');
            throw $this->error('condiciones', "{$excluyentes} no se combinan con otras condiciones ni entre sí.");
        }

        return array_intersect_key($opciones, array_flip($codigos));
    }

    /** Hora de pared de Colombia, al minuto (D3). Acepta `2026-12-03T23:50` con o sin segundos. */
    private function hora(CarbonInterface|string $valor): Carbon
    {
        $zona = config('repositorio.horario.zona');
        $hora = $valor instanceof CarbonInterface ? Carbon::instance($valor)->setTimezone($zona) : Carbon::parse($valor, $zona);

        return $hora->second(0)->microsecond(0);
    }

    /** Ni futura (regla 4) ni de hace más de un mes calendario, salvo Coordinación (regla 5, CA-06). */
    private function exigirFechaPermitida(Carbon $hora, string $campo): void
    {
        $ahora = now(config('repositorio.horario.zona'));
        if ($hora->gt($ahora)) {
            throw $this->error($campo, 'La fecha y hora no pueden ser futuras.');
        }

        $limite = $ahora->copy()->startOfDay()->subMonthNoOverflow();
        if ($hora->lt($limite) && ! Gate::allows('pasarDelMes', Estadia::class)) {
            throw $this->error($campo, "Solo Coordinación puede registrar fechas anteriores al {$limite->format('d/m/Y')}.");
        }
    }

    /** Regla 7: más estricta que los cruces para un ingreso sin salida, y con un mensaje que lo explica (CA-29). */
    private function exigirIngresoPosteriorAlUltimoEgreso(int $personaId, Carbon $ingreso): void
    {
        $ultima = $this->validasDe($personaId)->whereNotNull('egreso_en')->orderByDesc('egreso_en')->first();

        if ($ultima && $ingreso->lt($ultima->egreso_en)) {
            throw $this->error('ingreso_en', "El ingreso no puede quedar antes del egreso de la última estadía de esta persona (estadía {$this->descripcion($ultima)}).");
        }
    }

    /** Regla 2: desigualdades estrictas, así que llegar a la hora exacta de la salida anterior pasa (CA-25). */
    private function exigirSinCruces(int $personaId, Carbon $inicio, Carbon $fin, int $excepto): void
    {
        $otra = $this->validasDe($personaId)->whereKeyNot($excepto)
            ->where('ingreso_en', '<', $fin)
            ->where(fn ($q) => $q->whereNull('egreso_en')->orWhere('egreso_en', '>', $inicio))
            ->first();

        if ($otra) {
            throw $this->error('egreso_en', "Se cruza con otra estadía de esta persona ({$this->descripcion($otra)}).");
        }
    }

    /** Estadías no anuladas de la persona, de cualquier componente (único salto de ComponenteScope, D1). */
    private function validasDe(int $personaId): Builder
    {
        return Estadia::entreComponentes()->with('componente')
            ->where('usuario_hc_id', $personaId)->where('estado', '<>', Estadia::ANULADA);
    }

    private function activaDe(int $personaId): ?Estadia
    {
        return Estadia::entreComponentes()->with('componente')
            ->where('usuario_hc_id', $personaId)->where('estado', Estadia::ACTIVA)->first();
    }

    /** De otro componente solo sale su nombre (spec §8). */
    private function descripcion(Estadia $otra): string
    {
        return (int) $otra->componente_id === (int) $this->contexto->componenteId()
            ? "del {$otra->ingreso_en->fechaHora()} en {$otra->sede_nombre}"
            : "de otro componente: {$otra->componente->nombre}";
    }

    private function yaActiva(?Estadia $activa): ValidationException
    {
        return $this->error('usuario_hc_id', 'Esta persona ya tiene un ingreso activo en '.($activa?->componente->nombre ?? 'otro componente').'.');
    }

    /** Regla 6, CA-07: avisa, nunca bloquea. Sin capacidad vigente ese día (PA-11), sin aviso. */
    private function avisoDeCapacidad(Sede $sede, Carbon $en): ?string
    {
        $capacidad = $sede->capacidadEn($en);
        if ($capacidad === null) {
            return null;
        }

        $ocupadas = Estadia::where('sede_id', $sede->id)->where('estado', '<>', Estadia::ANULADA)
            ->where('ingreso_en', '<=', $en)
            ->where(fn ($q) => $q->whereNull('egreso_en')->orWhere('egreso_en', '>', $en))
            ->count();

        return $ocupadas >= $capacidad
            ? "{$sede->nombre} quedó con {$ocupadas} ".($ocupadas === 1 ? 'persona' : 'personas')."; su capacidad es {$capacidad}."
            : null;
    }

    private function texto(?string $valor): ?string
    {
        return filled($valor) ? trim($valor) : null;
    }

    private function error(string $campo, string $mensaje): ValidationException
    {
        return ValidationException::withMessages([$campo => $mensaje]);
    }
}
