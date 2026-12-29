<?php

namespace Tests\Feature\Compatibilidad;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Livewire\IngresosEgresos\Estadias;
use App\Models\Auditoria;
use App\Models\CasoCctv;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Derivacion;
use App\Models\EnlaceTurno;
use App\Models\Estadia;
use App\Models\Marcacion;
use App\Models\Nodo;
use App\Models\PuntoCritico;
use App\Models\Sede;
use App\Models\Supervision;
use App\Models\TipoTurno;
use App\Models\User;
use App\Models\UsuarioHc;
use App\Services\Auditor;
use App\Services\ContextoDependencia;
use App\Services\RegistroEstadias;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * DOC-39 (CA-05): las horas, en cualquiera de los tres motores.
 *
 * En MariaDB hay dos clases de columna: `timestamp` (marcada_at, created_at, respondida_at…), que el
 * motor convierte según la zona de la conexión, y `datetime` (visita_at, requerido_at, ingreso_en…),
 * que se guarda tal cual. Además hay fechas solas y horas solas (las del requerimiento).
 *
 * El reloj se fija en un instante dicho en UTC (9:09 p. m. del 15 en Bogotá ya es el 16 en UTC): si
 * la aplicación dejara de trabajar en hora de Bogotá, cambiarían el día y la hora.
 */
class HorasTest extends TestCase
{
    use RefreshDatabase;

    private const AHORA_UTC = '2026-10-16 02:09:00';

    private const DIA = '2026-10-10';

    private Dependencia $dependencia;

    private Componente $calle;

    private Nodo $nodo;

    private Colaborador $persona;

