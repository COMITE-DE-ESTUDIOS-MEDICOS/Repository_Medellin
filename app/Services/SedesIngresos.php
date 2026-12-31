<?php

namespace App\Services;

use App\Enums\AccionAuditoria;
use App\Models\Estadia;
use App\Models\Sede;
use App\Models\SedeCapacidad;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * DOC-27 (IYE-07, plan D1, D5.4 y D8): toda escritura de sedes y capacidades, solo del
 * superadministrador. Una regla que falla lanza ValidationException y no queda nada.
 */
class SedesIngresos
{
    private const REPETIDA = 'Ya hay una sede con ese nombre en el componente';

    public function __construct(private readonly ContextoDependencia $contexto, private readonly Auditor $auditor, private readonly CierresDePeriodo $cierres) {}

    /** @param  array{nombre: string, capacidad: int|string, vigente_desde: string}  $datos */
    public function crear(array $datos): Sede
    {
        Gate::authorize('create', Sede::class);

        $datos = $this->validar($datos, ['nombre', 'capacidad', 'vigente_desde']);

        return $this->guardando(fn () => DB::transaction(function () use ($datos) {
            $sede = new Sede(['dependencia_id' => $this->contexto->id(), 'nombre' => $datos['nombre'], 'activa' => true]);
            $sede->componente_id = $this->contexto->componenteId();
            $sede->save();

            $this->escribirCapacidad($sede, $datos, null);
            $this->auditar($sede, "Creó la sede {$sede->nombre}", ['cambios' => 'creada', 'capacidad' => $this->texto($datos)]);

            return $sede;
        }));
    }

    public function renombrar(int $id, string $nombre): Sede
    {
        return $this->guardando(fn () => DB::transaction(function () use ($id, $nombre) {
            $sede = $this->bloquear($id);
            $nombre = $this->validar(['nombre' => $nombre], ['nombre'], $sede->id)['nombre'];

            if ($nombre !== $sede->nombre) {
                $antes = $sede->nombre;
                $sede->update(['nombre' => $nombre]);
                // Las estadías anteriores conservan el nombre con que quedaron (CA-26).
                $this->auditar($sede, "Renombró la sede {$antes} a {$nombre}", ['cambios' => 'nombre']);
            }

            return $sede;
        }));
    }

    /** Fila nueva en sede_capacidades: la anterior no se toca. */
    public function cambiarCapacidad(int $id, int|string $capacidad, string $vigenteDesde, ?string $motivo): Sede
    {
        return DB::transaction(function () use ($id, $capacidad, $vigenteDesde, $motivo) {
            $sede = $this->bloquear($id);
            $datos = $this->validar(
                ['capacidad' => $capacidad, 'vigente_desde' => $vigenteDesde, 'motivo' => $motivo],
                ['capacidad', 'vigente_desde', 'motivo'],
            );

            // Una vigencia que cambia algún día de un mes cerrado se rechaza, también al superadministrador
            // (DOC-30, CA-10). Misma capacidad que la vigente: no cambia ningún día (P-01).
            $desde = Carbon::parse($datos['vigente_desde'], config('repositorio.horario.zona'))->startOfDay();
            if ($sede->capacidadEn($desde) !== (int) $datos['capacidad']) {
                $siguiente = $sede->capacidades()->whereDate('vigente_desde', '>', $desde->toDateString())->min('vigente_desde');
                $this->cierres->exigirAbiertos('capacidad', null, [[$sede->id, $desde,
                    $siguiente ? Carbon::parse($siguiente, config('repositorio.horario.zona'))->startOfDay() : null]]);
            }

            $this->escribirCapacidad($sede, $datos, $datos['motivo']);
            $this->auditar($sede, "Cambió la capacidad de {$sede->nombre}", [
                'cambios' => 'capacidad', 'capacidad' => $this->texto($datos), 'motivo' => $datos['motivo'],
            ]);

            return $sede;
        });
    }

