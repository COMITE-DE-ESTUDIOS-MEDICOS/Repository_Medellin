<?php

namespace App\Services;

use App\Enums\AccionAuditoria;
use App\Models\CambioEstadia;
use App\Models\Estadia;
use App\Models\Sede;
use App\Models\User;
use App\Models\UsuarioHc;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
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

    /** Nombre de cada campo corregido para la auditoría, que no lleva valores (CA-24). */
    private const ETIQUETAS = [
        'ingreso_en' => 'fecha y hora de ingreso', 'sede' => 'sede', 'procedencia' => 'procedencia', 'comuna' => 'comuna',
        'proyeccion' => 'proyección de egreso', 'orientacion' => 'orientación', 'condiciones' => 'condiciones',
        'observacion_ingreso' => 'observación del ingreso', 'egreso_en' => 'fecha y hora de egreso',
        'motivo_egreso' => 'motivo de egreso', 'destino' => 'componente destino', 'observacion_egreso' => 'observación del egreso',
    ];

    public function __construct(
        private readonly Auditor $auditor,
        private readonly ContextoDependencia $contexto,
        private readonly FichasUsuariosHc $fichas,
        private readonly CierresDePeriodo $cierres,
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

            [$motivo, $motivoTexto, $destino, $destinoTexto] = $this->motivoYDestino($datos['motivo_egreso'] ?? null, $datos['destino'] ?? null);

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
            $this->cierres->exigirAbiertos('registrar_egreso', $estadia, [[$estadia->sede_id, $egreso, null]]);

            if ($motivo === Estadia::MOTIVO_FALLECIMIENTO) {
                $fecha = $this->fechaFallecimiento($datos['fecha_fallecimiento'] ?? null);
                $this->fichas->cambiarEstadoVital($persona, UsuarioHc::FALLECIDA, $fecha,
                    "Egreso por fallecimiento en {$estadia->sede_nombre} (Ingresos y egresos)");
            }

            $this->auditor->registrar(AccionAuditoria::EstadiaEgreso, $estadia,
                "Registró el egreso de la estadía n.º {$estadia->id}", ['motivo' => $motivoTexto]);

            return $estadia;
        });
    }

    /**
     * Corrige el ingreso de una estadía no anulada. $datos es el formulario; una clave que falta se
     * queda como está. Devuelve la estadía y el aviso de capacidad (solo si cambió de sede).
     *
     * @param  array{ingreso_en?: CarbonInterface|string, sede_id?: int, procedencia?: string, comuna?: ?string, proyeccion?: ?string, condiciones?: list<string>, orientacion?: ?string, observacion_ingreso?: ?string}  $datos
     * @return array{0: Estadia, 1: ?string}
     */
    public function corregirIngreso(int $estadiaId, int $revision, string $motivo, array $datos): array
    {
        return DB::transaction(function () use ($estadiaId, $revision, $motivo, $datos) {
            [$estadia, $persona, $motivo] = $this->abrirCorreccion($estadiaId, $revision, $motivo);
            $dato = fn (string $campo) => array_key_exists($campo, $datos) ? $datos[$campo] : $estadia->$campo;
            $filas = [];
            $nuevos = [];
            $sede = null;

            $ingreso = $this->hora($dato('ingreso_en'));
            if (! $ingreso->equalTo($estadia->ingreso_en)) {
                $this->exigirFechaCorregida($ingreso, $estadia->ingreso_en, 'ingreso_en');
                if ($estadia->egreso_en && $ingreso->gt($estadia->egreso_en)) {
                    throw $this->error('ingreso_en', 'La llegada no puede ser posterior a la salida.');
                }
                $this->exigirSinCruces($persona->id, $ingreso, $estadia->egreso_en, $estadia->id, 'ingreso_en');
                $nuevos['ingreso_en'] = $ingreso;
                $filas[] = ['ingreso_en', null, null, $estadia->ingreso_en->fechaHora(), $ingreso->fechaHora()];
            }

            if ((int) $dato('sede_id') !== (int) $estadia->sede_id) {
                $sede = $this->bloquearSedeActiva((int) $dato('sede_id'));
                $nuevos += ['sede_id' => $sede->id, 'sede_nombre' => $sede->nombre];
                $filas[] = ['sede', (string) $estadia->sede_id, (string) $sede->id, $estadia->sede_nombre, $sede->nombre];
            }

            foreach (['procedencia' => true, 'proyeccion' => false, 'orientacion' => false] as $campo => $obligatoria) {
                [$nuevos[$campo], $nuevos["{$campo}_texto"]] = $this->opcion($campo, $dato($campo), $obligatoria, $this->actual($estadia, $campo));
            }
            // Si la procedencia deja de ser «calle» y no se mandó la comuna, se vacía sola.
            $comuna = array_key_exists('comuna', $datos) || $nuevos['procedencia'] === Estadia::PROCEDENCIA_CALLE ? $dato('comuna') : null;
            [$nuevos['comuna'], $nuevos['comuna_texto']] = $comuna && $comuna === $estadia->comuna
                ? $this->actual($estadia, 'comuna')
                : $this->comuna($comuna, $nuevos['procedencia']);
            $nuevos['observacion_ingreso'] = $this->texto($dato('observacion_ingreso'));

            $filas = [...$filas,
                ...$this->filasDeCambio($estadia, $nuevos, ['procedencia', 'comuna', 'proyeccion', 'orientacion', 'observacion_ingreso']),
                ...$this->cambiarCondiciones($estadia, $datos['condiciones'] ?? null)];

            // Plan D3: fecha de A a B en la sede de antes; sede o proyección, toda la permanencia (antes y después).
            $tramos = isset($nuevos['ingreso_en']) ? [[$estadia->sede_id, $estadia->ingreso_en->min($ingreso), $estadia->ingreso_en->max($ingreso)]] : [];
            if ($sede || $nuevos['proyeccion'] !== $estadia->proyeccion) {
                $tramos[] = [$estadia->sede_id, $estadia->ingreso_en, $estadia->egreso_en];
                $tramos[] = [$nuevos['sede_id'] ?? $estadia->sede_id, $nuevos['ingreso_en'] ?? $estadia->ingreso_en, $estadia->egreso_en];
            }

            $this->guardarCorreccion($estadia, $revision, 'corregir_ingreso', $motivo, $nuevos, $filas, [], $tramos);

            return [$estadia, $sede ? $this->avisoDeCapacidad($sede, $estadia->ingreso_en) : null];
        });
    }

    /**
     * Corrige el egreso de una estadía egresada. Al salir de «Fallecimiento» pide `persona_viva`
     * (true la deja Viva en la ficha; false rechaza). Con «Fallecimiento» se puede cambiar la
     * `fecha_fallecimiento` de la ficha, que no depende de la del egreso (plan D5.7).
     *
     * @param  array{egreso_en?: CarbonInterface|string, motivo_egreso?: string, destino?: ?string, observacion_egreso?: ?string, fecha_fallecimiento?: CarbonInterface|string|null, persona_viva?: ?bool}  $datos
     */
    public function corregirEgreso(int $estadiaId, int $revision, string $motivo, array $datos): Estadia
    {
        return DB::transaction(function () use ($estadiaId, $revision, $motivo, $datos) {
            [$estadia, $persona, $motivo] = $this->abrirCorreccion($estadiaId, $revision, $motivo, true);
            $dato = fn (string $campo) => array_key_exists($campo, $datos) ? $datos[$campo] : $estadia->$campo;
            $filas = [];
            $nuevos = [];

            $egreso = $this->hora($dato('egreso_en'));
            if (! $egreso->equalTo($estadia->egreso_en)) {
                $this->exigirFechaCorregida($egreso, $estadia->egreso_en, 'egreso_en');
                if ($egreso->lt($estadia->ingreso_en)) {
                    throw $this->error('egreso_en', 'La salida no puede ser anterior a la llegada.');
                }
                $this->exigirSinCruces($persona->id, $estadia->ingreso_en, $egreso, $estadia->id);
                $nuevos['egreso_en'] = $egreso;
                $filas[] = ['egreso_en', null, null, $estadia->egreso_en->fechaHora(), $egreso->fechaHora()];
            }

            // Sin destino en los datos: con derivación se queda el que tenía; con otro motivo se quita (CA-10).
            $destino = array_key_exists('destino', $datos) || $dato('motivo_egreso') === Estadia::MOTIVO_DERIVACION ? $dato('destino') : null;
            [$nuevos['motivo_egreso'], $nuevos['motivo_egreso_texto'], $nuevos['destino'], $nuevos['destino_texto']]
                = $this->motivoYDestino($dato('motivo_egreso'), $destino, $estadia);
            $nuevos['observacion_egreso'] = $this->texto($dato('observacion_egreso'));
            $filas = [...$filas, ...$this->filasDeCambio($estadia, $nuevos, ['motivo_egreso', 'destino', 'observacion_egreso'])];

            $fallecimiento = Estadia::MOTIVO_FALLECIMIENTO;
            $desde = $estadia->motivo_egreso === $fallecimiento && $nuevos['motivo_egreso'] !== $fallecimiento;
            $this->exigirPersonaViva($desde, $datos['persona_viva'] ?? null, 'No se corrigió');

            // Corregir el motivo A «Fallecimiento», o cambiar la fecha de la ficha mientras sigue en él (D5.7).
            // Corregir otro dato de ese egreso no toca la ficha, aunque alguien la haya dejado Viva a mano.
            $fecha = array_key_exists('fecha_fallecimiento', $datos)
                ? $this->fechaFallecimiento($datos['fecha_fallecimiento'])
                : $persona->fecha_fallecimiento;
            $cambiaFecha = array_key_exists('fecha_fallecimiento', $datos)
                && $fecha?->format('Y-m-d') !== $persona->fecha_fallecimiento?->format('Y-m-d');
            $aFallecida = $nuevos['motivo_egreso'] === $fallecimiento
                && ($estadia->motivo_egreso !== $fallecimiento || $cambiaFecha);

            // Plan D3: fecha de A a B; motivo o destino, toda la permanencia con el egreso de antes y el nuevo.
            $tramos = isset($nuevos['egreso_en']) ? [[$estadia->sede_id, $estadia->egreso_en->min($egreso), $estadia->egreso_en->max($egreso)]] : [];
            if ($nuevos['motivo_egreso'] !== $estadia->motivo_egreso || $nuevos['destino'] !== $estadia->destino) {
                $tramos[] = [$estadia->sede_id, $estadia->ingreso_en, $estadia->egreso_en->max($egreso)];
            }

            $this->guardarCorreccion($estadia, $revision, 'corregir_egreso', $motivo, $nuevos, $filas,
                array_merge($desde ? ['estado de la persona'] : [], $aFallecida ? ['fecha de fallecimiento'] : []), $tramos);

            if ($desde || $aFallecida) {
                $this->fichas->cambiarEstadoVital($persona, $desde ? UsuarioHc::VIVA : UsuarioHc::FALLECIDA, $desde ? null : $fecha,
                    "Corrección del egreso: {$motivo}");
            }

            return $estadia;
        });
    }

    /**
     * Reabre una estadía egresada (CA-14): el egreso pasa al historial y vuelve a Activa. Devuelve la
     * estadía y el aviso de capacidad. Con egreso por «Fallecimiento» pide `persona_viva`.
     *
     * @return array{0: Estadia, 1: ?string}
     */
    public function reabrir(int $estadiaId, int $revision, string $motivo, ?bool $personaViva = null): array
    {
        return DB::transaction(function () use ($estadiaId, $revision, $motivo, $personaViva) {
            [$estadia, $persona, $motivo] = $this->abrirCorreccion($estadiaId, $revision, $motivo, false, 'reabrir');
            $sede = $this->bloquearSedeActiva($estadia->sede_id, 'actívala antes de reabrir.');

            if ($activa = $this->activaDe($persona->id)) {
                throw $this->yaActiva($activa);
            }
            $this->exigirSinCruces($persona->id, $estadia->ingreso_en, null, $estadia->id, 'motivo');

            $fallecida = $estadia->motivo_egreso === Estadia::MOTIVO_FALLECIMIENTO;
            $this->exigirPersonaViva($fallecida, $personaViva, 'No se reabrió');
            // Fallecida desde la ficha después de un egreso por otro motivo: no puede volver a estar dentro (RN-61).
            if (! $fallecida && $persona->estaFallecida()) {
                throw $this->error('motivo', 'No se reabrió: la persona está registrada como fallecida en su ficha. Si es un error, corrige primero la ficha.');
            }

            $quien = $estadia->egreso_registrado_por ? User::find($estadia->egreso_registrado_por)?->name : null;
            // [campo, código, texto]: lo que tenía el egreso queda completo en el historial (CA-14, CA-33).
            $datos = [
                ['egreso_en', null, $estadia->egreso_en->fechaHora()],
                ['motivo_egreso', $estadia->motivo_egreso, $estadia->motivo_egreso_texto],
                ['destino', $estadia->destino, $estadia->destino_texto],
                ['observacion_egreso', null, $estadia->observacion_egreso],
                ['egreso_registrado_por', null, $quien],
                ['egreso_registrado_en', null, $estadia->egreso_registrado_en?->fechaHora()],
            ];
            $egresoAntes = $estadia->egreso_en;
            $estadia->forceFill([
                'estado' => Estadia::ACTIVA, 'activa_usuario_hc_id' => $persona->id, 'egreso_en' => null,
                'motivo_egreso' => null, 'motivo_egreso_texto' => null, 'destino' => null, 'destino_texto' => null,
                'observacion_egreso' => null, 'egreso_registrado_por' => null, 'egreso_registrado_en' => null,
                'revision' => $revision + 1,
            ])->save();
            $this->cierres->exigirAbiertos('reabrir', $estadia, [[$estadia->sede_id, $egresoAntes, null]]);

            foreach ($datos as [$campo, $codigo, $antes]) {
                if (filled($antes)) {
                    $this->historial($estadia, 'reabrir', $motivo, $campo, $codigo, null, $antes);
                }
            }
            if ($fallecida) {
                $this->fichas->cambiarEstadoVital($persona, UsuarioHc::VIVA, null, "Reabrió la estadía: {$motivo}");
            }
            $this->auditor->registrar(AccionAuditoria::EstadiaReabierta, $estadia,
                "Reabrió la estadía n.º {$estadia->id}", ['motivo' => $motivo]);

            return [$estadia, $this->avisoDeCapacidad($sede, $estadia->ingreso_en)];
        });
    }

    /**
     * Anula una estadía activa o egresada (CA-15, CA-27): no se borra nada. Con egreso por
     * «Fallecimiento» pide `persona_viva`.
     */
    public function anular(int $estadiaId, int $revision, string $motivo, ?bool $personaViva = null): Estadia
    {
        return DB::transaction(function () use ($estadiaId, $revision, $motivo, $personaViva) {
            [$estadia, $persona, $motivo] = $this->abrirCorreccion($estadiaId, $revision, $motivo, false, 'anular');

            $fallecida = $estadia->motivo_egreso === Estadia::MOTIVO_FALLECIMIENTO;
            $this->exigirPersonaViva($fallecida, $personaViva, 'No se anuló');

            $antes = $estadia->estado;
            $egreso = $estadia->egreso_en;
            $estadia->forceFill([
                'estado' => Estadia::ANULADA, 'activa_usuario_hc_id' => null, 'anulada_por' => auth()->id(),
                'anulada_en' => now(), 'motivo_anulacion' => $motivo, 'revision' => $revision + 1,
            ])->save();
            $this->cierres->exigirAbiertos('anular', $estadia, [[$estadia->sede_id, $estadia->ingreso_en, $egreso]]);

            $this->historial($estadia, 'anular', $motivo, null, $antes, Estadia::ANULADA, ucfirst($antes), ucfirst(Estadia::ANULADA));
            if ($fallecida) {
                $this->fichas->cambiarEstadoVital($persona, UsuarioHc::VIVA, null, "Anuló la estadía: {$motivo}");
            }
            $this->auditor->registrar(AccionAuditoria::EstadiaAnulada, $estadia,
                "Anuló la estadía n.º {$estadia->id}", ['motivo' => $motivo]);

            return $estadia;
        });
    }

    /** Con egreso por «Fallecimiento» (D5.7): `true` deja la ficha Viva (lo aplica el llamador); otra respuesta rechaza. */
    private function exigirPersonaViva(bool $aplica, ?bool $viva, string $rechazo): void
    {
        if ($aplica && $viva === null) {
            throw $this->error('persona_viva', 'Responde si la persona está viva.');
        }
        if ($aplica && ! $viva) {
            throw $this->error('persona_viva', "{$rechazo}: el egreso es por fallecimiento y la persona no está viva.");
        }
    }

    /**
     * Pasos 1 a 3 de D5 para corregir, reabrir o anular: persona, relectura, permiso, motivo y revisión.
     *
     * @return array{0: Estadia, 1: UsuarioHc, 2: string} la estadía releída, la persona bloqueada y el motivo sin espacios
     */
    private function abrirCorreccion(int $estadiaId, int $revision, string $motivo, bool $egreso = false, string $accion = 'corregir'): array
    {
        $persona = $this->bloquearPersona(Estadia::findOrFail($estadiaId)->usuario_hc_id);
        $estadia = Estadia::findOrFail($estadiaId);
        if ($estadia->estado === Estadia::ANULADA && Gate::allows('view', $estadia)) {
            throw $this->error('revision', "Esta estadía fue anulada: ya no se puede {$accion}. Recarga para ver cómo quedó.");
        }
        // Doble envío de «Reabrir»: un aviso en vez del 403 de la Policy (CA-13).
        if ($accion === 'reabrir' && $estadia->estado === Estadia::ACTIVA && Gate::allows('view', $estadia)) {
            throw $this->error('revision', 'Esta estadía ya está activa: alguien la reabrió. Recarga para ver cómo quedó.');
        }
        $this->autorizar($accion, $estadia);

        $motivo = Str::trim($motivo);
        if ($motivo === '') {
            throw $this->error('motivo', 'Escribe el motivo de '.['corregir' => 'la corrección', 'reabrir' => 'la reapertura', 'anular' => 'la anulación'][$accion].'.');
        }
        if (Str::length($motivo) > 500) {
            throw $this->error('motivo', 'El motivo no puede pasar de 500 caracteres.');
        }
        if ($egreso && $estadia->estado !== Estadia::EGRESADA) {
            throw $this->error('egreso_en', 'Esta estadía todavía no tiene egreso: regístralo primero.');
        }
        $this->exigirRevision($estadia, $revision);

        return [$estadia, $persona, $motivo];
    }

    /**
     * Escribe la estadía corregida, una fila de historial por campo y la auditoría (solo nombres y motivo).
     * $etiquetasExtra: cambios que van a la ficha y no a esta estadía, para la auditoría.
     *
     * @param  list<array{0: string, 1: ?string, 2: ?string, 3: ?string, 4: ?string}>  $filas  campo, código antes, código después, antes, después
     */
    private function guardarCorreccion(Estadia $estadia, int $revision, string $accion, string $motivo, array $nuevos, array $filas, array $etiquetasExtra = [], array $tramos = []): void
    {
        if ($filas === [] && $etiquetasExtra === []) {
            throw $this->error('motivo', 'No cambiaste ningún dato: no hay nada que corregir.');
        }

        $estadia->forceFill($nuevos + ['revision' => $revision + 1])->save();
        $this->cierres->exigirAbiertos($accion, $estadia, $tramos);

        foreach ($filas as [$campo, $codigoAntes, $codigoDespues, $antes, $despues]) {
            $this->historial($estadia, $accion, $motivo, $campo, $codigoAntes, $codigoDespues, $antes, $despues);
        }

        $campos = collect($filas)->pluck(0)->map(fn (string $campo) => self::ETIQUETAS[$campo] ?? $campo)
            ->merge($etiquetasExtra)->unique()->values()->all();
        $parte = $accion === 'corregir_ingreso' ? 'el ingreso' : 'el egreso';
        $this->auditor->registrar(AccionAuditoria::EstadiaCorregida, $estadia,
            "Corrigió {$parte} de la estadía n.º {$estadia->id}", ['campos' => $campos, 'motivo' => $motivo]);
    }

    private function historial(Estadia $estadia, string $accion, string $motivo, ?string $campo, ?string $codigoAntes, ?string $codigoDespues, ?string $antes, ?string $despues = null): void
    {
        CambioEstadia::create(['estadia_id' => $estadia->id, 'user_id' => auth()->id(), 'componente_id' => $this->contexto->componenteId(),
            'accion' => $accion, 'campo' => $campo, 'codigo_antes' => $codigoAntes, 'codigo_despues' => $codigoDespues,
            'antes' => $antes, 'despues' => $despues, 'motivo' => $motivo]);
    }

    /** Filas de historial de los campos que cambiaron; con texto de lista si el campo lo tiene (CA-12). */
    private function filasDeCambio(Estadia $estadia, array $nuevos, array $campos): array
    {
        $filas = [];
        foreach ($campos as $campo) {
            if ($nuevos[$campo] === $estadia->$campo) {
                continue;
            }
            $filas[] = array_key_exists("{$campo}_texto", $nuevos)
                ? [$campo, $estadia->$campo, $nuevos[$campo], $estadia->{"{$campo}_texto"}, $nuevos["{$campo}_texto"]]
                : [$campo, null, null, $estadia->$campo, $nuevos[$campo]];
        }

        return $filas;
    }

    /** Reemplaza las condiciones de la estadía: sale y entra una fila de historial por opción. null = no se tocan. */
    private function cambiarCondiciones(Estadia $estadia, ?array $codigos): array
    {
        if ($codigos === null) {
            return [];
        }
        $tiene = $estadia->respuestas()->where('campo', 'condiciones')->pluck('texto', 'opcion')->all();
        $quedan = $this->condiciones($codigos, $tiene);
        $salen = array_diff_key($tiene, $quedan);
        $entran = array_diff_key($quedan, $tiene);

        $estadia->respuestas()->where('campo', 'condiciones')->whereIn('opcion', array_keys($salen))->delete();
        $estadia->respuestas()->createMany(collect($entran)->map(fn (string $texto, string $codigo) => [
            'campo' => 'condiciones', 'fuente' => 'condiciones', 'opcion' => $codigo, 'texto' => $texto,
        ])->values()->all());

        return [
            ...collect($salen)->map(fn (string $texto, string $codigo) => ['condiciones', $codigo, null, $texto, null])->values()->all(),
            ...collect($entran)->map(fn (string $texto, string $codigo) => ['condiciones', null, $codigo, null, $texto])->values()->all(),
        ];
    }

    /** Motivo y destino del egreso (CA-10); con $estadia, lo que ya tiene se acepta aunque esté retirado (CA-33). */
    private function motivoYDestino(?string $motivoCodigo, ?string $destinoCodigo, ?Estadia $estadia = null): array
    {
        [$motivo, $motivoTexto] = $this->opcion('motivo_egreso', $motivoCodigo, true, $estadia ? $this->actual($estadia, 'motivo_egreso') : null);
        $derivacion = $motivo === Estadia::MOTIVO_DERIVACION;
        if (! $derivacion && filled($destinoCodigo)) {
            throw $this->error('destino', 'El componente destino solo se pide con «Derivación a otro componente».');
        }
        [$destino, $destinoTexto] = $this->opcion('destino', $destinoCodigo, $derivacion, $estadia ? $this->actual($estadia, 'destino') : null);

        return [$motivo, $motivoTexto, $destino, $destinoTexto];
    }

    /** @return array{0: ?string, 1: ?string} código y texto que la estadía ya guarda de una lista */
    private function actual(Estadia $estadia, string $campo): array
    {
        return [$estadia->$campo, $estadia->{"{$campo}_texto"}];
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
        $this->cierres->exigirAbiertos('registrar_ingreso', $estadia, [[$sede->id, $ingreso, null]]);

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
    private function bloquearSedeActiva(int $id, string $salida = 'elige otra sede.'): Sede
    {
        $sede = Sede::whereKey($id)->lockForUpdate()->firstOrFail();
        if (! $sede->activa) {
            throw $this->error('sede_id', "{$sede->nombre} está inactiva: {$salida}");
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
            throw $this->error('revision', 'Alguien guardó un cambio en esta estadía mientras la tenías abierta. Recarga para ver cómo quedó.');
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
     * Sin respuesta: [null, null], o error si es obligatoria. $actual es [código, texto] que ya tiene la estadía.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function opcion(string $campo, ?string $codigo, bool $obligatoria = false, ?array $actual = null): array
    {
        [$lista, $nombre] = self::LISTAS[$campo];

        if (blank($codigo)) {
            if ($obligatoria) {
                throw $this->error($campo, "Elige {$nombre}.");
            }

            return [null, null];
        }
        // Al corregir, lo que la estadía ya tiene se acepta aunque se haya retirado, y conserva su texto (CA-33).
        if ($actual && $codigo === $actual[0]) {
            return $actual;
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
    private function condiciones(array $codigos, array $yaTiene = []): array
    {
        $lista = config('repositorio.ingresos_egresos.condiciones');
        $opciones = UsuarioHc::opciones($lista, $yaTiene);
        $codigos = array_values(array_unique($codigos));

        if (array_diff($codigos, array_keys($opciones)) !== []) {
            throw $this->error('condiciones', 'Una de las condiciones elegidas ya no está disponible: quítala o elige otra.');
        }
        if (UsuarioHc::chocanExcluyentes($lista, $codigos)) {
            $excluyentes = collect($lista['excluyentes'])->map(fn (string $c) => "«{$opciones[$c]}»")->join(', ', ' y ');
            throw $this->error('condiciones', "{$excluyentes} no se combinan con otras condiciones ni entre sí.");
        }

        $elegidas = array_intersect_key($opciones, array_flip($codigos));

        // Las que ya tenía conservan el texto con que se guardaron, aunque estén retiradas (CA-33).
        return array_replace($elegidas, array_intersect_key($yaTiene, $elegidas));
    }

    /** La fecha de fallecimiento de la ficha: vacía = no se conoce; futura se rechaza. */
    private function fechaFallecimiento(mixed $valor): ?Carbon
    {
        if (blank($valor)) {
            return null;
        }
        $fecha = $this->hora($valor);
        if ($fecha->toDateString() > now(config('repositorio.horario.zona'))->toDateString()) {
            throw $this->error('fecha_fallecimiento', 'La fecha de fallecimiento no puede ser futura.');
        }

        return $fecha;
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

        $this->exigirDentroDelMes($hora, $campo);
    }

    private function exigirDentroDelMes(Carbon $hora, string $campo): void
    {
        $limite = now(config('repositorio.horario.zona'))->startOfDay()->subMonthNoOverflow();
        if ($hora->lt($limite) && ! Gate::allows('pasarDelMes', Estadia::class)) {
            throw $this->error($campo, "Solo Coordinación puede usar fechas anteriores al {$limite->format('d/m/Y')}.");
        }
    }

    /** Una fecha que cambia: la nueva no futura ni de hace más de un mes, y la vieja tampoco pasa del mes (CA-28). */
    private function exigirFechaCorregida(Carbon $nueva, CarbonInterface $vieja, string $campo): void
    {
        $this->exigirFechaPermitida($nueva, $campo);
        $this->exigirDentroDelMes(Carbon::instance($vieja), $campo);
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
    private function exigirSinCruces(int $personaId, Carbon $inicio, ?CarbonInterface $fin, int $excepto, string $campo = 'egreso_en'): void
    {
        $otra = $this->validasDe($personaId)->whereKeyNot($excepto)
            ->when($fin, fn ($q) => $q->where('ingreso_en', '<', $fin))
            ->where(fn ($q) => $q->whereNull('egreso_en')->orWhere('egreso_en', '>', $inicio))
            ->first();

        if ($otra) {
            throw $this->error($campo, "Se cruza con otra estadía de esta persona ({$this->descripcion($otra)}).");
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
