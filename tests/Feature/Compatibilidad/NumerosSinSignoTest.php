<?php

namespace Tests\Feature\Compatibilidad;

use App\Enums\RolDependencia;
use App\Livewire\Turnos\TiposTurno;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\EnlaceTurno;
use App\Models\Marcacion;
use App\Models\Nodo;
use App\Models\TipoTurno;
use App\Services\ContextoDependencia;
use Filament\Actions\CreateAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** DOC-39 (CA-31): los números se validan igual en MariaDB y en PostgreSQL. */
class NumerosSinSignoTest extends TestCase
{
    use RefreshDatabase;

    /** Columnas «sin signo» de MariaDB que no son llave, por su tipo. */
    private const COLUMNAS = [
        'tinyint' => [
            'casos_cctv.comuna', 'derivaciones.comuna', 'jobs.attempts', 'recepciones.nodo',
            'supervisiones.c_horario', 'supervisiones.c_presencia', 'supervisiones.c_territorio',
            'supervisiones.c_aplicativos', 'supervisiones.c_protocolos', 'supervisiones.c_epp',
            'supervisiones.c_comunidad', 'supervisiones.c_mediacion', 'supervisiones.c_presentacion',
            'supervisiones.calificacion_global',
        ],
        'smallint' => [
            'marcaciones.minutos_tarde', 'nodos.orden', 'tipos_turno.orden',
            'usuario_hc_caracterizaciones.calle_anios', 'usuario_hc_caracterizaciones.calle_meses',
            'usuario_hc_caracterizaciones.calle_semanas',
        ],
        'int' => [
            'avisos.destinatarios', 'casos_cctv.numero', 'casos_cctv.tiempo_respuesta_min', 'cierres.version',
            'derivaciones.numero', 'derivaciones.tiempo_respuesta_min', 'documento_versiones.numero',
            'enlaces_carga.max_usos', 'enlaces_carga.usos', 'estadias.revision', 'jobs.available_at',
            'jobs.created_at', 'jobs.reserved_at', 'marcaciones.precision_m', 'nodos.radio_m',
            'novedades_turno.minutos', 'sede_capacidades.capacidad', 'supervisiones.precision_m',
            'usuarios_hc.revision',
        ],
        'bigint' => [
            'auditorias.auditable_id', 'cierres.desactualizado_estadia_id', 'cierres.tamano',
            'documento_versiones.tamano', 'estadias.activa_usuario_hc_id', 'notifications.notifiable_id',
            'recepciones.tamano', 'sessions.user_id', 'usuario_hc_fotos.tamano', 'usuarios_hc.foto_id',
        ],
    ];

    public function test_ca31_los_numeros_sin_signo_se_validan_igual_en_postgresql(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            $this->markTestSkipped('SQLite no limita los números: se comprueba en MariaDB y PostgreSQL.');
        }

        DB::getDriverName() === 'pgsql' ? $this->assertRestricciones() : $this->assertColumnasSinSigno();

        $nodo = Nodo::create(['componente_id' => Componente::factory()->create()->id, 'nombre' => 'Nodo 1']);
        $trabajo = ['queue' => 'default', 'payload' => '{}', 'available_at' => 1, 'created_at' => 1];

        // smallint: de 0 a 65 535.
        foreach ([0, 65535] as $valor) {
            DB::table('nodos')->where('id', $nodo->id)->update(['orden' => $valor]);
            $this->assertSame($valor, (int) DB::table('nodos')->where('id', $nodo->id)->value('orden'));
        }
        foreach ([-1, 65536] as $valor) {
            $this->assertRechaza(fn () => DB::table('nodos')->where('id', $nodo->id)->update(['orden' => $valor]), "orden {$valor}");
        }

        // tinyint: de 0 a 255.
        DB::table('jobs')->insert($trabajo + ['attempts' => 255]);
        foreach ([-1, 256] as $valor) {
            $this->assertRechaza(fn () => DB::table('jobs')->insert($trabajo + ['attempts' => $valor]), "attempts {$valor}");
        }