    /** Desactivar bloquea la sede antes de contar sus estadías activas (D5.4): sin carreras con un ingreso. */
    public function cambiarActiva(int $id, bool $activa): Sede
    {
        return DB::transaction(function () use ($id, $activa) {
            $sede = $this->bloquear($id);

            if (! $activa) {
                // MariaDB: lectura con bloqueo, ve lo último confirmado aunque la transacción ya hubiera leído
                // antes. PostgreSQL ya lo ve, y bloquear estadías daba bloqueo mutuo con un egreso (la sede
                // ya está bloqueada: nadie puede ingresar en ella).
                $dentro = Estadia::where('sede_id', $sede->id)->where('estado', Estadia::ACTIVA)
                    ->when(DB::getDriverName() !== 'pgsql', fn ($q) => $q->lockForUpdate())->count();
                if ($dentro > 0) {
                    throw ValidationException::withMessages([
                        'activa' => "{$sede->nombre} tiene {$dentro} ".($dentro === 1 ? 'persona dentro' : 'personas dentro').'; regístrales el egreso antes de desactivarla',
                    ]);
                }
            }

            if ($sede->activa !== $activa) {
                $sede->update(['activa' => $activa]);
                $this->auditar($sede, ($activa ? 'Activó' : 'Desactivó')." la sede {$sede->nombre}", ['cambios' => $activa ? 'activada' : 'desactivada']);
            }

            return $sede;
        });
    }

    /** Releída con los scopes (otra dependencia u otro componente: no existe) y autorizada sobre lo releído. */
    private function bloquear(int $id): Sede
    {
        $sede = Sede::whereKey($id)->lockForUpdate()->firstOrFail();
        Gate::authorize('update', $sede);

        return $sede;
    }

    private function escribirCapacidad(Sede $sede, array $datos, ?string $motivo): void
    {
        SedeCapacidad::create([
            'sede_id' => $sede->id,
            'capacidad' => $datos['capacidad'],
            'vigente_desde' => $datos['vigente_desde'],
            'motivo' => $motivo,
            'user_id' => auth()->id(),
        ]);
    }

    private function texto(array $datos): string
    {
        return $datos['capacidad'].' desde '.Carbon::parse($datos['vigente_desde'])->format('d/m/Y');
    }

    private function auditar(Sede $sede, string $descripcion, array $datos): void
    {
        $this->auditor->registrar(AccionAuditoria::SedeGuardada, $sede, $descripcion, $datos);
    }

    /** El índice único (carrera, o MySQL que iguala tildes y mayúsculas) da el mismo mensaje que la regla. */
    private function guardando(callable $guardar): mixed
    {
        try {
            return $guardar();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['nombre' => self::REPETIDA]);
        }
    }

    /** @param  list<string>  $campos */
    private function validar(array $datos, array $campos, ?int $ignorar = null): array
    {
        $reglas = [
            'nombre' => ['required', 'string', 'max:120', Rule::unique('sedes', 'nombre')
                ->where('componente_id', $this->contexto->componenteId())->ignore($ignorar)],
            'capacidad' => ['required', 'integer', 'min:1', 'max:99999'],
            'vigente_desde' => ['required', 'date_format:Y-m-d'],
            'motivo' => ['required', 'string', 'max:500'],
        ];

        // Espacios repetidos dentro del texto cuentan como uno: «San  Cristóbal» es «San Cristóbal».
        $datos = array_map(fn ($valor) => is_string($valor) ? trim(preg_replace('/\s+/u', ' ', $valor)) : $valor, $datos);

        return Validator::make($datos, array_intersect_key($reglas, array_flip($campos)), [
            'nombre.unique' => self::REPETIDA,
            'nombre.required' => 'Escribe el nombre de la sede.',
            'nombre.max' => 'El nombre de la sede puede tener hasta 120 caracteres.',
            'capacidad.max' => 'La capacidad puede ser hasta 99.999 personas (5 dígitos).',
            'capacidad.*' => 'La capacidad es un número entero mayor que cero.',
            'vigente_desde.*' => 'Elige desde qué fecha vale la capacidad.',
            'motivo.required' => 'Escribe el motivo del cambio de capacidad.',
            'motivo.max' => 'El motivo puede tener hasta 500 caracteres.',
        ])->validate();
    }
}
