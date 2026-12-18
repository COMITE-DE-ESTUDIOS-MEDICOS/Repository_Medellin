<?php

namespace Tests\Feature;

use App\Models\Carpeta;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Marcacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * DOC-39: `datos:copiar`. El origen es un archivo SQLite temporal (conexión
 * «copia», con todas las migraciones); el destino es la base de las pruebas,
 * sea cual sea su motor.
 */
class CopiarDatosTest extends TestCase
{
    use RefreshDatabase;

    private static ?string $plantilla = null;

    private string $archivo;

    private int $carpetaA;

    private int $carpetaB;

    private int $marcacion1;

    private int $marcacion2;

    protected function setUp(): void
    {
        parent::setUp();

        if (self::$plantilla === null) {
            self::$plantilla = tempnam(sys_get_temp_dir(), 'plantilla');
            $this->conectarCopia(self::$plantilla);
            Artisan::call('migrate', ['--database' => 'copia', '--force' => true]);
            DB::purge('copia');
        }

        $this->archivo = tempnam(sys_get_temp_dir(), 'copia');
        copy(self::$plantilla, $this->archivo);
        $this->conectarCopia($this->archivo);
    }

    protected function tearDown(): void
    {
        DB::purge('copia');
        @unlink($this->archivo);

        parent::tearDown();
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$plantilla) {
            @unlink(self::$plantilla);
            self::$plantilla = null;
        }

