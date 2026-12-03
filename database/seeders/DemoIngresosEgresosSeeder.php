<?php

namespace Database\Seeders;

use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Estadia;
use App\Models\Sede;
use App\Models\SedeCapacidad;
use App\Models\User;
use App\Models\UsuarioHc;
use App\Services\ContextoDependencia;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Personas, sedes y estadías INVENTADAS para probar Usuarios HC e Ingresos y egresos
 * (DOC-26, DOC-27). Solo en local: todo cuelga de «DEMO · Básica» y «DEMO ·
 * Estabilización», nombres y documentos son ficticios. Se puede correr varias veces.
 *
 *   php artisan db:seed --class=DemoIngresosEgresosSeeder
 *
 * Deja San Cristóbal (DEMO) llena (3 de 3) para ver el aviso de capacidad, una persona
 * dentro de Estabilización (no se ofrece en Básica), una fallecida (tampoco) y tres
 * disponibles para registrar un ingreso.
 */
class DemoIngresosEgresosSeeder extends Seeder
{
    public const MODULOS = ['usuarios_hc', 'ingresos_egresos'];

    /** Sede => [componente, capacidad]. */
    private const SEDES = [
        'San Cristóbal (DEMO)' => ['basica', 3],
        'Casa de paso (DEMO)' => ['basica', 15],
        'La Granja (DEMO)' => ['estabilizacion', 10],
    ];

    /**
     * Documento => [nombres, apellidos, componente de registro, estadía]. La estadía:
     * [sede, días desde el ingreso, días desde el egreso o null, motivo de egreso].
     */
    private const PERSONAS = [
        '910000001' => [['Ana', 'María'], ['Gómez', '(DEMO)'], 'basica', ['San Cristóbal (DEMO)', 6, null, null]],
        '910000002' => [['Carlos', 'Andrés'], ['Ruiz', '(DEMO)'], 'basica', ['San Cristóbal (DEMO)', 3, null, null]],
        '910000003' => [['Luz', 'Dary'], ['Henao', '(DEMO)'], 'basica', ['San Cristóbal (DEMO)', 1, null, null]],
        '910000004' => [['Jhon', 'Fredy'], ['Zapata', '(DEMO)'], 'basica', ['Casa de paso (DEMO)', 20, 12, 'reintegro_familiar']],
        '910000006' => [['Pedro', 'Pablo'], ['Arango', '(DEMO)'], 'basica', null],
        '910000007' => [['Sandra', 'Milena'], ['Ortiz', '(DEMO)'], 'estabilizacion', ['La Granja (DEMO)', 4, null, null]],
        '910000008' => [['Andrés', 'Felipe'], ['Mesa', '(DEMO)'], 'estabilizacion', ['La Granja (DEMO)', 15, 2, 'derivacion']],
    ];

    public function run(ContextoDependencia $contexto): void
    {
        $dependencia = Dependencia::where('slug', 'inclusion-social')->firstOrFail();
        $contexto->establecer($dependencia);
        $autor = User::where('es_superadmin', true)->value('id');

        $componentes = collect(['basica' => 'DEMO · Básica', 'estabilizacion' => 'DEMO · Estabilización'])
            ->map(fn (string $nombre, string $clave) => $this->componente($dependencia, $clave, $nombre));

        $sedes = collect(self::SEDES)->map(function (array $sede, string $nombre) use ($contexto, $componentes) {
            [$clave, $capacidad] = $sede;
            $contexto->establecerComponente($componentes[$clave]);

            $modelo = Sede::firstOrNew(['nombre' => $nombre]);
            $modelo->fill(['dependencia_id' => $componentes[$clave]->dependencia_id, 'activa' => true])
                ->forceFill(['componente_id' => $componentes[$clave]->id])->save();
            SedeCapacidad::firstOrCreate(['sede_id' => $modelo->id], ['capacidad' => $capacidad, 'vigente_desde' => now()->subMonths(2)->startOfMonth()->toDateString()]);

            return $modelo;
        });

        $hoy = now(config('repositorio.horario.zona'))->startOfHour();

        foreach (self::PERSONAS as $documento => [$nombres, $apellidos, $clave, $estadia]) {
            $contexto->establecerComponente($componentes[$clave]);
            $persona = $this->persona($dependencia, $componentes[$clave], $documento, $nombres, $apellidos, $autor);

            if ($estadia !== null && ! Estadia::entreComponentes()->where('usuario_hc_id', $persona->id)->exists()) {
                $this->estadia($persona, $sedes[$estadia[0]], $hoy, ...array_slice($estadia, 1), autor: $autor);
            }
        }

        $contexto->establecerComponente($componentes['basica']);
        $this->persona($dependencia, $componentes['basica'], null, ['Marta'], ['(DEMO)'], $autor);
        UsuarioHc::where('numero_documento', '910000006')->update(['estado_vital' => UsuarioHc::FALLECIDA, 'fecha_fallecimiento' => $hoy->copy()->subDays(30)->toDateString()]);

        $this->command?->info('Listo: entra a «DEMO · Básica» con el selector de componente y abre Ingresos y egresos.');
    }