        // int: sin negativos.
        $this->assertRechaza(fn () => DB::table('nodos')->where('id', $nodo->id)->update(['radio_m' => -1]), 'radio_m -1');
    }

    public function test_ca31_el_orden_de_un_tipo_de_turno_fuera_de_rango_da_un_mensaje(): void
    {
        $dependencia = Dependencia::factory()->create();
        $componente = Componente::factory()->create(['dependencia_id' => $dependencia->id]);
        $this->actingAs($this->usuarioCon(RolDependencia::Edicion, $dependencia));
        app(ContextoDependencia::class)->establecer($dependencia);

        $crear = fn (mixed $orden) => Livewire::test(TiposTurno::class)
            ->callAction(TestAction::make(CreateAction::class)->table(), [
                'componente_id' => $componente->id, 'codigo' => 'N1', 'nombre' => 'Mañana', 'es_turno' => false,
                'horas_nomina' => 7, 'orden' => $orden,
            ]);

        foreach ([-1, 65536, 1.5, null] as $malo) {
            $crear($malo)->assertHasFormErrors(['orden']);
        }
        $this->assertSame(0, TipoTurno::count());

        $crear(65535)->assertHasNoFormErrors();
        $this->assertSame(65535, (int) TipoTurno::sole()->orden);
    }

    public function test_ca31_los_usos_maximos_de_un_enlace_fuera_de_rango_dan_un_mensaje(): void
    {
        $dependencia = Dependencia::factory()->create();
        $this->actingAs($this->usuarioCon(RolDependencia::Coordinacion, $dependencia));

        $this->post(route('admin.enlaces.store'), ['max_usos' => '2147483648'])->assertSessionHasErrors('max_usos');
        $this->post(route('admin.enlaces.store'), ['max_usos' => '2147483647'])->assertSessionDoesntHaveErrors('max_usos');
    }

    public function test_ca31_una_precision_fuera_de_rango_da_un_mensaje_en_las_paginas_publicas(): void
    {
        $componente = Componente::factory()->create([
            'dependencia_id' => Dependencia::factory()->create()->id,
            'config' => ['cargos' => ['Apoyo'], 'cargos_supervision' => ['Apoyo']],
        ]);
        // Quien supervisa debe estar registrado y en turno para llegar a la validación del formulario.
        $persona = Colaborador::factory()->en($componente)->create(['documento' => '10010', 'cargo' => 'Apoyo']);
        Marcacion::factory()->de($persona)->create(['marcada_at' => now()->subHour()]);

        foreach (['turno.marcar' => 'turno', 'supervision.registrar' => 'supervision'] as $ruta => $tipo) {
            $token = EnlaceTurno::generarToken();
            EnlaceTurno::factory()->de($componente)->conToken($token)->create(['tipo' => $tipo]);
            $direccion = route($ruta, ['token' => $token]);

            $this->post($direccion, ['cedula' => '10010', 'precision_m' => '2147483648'])->assertSessionHasErrors('precision_m');
            $this->post($direccion, ['cedula' => '10010', 'precision_m' => '2147483647'])->assertSessionDoesntHaveErrors('precision_m');
        }
    }

    private function assertRechaza(callable $guardar, string $caso): void
    {
        try {
            // Punto de guardado: en PostgreSQL un error deja la transacción de la prueba abortada.
            DB::transaction($guardar);
        } catch (QueryException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail("La base aceptó {$caso}.");
    }

    private function assertRestricciones(): void
    {
        $restricciones = collect(DB::select(
            "select conname, pg_get_constraintdef(oid) as definicion from pg_constraint where conname like 'ck\_%\_sin\_signo'"
        ))->pluck('definicion', 'conname');

        $topes = ['tinyint' => 255, 'smallint' => 65535, 'int' => null, 'bigint' => null];

        foreach (self::COLUMNAS as $tipo => $columnas) {
            foreach ($columnas as $nombre) {
                [$tabla, $columna] = explode('.', $nombre);
                $definicion = $restricciones->get("ck_{$tabla}_{$columna}_sin_signo", '');

                $this->assertStringContainsString("{$columna} >= 0", $definicion, $nombre);
                if ($topes[$tipo]) {
                    $this->assertStringContainsString("{$columna} <= {$topes[$tipo]}", $definicion, $nombre);
                }
            }
        }

        $this->assertCount(array_sum(array_map('count', self::COLUMNAS)), $restricciones);
    }

    /** En MariaDB la lista de arriba es la del esquema: una columna nueva «sin signo» obliga a sumarla. */
    private function assertColumnasSinSigno(): void
    {
        $delEsquema = collect(DB::select(
            "select concat(c.table_name, '.', c.column_name) as nombre, c.data_type as tipo
             from information_schema.columns c
             where c.table_schema = ? and c.column_type like '%unsigned%' and c.column_key <> 'PRI'
               and not exists (select 1 from information_schema.key_column_usage k
                   where k.table_schema = c.table_schema and k.table_name = c.table_name
                     and k.column_name = c.column_name and k.referenced_table_name is not null)",
            [DB::getDatabaseName()]
        ))->map(fn ($c) => "{$c->tipo} {$c->nombre}");

        $esperadas = collect(self::COLUMNAS)->flatMap(fn ($columnas, $tipo) => array_map(fn ($c) => "{$tipo} {$c}", $columnas));

        $this->assertEqualsCanonicalizing($esperadas->all(), $delEsquema->all());
    }
}