        parent::tearDownAfterClass();
    }

    private function conectarCopia(string $ruta): void
    {
        config(['database.connections.copia' => [
            'driver' => 'sqlite', 'database' => $ruta, 'prefix' => '', 'foreign_key_constraints' => true,
        ]]);
        DB::purge('copia');
    }

    /** Arma los datos en el origen: los modelos y las fábricas escriben en la conexión por defecto. */
    private function enOrigen(callable $armar): void
    {
        $normal = DB::getDefaultConnection();
        DB::setDefaultConnection('copia');

        try {
            $armar();
        } finally {
            DB::setDefaultConnection($normal);
        }
    }

    private function sembrarOrigen(string $marcadaAt = '2026-03-04 10:11:12'): void
    {
        $this->enOrigen(function () use ($marcadaAt) {
            $dep = Dependencia::factory()->create(['nombre' => 'Inclusión Social Peña']);
            $usuarios = User::factory()->count(2)->create();
            $comp = Componente::factory()->conReglas(['zeta' => 1, 'alfa' => ['y' => [2, 1], 'b' => true]])
                ->create(['dependencia_id' => $dep->id]);

            // Una carpeta hija que apunta a una carpeta MÁS NUEVA que ella.
            $a = Carpeta::factory()->create(['dependencia_id' => $dep->id, 'nombre' => 'Ñandú de Año Nuevo', 'activa' => false]);
            $b = Carpeta::factory()->create(['dependencia_id' => $dep->id, 'nombre' => 'Atención médica']);
            DB::table('carpetas')->where('id', $a->id)->update(['carpeta_id' => $b->id]);
            $this->carpetaA = $a->id;
            $this->carpetaB = $b->id;

            // Una marcación reemplazada por otra más nueva.
            $col = Colaborador::factory()->en($comp)->create(['nombre' => 'José Núñez']);
            $m1 = Marcacion::factory()->de($col)->create(['marcada_at' => $marcadaAt, 'fuera_de_zona' => true]);
            $m2 = Marcacion::factory()->de($col)->salida()->create(['marcada_at' => '2026-03-04 18:00:00']);
            DB::table('marcaciones')->where('id', $m1->id)->update(['reemplazada_por_id' => $m2->id]);
            $this->marcacion1 = $m1->id;
            $this->marcacion2 = $m2->id;

            // La pivote sin id.
            $grupo = DB::table('grupos_custodia')->insertGetId([
                'dependencia_id' => $dep->id, 'nombre' => 'Nodo ñ', 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($usuarios as $u) {
                DB::table('grupo_custodia_usuario')->insert([
                    'grupo_custodia_id' => $grupo, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
    }

    public function test_copia_completa_con_booleanos_json_tildes_autorreferencias_y_pivote(): void
    {
        $this->sembrarOrigen();

        $this->artisan('datos:copiar', ['origen' => 'copia'])->assertExitCode(0);

        foreach (['dependencias', 'users', 'componentes', 'carpetas', 'colaboradores', 'marcaciones', 'grupos_custodia', 'grupo_custodia_usuario'] as $tabla) {
            $this->assertSame(
                DB::connection('copia')->table($tabla)->count(),
                DB::table($tabla)->count(),
                "Faltan filas en {$tabla}.",
            );
        }

        $this->assertSame('Inclusión Social Peña', DB::table('dependencias')->value('nombre'));
        $this->assertSame('Ñandú de Año Nuevo', DB::table('carpetas')->where('id', $this->carpetaA)->value('nombre'));
        $this->assertSame('José Núñez', DB::table('colaboradores')->value('nombre'));

        // Booleanos.
        $this->assertFalse((bool) DB::table('carpetas')->where('id', $this->carpetaA)->value('activa'));
        $this->assertTrue((bool) DB::table('carpetas')->where('id', $this->carpetaB)->value('activa'));
        $this->assertTrue((bool) DB::table('marcaciones')->where('id', $this->marcacion1)->value('fuera_de_zona'));
        $this->assertFalse((bool) DB::table('marcaciones')->where('id', $this->marcacion2)->value('fuera_de_zona'));

        // JSON.
        $config = json_decode(DB::table('componentes')->value('config'), true);
        $this->assertSame(1, $config['zeta']);
        $this->assertSame([2, 1], $config['alfa']['y']);

        // Autorreferencias hacia filas más nuevas.
        $this->assertEquals($this->carpetaB, DB::table('carpetas')->where('id', $this->carpetaA)->value('carpeta_id'));
        $this->assertEquals($this->marcacion2, DB::table('marcaciones')->where('id', $this->marcacion1)->value('reemplazada_por_id'));

        // Fechas.
        $this->assertStringStartsWith('2026-03-04 10:11:12', (string) DB::table('marcaciones')->where('id', $this->marcacion1)->value('marcada_at'));

        // El siguiente insert no choca con lo copiado.
        $nueva = DB::table('dependencias')->insertGetId([
            'nombre' => 'Nueva', 'slug' => 'nueva', 'activa' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertGreaterThan((int) DB::table('dependencias')->where('id', '<>', $nueva)->max('id'), $nueva);
    }

    public function test_avisa_de_fechas_en_el_futuro_sin_fallar(): void
    {
        $this->sembrarOrigen('2037-01-01 00:00:00');

        $this->artisan('datos:copiar', ['origen' => 'copia'])
            ->expectsOutputToContain('fecha futura')
            ->assertExitCode(0);
    }

    public function test_aborta_si_el_destino_no_esta_vacio_y_no_cambia_nada(): void
    {
        $this->sembrarOrigen();
        Dependencia::factory()->create();

        $this->artisan('datos:copiar', ['origen' => 'copia'])
            ->expectsOutputToContain('El destino no está vacío')
            ->assertExitCode(1);

        $this->assertSame(1, DB::table('dependencias')->count());
        $this->assertSame(0, DB::table('carpetas')->count());
    }

    public function test_aborta_si_las_migraciones_difieren(): void
    {
        $this->sembrarOrigen();
        DB::connection('copia')->table('migrations')->orderByDesc('id')->limit(1)->delete();

        $this->artisan('datos:copiar', ['origen' => 'copia'])
            ->expectsOutputToContain('Las migraciones no coinciden')
            ->assertExitCode(1);

        $this->assertSame(0, DB::table('carpetas')->count());
    }

    public function test_aborta_si_origen_y_destino_son_la_misma_base(): void
    {
        $this->artisan('datos:copiar', ['origen' => config('database.default')])
            ->expectsOutputToContain('la misma base')
            ->assertExitCode(1);
    }

    public function test_solo_verificar_detecta_un_valor_cambiado(): void
    {
        $this->sembrarOrigen();
        $this->artisan('datos:copiar', ['origen' => 'copia'])->assertExitCode(0);

        $this->artisan('datos:copiar', ['origen' => 'copia', '--solo-verificar' => true])->assertExitCode(0);

        DB::table('carpetas')->where('id', $this->carpetaB)->update(['nombre' => 'Otro nombre']);

        $this->artisan('datos:copiar', ['origen' => 'copia', '--solo-verificar' => true])
            ->expectsOutputToContain('DIFIERE')
            ->assertExitCode(1);
    }

    /** DOC-39 §3: la cola de trabajos no se copia; un trabajo pendiente se perdería, así que detiene la copia. */
    public function test_un_trabajo_pendiente_en_la_cola_del_origen_detiene_la_copia(): void
    {
        $this->sembrarOrigen();
        DB::connection('copia')->table('jobs')->insert([
            'queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => time(), 'created_at' => time(),
        ]);

        $this->artisan('datos:copiar', ['origen' => 'copia'])
            ->expectsOutputToContain('trabajo(s) pendiente(s)')
            ->assertExitCode(1);

        $this->assertSame(0, DB::table('dependencias')->count());
        $this->assertSame(0, DB::table('jobs')->count());
    }

    /** DOC-39 §3: los trabajos fallidos tampoco se copian; se avisa y la copia sigue. */
    public function test_los_trabajos_fallidos_no_se_copian_y_se_avisa(): void
    {
        $this->sembrarOrigen();
        DB::connection('copia')->table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default',
            'payload' => '{}', 'exception' => 'Prueba', 'failed_at' => now(),
        ]);

        $this->artisan('datos:copiar', ['origen' => 'copia'])
            ->expectsOutputToContain('trabajo(s) fallido(s)')
            ->assertExitCode(0);

        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(1, DB::table('dependencias')->count());
    }

    public function test_un_valor_que_postgresql_no_acepta_detiene_la_copia_y_deja_el_destino_vacio(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Solo aplica a PostgreSQL.');
        }

        $this->sembrarOrigen();
        $mala = null;
        $this->enOrigen(function () use (&$mala) {
            $mala = Carpeta::factory()->create([
                'dependencia_id' => DB::connection('copia')->table('dependencias')->value('id'),
                'nombre' => "Mala\0cosa",
            ])->id;
        });

        $this->artisan('datos:copiar', ['origen' => 'copia'])
            ->expectsOutputToContain("tabla «carpetas», id={$mala}")
            ->assertExitCode(1);

        $this->assertSame(0, DB::table('carpetas')->count());
        $this->assertSame(0, DB::table('dependencias')->count());
    }
}