    /** Los módulos no son fillable (DOC-25): van con forceFill. */
    private function componente(Dependencia $dependencia, string $clave, string $nombre): Componente
    {
        $componente = Componente::withoutGlobalScopes()->firstOrNew(['dependencia_id' => $dependencia->id, 'slug' => "demo-{$clave}"]);
        $componente->fill(['nombre' => $nombre, 'activo' => true])->forceFill(['modulos' => self::MODULOS])->save();

        return $componente;
    }

    /** Una ficha ficticia; sin documento, «Sin documento» (se busca por el nombre). */
    private function persona(Dependencia $dependencia, Componente $componente, ?string $documento, array $nombres, array $apellidos, ?int $autor): UsuarioHc
    {
        $persona = UsuarioHc::where($documento ? ['numero_documento' => $documento] : ['primer_nombre' => $nombres[0], 'primer_apellido' => $apellidos[0]])->first()
            ?? new UsuarioHc;

        $persona->fill([
            'dependencia_id' => $dependencia->id,
            'tipo_documento' => $documento ? 'CC' : UsuarioHc::SIN_DOCUMENTO,
            'tipo_documento_texto' => $documento ? 'Cédula de ciudadanía' : 'Sin documento',
            'numero_documento' => $documento,
            'primer_nombre' => $nombres[0],
            'segundo_nombre' => $nombres[1] ?? null,
            'primer_apellido' => $apellidos[0],
            'segundo_apellido' => $apellidos[1] ?? null,
        ])->forceFill(['componente_registro_id' => $persona->componente_registro_id ?? $componente->id, 'creado_por' => $autor])->save();

        return $persona;
    }

    private function estadia(UsuarioHc $persona, Sede $sede, Carbon $hoy, int $haceIngreso, ?int $haceEgreso, ?string $motivo, ?int $autor): void
    {
        $egresada = $haceEgreso !== null;
        $motivos = config('repositorio.ingresos_egresos.motivos_egreso.opciones');

        (new Estadia([
            'dependencia_id' => $persona->dependencia_id,
            'usuario_hc_id' => $persona->id,
            'sede_id' => $sede->id,
            'sede_nombre' => $sede->nombre,
            'ingreso_en' => $hoy->copy()->subDays($haceIngreso)->setTime(9, 30),
            'procedencia' => Estadia::PROCEDENCIA_CALLE,
            'procedencia_texto' => 'Intervención calle',
            'comuna' => '10',
            'comuna_texto' => config('repositorio.comunas.10'),
        ]))->forceFill([
            'componente_id' => $sede->componente_id,
            'estado' => $egresada ? Estadia::EGRESADA : Estadia::ACTIVA,
            'activa_usuario_hc_id' => $egresada ? null : $persona->id,
            'registrado_por' => $autor,
            'egreso_en' => $egresada ? $hoy->copy()->subDays($haceEgreso)->setTime(16, 0) : null,
            'motivo_egreso' => $motivo,
            'motivo_egreso_texto' => $motivo ? $motivos[$motivo] : null,
            'destino' => $motivo === Estadia::MOTIVO_DERIVACION ? 'atencion_basica' : null,
            'destino_texto' => $motivo === Estadia::MOTIVO_DERIVACION ? 'Atención básica' : null,
            'egreso_registrado_por' => $egresada ? $autor : null,
            'egreso_registrado_en' => $egresada ? now() : null,
        ])->save();
    }
}