    private User $coordinador;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('repositorio.disco'));
        Notification::fake();
        $this->instante(self::AHORA_UTC);

        $this->dependencia = Dependencia::factory()->create();
        $this->calle = Componente::factory()->create([
            'dependencia_id' => $this->dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle',
            'config' => [
                'jornada_horas' => 8, 'tolerancia_min' => 15, 'horas_max_turno' => 14, 'foto_obligatoria' => false,
                'descanso_min' => 0, 'descanso_parcial_min' => 0,
                'cargos' => ['Educador', 'Apoyo al control territorial'], 'cargos_supervision' => ['Apoyo al control territorial'],
            ],
        ]);
        $this->nodo = Nodo::factory()->conZona()->create(['componente_id' => $this->calle->id, 'nombre' => 'Nodo 1']);
        $this->persona = $this->persona('100100', 'Felipe Apoyo', 'Apoyo al control territorial');
        $this->coordinador = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->calle);
        $this->coordinador->dependencias()->updateExistingPivot($this->dependencia->id, ['responsable_cctv' => true]);
        $this->coordinador->unsetRelation('dependencias');
    }

    public function test_ca05_las_horas_se_guardan_y_se_ven_en_hora_de_bogota(): void
    {
        $this->assertSame('America/Bogota', config('app.timezone'), 'APP_TIMEZONE debe ser America/Bogota.');
        $this->assertSame('2026-10-15 21:09:00', now()->format('Y-m-d H:i:s'));
        $this->sinColumnasConZona();

        // --- Marcación por el enlace público (timestamp): entra a las 1:05 p. m. y sale a las 9:09 p. m.
        $token = $this->enlace('turno');
        $marcar = fn () => $this->post(route('turno.marcar', ['token' => $token]), [
            'cedula' => '100100', 'lat' => 6.2476, 'lng' => -75.5658, 'precision_m' => 15, 'epp' => 'si',
        ])->assertSessionHasNoErrors();

        $this->instante('2026-10-15 18:05:00');
        $marcar()->assertSessionHas('turno.marcado.hora', '1:05 p. m.');
        $this->instante(self::AHORA_UTC);
        $marcar()->assertSessionHas('turno.marcado.hora', '9:09 p. m.');

        $this->assertSame(
            ['2026-10-15 13:05:00', '2026-10-15 21:09:00'],
            DB::table('marcaciones')->where('colaborador_id', $this->persona->id)->orderBy('id')->pluck('marcada_at')->all(),
        );
        $this->assertSame(
            ['15/10/2026 13:05', '15/10/2026 21:09'],
            Marcacion::withoutGlobalScopes()->orderBy('id')->get()->map(fn ($m) => $m->marcada_at->format('d/m/Y H:i'))->all(),
        );

        // --- Supervisión por el enlace público (datetime). Se supervisa a quien está en turno.
        $this->duplaEnTurno();
        $this->supervisar('2026-10-15', '20:45');

        $this->assertSame('2026-10-15 20:45:00', DB::table('supervisiones')->value('visita_at'));
        $this->assertSame('2026-10-15 21:09:00', DB::table('supervisiones')->value('created_at'));

        // --- Derivación creada por la oficina (fecha sola y hora sola).
        $this->crearDerivacion();
        $caso = Derivacion::withoutGlobalScopes()->sole();
        $this->assertSame('2026-10-15', $caso->fecha_requerimiento->toDateString());
        $this->assertSame('21:09', substr($caso->hora_requerimiento, 0, 5));
        $this->assertSame('2026-10-15 21:09:00', DB::table('derivaciones')->value('created_at'));

        // --- Caso de Seguridad CCTV (datetime), con lo que manda un campo datetime-local.
        $cctv = $this->registrarCctv('2026-10-15T20:30');
        $this->assertSame('2026-10-15 20:30:00', DB::table('casos_cctv')->value('requerido_at'));

        // --- Estadía (datetime con HoraColombia).
        $estadia = $this->ingresar('2026-10-15T20:15');
        $this->assertSame('2026-10-15 20:15:00', DB::table('estadias')->value('ingreso_en'));

        // --- Auditoría (timestamp).
        $this->assertSame('2026-10-15 21:09:00', DB::table('auditorias')->where('accion', AccionAuditoria::CasoCreado->value)->value('created_at'));

        // --- En pantalla, todo en 12 h.
        $this->actingAs($this->coordinador);
        $this->get(route('admin.turnos.marcaciones.index'))->assertOk()
            ->assertSee('15/10/2026 1:05 p. m.')->assertSee('15/10/2026 9:09 p. m.')->assertDontSee('15/10/2026 21:09');
        $this->get(route('admin.turnos.supervisiones.index'))->assertOk()->assertSee('15/10/2026 · 8:45 p. m.');
        $this->get(route('admin.turnos.derivaciones.index'))->assertOk()->assertSee('15/10/2026 9:09 p. m.');
        $this->get(route('admin.turnos.derivaciones.show', $caso))->assertOk()->assertSee('15/10/2026 9:09 p. m.');
        $this->get(route('admin.turnos.cctv.show', $cctv))->assertOk()->assertSee('15/10/2026 8:30 p. m.');
        $this->get(route('ingresos-egresos.estadias.show', $estadia))->assertOk()->assertSee('15/10/2026 8:15 p. m.');
        $this->get(route('auditoria.index'))->assertOk()->assertSee('15/10/2026 9:09 p. m.');
    }

    public function test_ca05_el_mediodia_y_la_medianoche_se_leen_bien_en_12_horas(): void
    {
        foreach (['00:00:00', '12:00:00', '23:59:59'] as $hora) {
            Marcacion::factory()->de($this->persona)->create(['marcada_at' => self::DIA.' '.$hora]);
        }

        $this->actingAs($this->coordinador)->get(route('admin.turnos.marcaciones.index'))->assertOk()
            ->assertSee('10/10/2026 12:00 a. m.')->assertSee('10/10/2026 12:00 p. m.')->assertSee('10/10/2026 11:59 p. m.');
    }

    public function test_ca05_los_excel_van_en_24_horas(): void
    {
        Marcacion::factory()->de($this->persona)->create(['marcada_at' => '2026-10-15 13:05:00']);
        Marcacion::factory()->de($this->persona)->salida()->create(['marcada_at' => '2026-10-15 21:09:00']);
        $this->duplaEnTurno();
        $this->supervisar('2026-10-15', '20:45');
        $this->crearDerivacion();
        $this->registrarCctv('2026-10-15T20:30');
        $this->actingAs($this->coordinador);

        // El de Nómina: el reporte de turnos.
        $turnos = $this->excel('admin.turnos.marcaciones.exportar', 'Turnos');
        $fila = collect($turnos)->first(fn (array $f) => $f[0] === '100100');
        $this->assertSame('15/10/2026 13:05', $fila[array_search('Entrada', $turnos[0], true)]);
        $this->assertSame('15/10/2026 21:09', $fila[array_search('Salida', $turnos[0], true)]);

        $derivaciones = $this->excel('admin.turnos.derivaciones.exportar', 'Derivaciones');
        $this->assertSame(['15/10/2026 21:09:00', '15/10/2026', '21:09'], [$derivaciones[1][0], $derivaciones[1][5], $derivaciones[1][6]]);

        $supervisiones = $this->excel('admin.turnos.supervisiones.exportar', 'Supervisiones');
        $this->assertSame(['15/10/2026 21:09:00', '15/10/2026 20:45'], [$supervisiones[1][0], $supervisiones[1][3]]);

        $casos = $this->excel('admin.turnos.cctv.exportar', 'Casos');
        $this->assertSame('15/10/2026 20:30', $casos[1][3]);

        foreach ([$turnos, $derivaciones, $supervisiones, $casos] as $hoja) {
            $this->assertDoesNotMatchRegularExpression('/[ap]\. m\./u', json_encode($hoja, JSON_UNESCAPED_UNICODE));
        }
    }

    public function test_ca05_desde_y_hasta_incluyen_todo_el_dia(): void
    {
        $rango = ['desde' => self::DIA, 'hasta' => self::DIA];
        // Las dos orillas del día, y el segundo de antes y el de después.
        $instantes = ['2026-10-09 23:59:59', '2026-10-10 00:00:00', '2026-10-10 23:59:59', '2026-10-11 00:00:00'];
        $dentro = ['2026-10-10 00:00:00', '2026-10-10 23:59:59'];

        // timestamp: marcaciones y auditoría.
        app(ContextoDependencia::class)->establecer($this->dependencia);
        foreach ($instantes as $instante) {
            Marcacion::factory()->de($this->persona)->create(['marcada_at' => $instante]);
            $this->travelTo(Carbon::parse($instante));
            app(Auditor::class)->registrar(AccionAuditoria::CasoCreado, $this->calle, 'Registro de las '.$instante);
        }
        // datetime: CCTV.
        foreach ($instantes as $instante) {
            CasoCctv::factory()->de($this->calle)->create(['requerido_at' => $instante]);
        }
        // datetime por el formulario público (al minuto): supervisiones.
        $this->instante(self::AHORA_UTC);
        $this->duplaEnTurno();
        foreach ([['2026-10-09', '23:59'], ['2026-10-10', '00:00'], ['2026-10-10', '23:59'], ['2026-10-11', '00:00']] as [$fecha, $hora]) {
            $this->supervisar($fecha, $hora);
        }
        // Fecha sola y hora sola: derivaciones.
        foreach ($instantes as $instante) {
            $this->travelTo(Carbon::parse($instante));
            $this->crearDerivacion();
        }
        $this->instante(self::AHORA_UTC);
        $this->actingAs($this->coordinador);

        $marcaciones = $this->get(route('admin.turnos.marcaciones.index', $rango + ['cedula' => '100100']))->assertOk()->viewData('marcaciones');
        $this->assertSame($dentro, $this->horas($marcaciones->pluck('marcada_at')));

        $registros = $this->get(route('auditoria.index', $rango + ['accion' => AccionAuditoria::CasoCreado->value]))->assertOk()->viewData('registros');
        $this->assertSame(
            ['Registro de las '.$dentro[0], 'Registro de las '.$dentro[1]],
            collect($registros->items())->filter(fn (Auditoria $a) => str_starts_with($a->descripcion, 'Registro de las'))->pluck('descripcion')->sort()->values()->all(),
        );
        // Todo lo del rango, también lo que audita la propia aplicación, es de ese día.
        $this->assertSame([self::DIA], collect($registros->items())->map(fn ($a) => $a->created_at->toDateString())->unique()->values()->all());

        $casos = $this->excel('admin.turnos.cctv.exportar', 'Casos', $rango);
        $this->assertSame(['10/10/2026 00:00', '10/10/2026 23:59'], $this->columna($casos, 3));

        $visitas = $this->excel('admin.turnos.supervisiones.exportar', 'Supervisiones', $rango);
        $this->assertSame(['10/10/2026 00:00', '10/10/2026 23:59'], $this->columna($visitas, 3));

        $derivaciones = $this->excel('admin.turnos.derivaciones.exportar', 'Derivaciones', $rango);
        $this->assertSame(
            ['10/10/2026 00:00', '10/10/2026 23:59'],
            collect(array_slice($derivaciones, 1))->map(fn (array $f) => $f[5].' '.$f[6])->sort()->values()->all(),
        );
    }

    public function test_ca05_desde_y_hasta_de_las_estadias_incluyen_todo_el_dia(): void
    {
        $sede = $this->pararseEnCalle();

        // Al minuto, como las guarda HoraColombia. Egreso = ingreso: cada orilla prueba «desde» y «hasta».
        $estadias = collect(['2026-10-09 23:59:00', '2026-10-10 00:00:00', '2026-10-10 23:59:00', '2026-10-11 00:00:00'])
            ->map(fn (string $hora) => Estadia::factory()->en($this->calle)->egresada()->create([
                'sede_id' => $sede->id, 'sede_nombre' => $sede->nombre, 'ingreso_en' => $hora, 'egreso_en' => $hora,
            ]));

        Livewire::test(Estadias::class)
            ->filterTable('fechas', ['desde' => self::DIA, 'hasta' => self::DIA])
            ->assertCanSeeTableRecords([$estadias[1], $estadias[2]])
            ->assertCanNotSeeTableRecords([$estadias[0], $estadias[3]])
            ->assertSee('10/10/2026 12:00 a. m.')
            ->assertSee('10/10/2026 11:59 p. m.');
    }

    /*
    |--------------------------------------------------------------------------
    | Ayudas
    |--------------------------------------------------------------------------
    */

    /** Fija el reloj en un instante dicho en UTC. */
    private function instante(string $utc): void
    {
        $this->travelTo(Carbon::parse($utc, 'UTC'));
    }

    /** En PostgreSQL una columna «con zona» convertiría las horas: ninguna debe serlo. */
    private function sinColumnasConZona(): void
    {
        $conZona = [];
        foreach (Schema::getTables() as $tabla) {
            foreach (Schema::getColumns($tabla['name']) as $columna) {
                if ($columna['type_name'] === 'timestamptz') {
                    $conZona[] = $tabla['name'].'.'.$columna['name'];
                }
            }
        }

        $this->assertSame([], $conZona);
    }

    private function persona(string $documento, string $nombre, string $cargo): Colaborador
    {
        return Colaborador::factory()->en($this->calle)->create(compact('documento', 'nombre', 'cargo') + ['nodo_id' => $this->nodo->id]);
    }

    private function enlace(string $tipo): string
    {
        $token = EnlaceTurno::generarToken();
        EnlaceTurno::factory()->de($this->calle)->conToken($token)->create(['tipo' => $tipo]);

        return $token;
    }

    /** Quien supervisa y a quien se supervisa tienen que estar en turno (RN-44). */
    private function duplaEnTurno(): void
    {
        foreach ([['300100', 'Marta Apoyo', 'Apoyo al control territorial'], ['200100', 'Ana Dinamizadora', 'Educador']] as $datos) {
            Marcacion::factory()->de($this->persona(...$datos))->create(['marcada_at' => now()->subHour()]);
        }
    }

    private function supervisar(string $fecha, string $hora): void
    {
        $punto = PuntoCritico::firstOrCreate(['componente_id' => $this->calle->id, 'nombre' => 'Parque Bolívar'], ['activo' => true]);
        $turno = TipoTurno::firstOrCreate(
            ['componente_id' => $this->calle->id, 'codigo' => 'N1'],
            ['nombre' => 'Mañana', 'es_turno' => true, 'hora_inicio' => '05:00', 'hora_fin' => '12:30', 'horas_nomina' => 7, 'activo' => true],
        );

        $this->post(route('supervision.registrar', ['token' => $this->enlace('supervision')]), [
            'cedula' => '300100', 'punto_critico_id' => $punto->id, 'nodo_id' => $this->nodo->id,
            'fecha_visita' => $fecha, 'hora_visita' => $hora, 'dinamizador1' => '200100', 'tipo_turno_id' => $turno->id,
            'descripcion_punto' => 'Punto de prueba.', ...array_fill_keys(array_keys(Supervision::CRITERIOS), 5),
            'calificacion_global' => 4, 'incidencia' => 'leve', 'casos_escalados' => 'no', 'recomendaciones' => 'Ninguna.',
            'evidencia1' => $this->archivoJpg(),
        ])->assertSessionHasNoErrors()->assertSessionHas('supervision.registrada');
    }

    private function crearDerivacion(): void
    {
        $this->actingAs($this->coordinador)->post(route('admin.turnos.derivaciones.store'), [
            'clave_formulario' => (string) Str::uuid(), 'componente_id' => $this->calle->id,
            'descripcion' => 'Requiere traslado.', 'remitente' => 'alcaldia',
            'ubicacion' => 'Cra. 65 '.Str::random(6), 'comuna' => 5,
        ])->assertSessionHasNoErrors()->assertSessionHas('caso.creado');
    }

    private function registrarCctv(string $requerido): CasoCctv
    {
        $this->actingAs($this->coordinador)->post(route('admin.turnos.cctv.store'), [
            'clave_formulario' => (string) Str::uuid(), 'entidad' => 'policia', 'requerido_at' => $requerido,
            'cedula_asignado' => $this->persona->documento, 'nodo_id' => $this->nodo->id,
            'descripcion' => 'Persona sospechosa.', 'ubicacion' => 'Cra. 65 #97-121', 'comuna' => 5,
        ])->assertSessionHasNoErrors();

        return CasoCctv::withoutGlobalScopes()->sole();
    }

    /** Sesión de Coordinación parada en Calle, con una sede: lo que hace el middleware. */
    private function pararseEnCalle(): Sede
    {
        $contexto = app(ContextoDependencia::class);
        $contexto->establecer($this->dependencia);
        $contexto->establecerComponente($this->calle);
        $this->actingAs($this->coordinador);

        return Sede::factory()->en($this->calle)->create();
    }

    private function ingresar(string $hora): Estadia
    {
        $sede = $this->pararseEnCalle();

        app(RegistroEstadias::class)->registrarIngreso([
            'usuario_hc_id' => UsuarioHc::factory()->en($this->calle)->create()->id,
            'sede_id' => $sede->id, 'ingreso_en' => $hora, 'procedencia' => 'estabilizacion',
        ]);

        return Estadia::sole();
    }

    /** @return list<list<string|float|null>> */
    private function excel(string $ruta, string $hoja, array $filtros = []): array
    {
        return $this->hojaXlsx($this->get(route($ruta, $filtros))->assertOk(), $hoja);
    }

    /** Los valores de una columna, sin el encabezado y en orden. */
    private function columna(array $hoja, int $indice): array
    {
        return collect(array_slice($hoja, 1))->pluck($indice)->sort()->values()->all();
    }

    private function horas($fechas): array
    {
        return $fechas->map(fn (Carbon $f) => $f->format('Y-m-d H:i:s'))->sort()->values()->all();
    }
}
