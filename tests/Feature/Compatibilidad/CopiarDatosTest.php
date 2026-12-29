<?php

namespace Tests\Feature\Compatibilidad;

use App\Models\Carpeta;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Derivacion;
use App\Models\EnlaceCarga;
use App\Models\EnlaceTurno;
use App\Models\Marcacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * DOC-39 (CA-38, CA-39): `datos:copiar`. El origen es un archivo SQLite temporal
 * (conexión «copia», con todas las migraciones); el destino es la base de las
 * pruebas, sea cual sea su motor.
 */
class CopiarDatosTest extends TestCase
{
    use RefreshDatabase;

    /** No es de ninguna base: no puede aparecer en ninguna salida del comando. */
    private const SECRETO = 'clave-secreta-que-no-se-muestra';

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
            // SQLite no la usa: está para comprobar que el comando no la imprime.
            'password' => self::SECRETO,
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

    public function test_ca38_la_copia_completa_con_booleanos_json_tildes_autorreferencias_y_pivote(): void
    {
        $this->sembrarOrigen();
        DB::connection('copia')->table('sessions')->insert(['id' => 'sesion-de-prueba', 'payload' => '', 'last_activity' => time()]);
        DB::connection('copia')->table('cache')->insert(['key' => 'llave-de-prueba', 'value' => 's:1:"a";', 'expiration' => time() + 60]);

        $this->artisan('datos:copiar', ['origen' => 'copia'])
            ->doesntExpectOutputToContain(self::SECRETO)
            ->assertExitCode(0);

        $this->assertSame(0, DB::table('sessions')->where('id', 'sesion-de-prueba')->count());
        $this->assertSame(0, DB::table('cache')->where('key', 'llave-de-prueba')->count());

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

    public function test_ca38_la_copia_avisa_de_fechas_en_el_futuro_sin_fallar(): void
    {
        $this->sembrarOrigen('2037-01-01 00:00:00');

        $this->artisan('datos:copiar', ['origen' => 'copia'])
            ->expectsOutputToContain('fecha futura')
            ->assertExitCode(0);
    }

    public function test_ca39_aborta_si_el_destino_no_esta_vacio_y_no_cambia_nada(): void
    {
        $this->sembrarOrigen();
        Dependencia::factory()->create();

        $this->artisan('datos:copiar', ['origen' => 'copia'])
            ->expectsOutputToContain('El destino no está vacío')
            ->assertExitCode(1);

        $this->assertSame(1, DB::table('dependencias')->count());
        $this->assertSame(0, DB::table('carpetas')->count());
    }

    public function test_ca39_aborta_si_las_migraciones_difieren(): void
    {
        $this->sembrarOrigen();
        DB::connection('copia')->table('migrations')->orderByDesc('id')->limit(1)->delete();

        $this->artisan('datos:copiar', ['origen' => 'copia'])
            ->expectsOutputToContain('Las migraciones no coinciden')
            ->assertExitCode(1);

        $this->assertSame(0, DB::table('carpetas')->count());
    }

    public function test_ca39_aborta_si_origen_y_destino_son_la_misma_base(): void
    {
        $this->artisan('datos:copiar', ['origen' => config('database.default')])
            ->expectsOutputToContain('la misma base')
            ->assertExitCode(1);
    }

    public function test_ca38_solo_verificar_detecta_un_valor_cambiado(): void
    {
        $this->sembrarOrigen();
        $this->artisan('datos:copiar', ['origen' => 'copia'])->assertExitCode(0);

        $this->artisan('datos:copiar', ['origen' => 'copia', '--solo-verificar' => true])->assertExitCode(0);

        DB::table('carpetas')->where('id', $this->carpetaB)->update(['nombre' => 'Otro nombre']);

        $this->artisan('datos:copiar', ['origen' => 'copia', '--solo-verificar' => true])
            ->expectsOutputToContain('DIFIERE')
            ->assertExitCode(1);
    }

    /** La cola de trabajos no se copia; un trabajo pendiente se perdería, así que detiene la copia. */
    public function test_ca39_un_trabajo_pendiente_en_la_cola_del_origen_detiene_la_copia(): void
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

    /** Los trabajos fallidos tampoco se copian; se avisa y la copia sigue. */
    public function test_ca38_los_trabajos_fallidos_no_se_copian_y_se_avisa(): void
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

    public function test_ca39_un_valor_que_postgresql_no_acepta_detiene_la_copia_y_deja_el_destino_vacio(): void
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

    public function test_ca38_la_copia_queda_igual_de_ida_y_de_vuelta(): void
    {
        $this->sembrarOrigen();
        $this->enOrigen(function () {
            $carpeta = Carpeta::withoutGlobalScopes()->findOrFail($this->carpetaB);
            EnlaceCarga::factory()->hacia($carpeta)->conToken('token-de-carga-de-prueba')->create();
            EnlaceTurno::factory()->de(Componente::withoutGlobalScopes()->firstOrFail())->conToken('token-de-turno-de-prueba')->create();
        });
        $cifrados = $this->cifrados('copia');

        $this->artisan('datos:copiar', ['origen' => 'copia'])->assertExitCode(0);

        // Lo cifrado pasa tal cual: ni se descifra ni se vuelve a cifrar.
        $this->assertSame($cifrados, $this->cifrados(config('database.default')));
        $this->assertSame('token-de-carga-de-prueba', EnlaceCarga::withoutGlobalScopes()->firstOrFail()->token());

        // Algo creado ya en el destino antes de volver.
        $nueva = Dependencia::factory()->create(['nombre' => 'Creada después de la ida'])->id;

        $vuelta = tempnam(sys_get_temp_dir(), 'vuelta');
        copy(self::$plantilla, $vuelta);
        config(['database.connections.vuelta' => ['database' => $vuelta] + config('database.connections.copia')]);

        try {
            $salida = $this->salida(['origen' => config('database.default'), '--hacia' => 'vuelta'], 0);
            $this->assertStringContainsString('Todo coincide', $salida);

            $base = DB::connection('vuelta');
            $this->assertSame($cifrados, $this->cifrados('vuelta'));
            $this->assertSame('Creada después de la ida', $base->table('dependencias')->where('id', $nueva)->value('nombre'));
            $this->assertEquals($this->carpetaB, $base->table('carpetas')->where('id', $this->carpetaA)->value('carpeta_id'));
            $this->assertStringStartsWith('2026-03-04 10:11:12', (string) $base->table('marcaciones')->where('id', $this->marcacion1)->value('marcada_at'));
        } finally {
            DB::purge('vuelta');
            @unlink($vuelta);
        }
    }

    /** DOC-39 (CA-27): el borrado lógico viaja con la copia. */
    public function test_ca27_los_registros_eliminados_siguen_eliminados_despues_de_la_copia(): void
    {
        $this->sembrarOrigen();
        $viva = $eliminada = null;
        $this->enOrigen(function () use (&$viva, &$eliminada) {
            $de = (array) DB::connection('copia')->table('colaboradores')->first(['dependencia_id', 'componente_id']);
            // Sin el modelo: en SQLite guardaría la fecha con hora y la copia vería una diferencia que con MySQL no existe.
            $crear = fn () => DB::connection('copia')->table('derivaciones')->insertGetId($de + [
                'fecha_requerimiento' => '2026-05-06', 'hora_requerimiento' => '07:00:00', 'entidad' => 'Entidad de prueba',
                'descripcion' => 'Caso de prueba', 'ubicacion' => 'Sitio de prueba', 'estado' => Derivacion::PENDIENTE,
            ]);
            $viva = $crear();
            $eliminada = $crear();
            DB::connection('copia')->table('derivaciones')->where('id', $eliminada)->update(['deleted_at' => '2026-05-06 07:08:09']);
        });

        $this->artisan('datos:copiar', ['origen' => 'copia'])->assertExitCode(0)->run();

        $this->assertEquals([$viva], Derivacion::pluck('id')->all());
        $this->assertEqualsCanonicalizing([$viva, $eliminada], Derivacion::withTrashed()->pluck('id')->all());
        $this->assertSame('2026-05-06 07:08:09', Derivacion::withTrashed()->findOrFail($eliminada)->deleted_at?->format('Y-m-d H:i:s'));
    }

    /** @return array<string, list<string>> el texto cifrado tal como está en la base */
    private function cifrados(string $conexion): array
    {
        return collect(['enlaces_carga', 'enlaces_turno'])
            ->mapWithKeys(fn ($t) => [$t => DB::connection($conexion)->table($t)->orderBy('id')->pluck('token_cifrado')->all()])
            ->all();
    }

    /**
     * MySQL y MariaDB ven las tablas de todas las bases del servidor; en PostgreSQL
     * lo equivalente es otro esquema. Ninguna de las dos cosas puede entrar en la copia.
     */
    public function test_ca38_la_copia_solo_lee_las_tablas_de_su_base(): void
    {
        $motor = DB::getDriverName();
        if ($motor === 'sqlite') {
            $this->markTestSkipped('En SQLite cada base es un archivo aparte.');
        }

        // Por otra conexión: crear la base ajena no toca la transacción de la prueba.
        config(['database.connections.ajena' => config('database.connections.'.config('database.default'))]);
        $ajena = $motor === 'pgsql' ? 'ajena_prueba' : DB::getDatabaseName().'_ajena_prueba';
        [$crear, $borrar] = $motor === 'pgsql'
            ? ["create schema {$ajena}", "drop schema if exists {$ajena} cascade"]
            : ["create database `{$ajena}`", "drop database if exists `{$ajena}`"];
        $otra = DB::connection('ajena');

        try {
            $otra->statement($borrar);
            $otra->statement($crear);
            // Una tabla que no existe en Documenta y otra con el nombre de una que sí.
            $otra->statement("create table {$ajena}.tabla_de_otro (id int primary key)");
            $otra->statement("create table {$ajena}.users (columna_de_otro int)");
            $this->sembrarOrigen();
            $consultas = [];
            DB::listen(function ($consulta) use (&$consultas) {
                $consultas[] = $consulta->sql;
            });

            $this->artisan('datos:copiar', ['origen' => 'copia'])
                ->doesntExpectOutputToContain('de_otro')
                ->assertExitCode(0);

            // Se preguntó por las columnas de las tablas propias y por ninguna ajena.
            $preguntado = implode("\n", $consultas);
            $this->assertStringContainsString("'carpetas'", $preguntado);
            $this->assertStringNotContainsString('tabla_de_otro', $preguntado);
            $this->assertSame(1, DB::table('dependencias')->count());
        } finally {
            $otra->statement($borrar);
            DB::purge('ajena');
        }
    }

    public function test_ca39_la_copia_no_deja_datos_a_medias(): void
    {
        $this->sembrarOrigen();
        $origen = DB::connection('copia');
        $origen->statement('PRAGMA foreign_keys = OFF');

        // Falla al insertar: la carpeta apunta a una dependencia que no existe.
        $dependencia = $origen->table('dependencias')->value('id');
        $origen->table('carpetas')->where('id', $this->carpetaB)->update(['dependencia_id' => 999999]);

        $this->assertStringContainsString("tabla «carpetas», id={$this->carpetaB}", $this->salida(['origen' => 'copia']));
        $this->assertDestinoVacio();

        // Falla al final, al completar la referencia a otra fila de la misma tabla.
        $origen->table('carpetas')->where('id', $this->carpetaB)->update(['dependencia_id' => $dependencia]);
        $origen->table('carpetas')->where('id', $this->carpetaA)->update(['carpeta_id' => 999999]);

        $this->assertStringContainsString("tabla «carpetas», id={$this->carpetaA}", $this->salida(['origen' => 'copia']));
        $this->assertDestinoVacio();
    }

    private function assertDestinoVacio(): void
    {
        foreach (['dependencias', 'users', 'componentes', 'carpetas', 'colaboradores', 'marcaciones'] as $tabla) {
            $this->assertSame(0, DB::table($tabla)->count(), "Quedaron filas en {$tabla}.");
        }
    }

    public function test_ca39_ninguna_salida_muestra_la_contrasena(): void
    {
        // Un error que sí la trae: SQLite repite la ruta que no encuentra, y aquí es la contraseña.
        config(['database.connections.mala' => ['database' => self::SECRETO] + config('database.connections.copia')]);

        $this->assertStringContainsString('***', $this->salida(['origen' => 'mala']));

        // En producción describe las dos bases antes de preguntar.
        $this->sembrarOrigen();
        $this->preguntaSinMostrarLaContrasena(['origen' => 'copia'], 'Origen:  sqlite, archivo');

        if (DB::getDriverName() !== 'sqlite') {
            // La base de la prueba con su misma sesión, pero con la contraseña secreta en la configuración.
            $real = DB::connection();
            DB::extend('disfrazada', fn () => new ($real::class)(
                $real->getPdo(), $real->getDatabaseName(), '', ['password' => self::SECRETO] + $real->getConfig(),
            ));
            config(['database.connections.disfrazada' => ['driver' => DB::getDriverName()]]);
            $linea = DB::getDriverName().', servidor '.$real->getConfig('host');

            $this->preguntaSinMostrarLaContrasena(['origen' => 'copia', '--hacia' => 'disfrazada'], "Destino: {$linea}");

            $vacia = tempnam(sys_get_temp_dir(), 'vacia');
            copy(self::$plantilla, $vacia);
            config(['database.connections.vacia' => ['database' => $vacia] + config('database.connections.copia')]);
            try {
                $this->preguntaSinMostrarLaContrasena(['origen' => 'disfrazada', '--hacia' => 'vacia'], "Origen:  {$linea}");
            } finally {
                DB::purge('vacia');
                @unlink($vacia);
            }
        }

        $this->assertDestinoVacio();
    }

    private function preguntaSinMostrarLaContrasena(array $parametros, string $linea): void
    {
        $this->app['env'] = 'production';

        try {
            $salida = $this->salida($parametros);
        } finally {
            $this->app['env'] = 'testing';
        }

        $this->assertStringContainsString($linea, $salida);
        $this->assertStringContainsString('Cancelado. No se copió nada.', $salida);
    }

    /**
     * Toda la salida de una corrida, comprobando el código y que no traiga la contraseña. No usa
     * `$this->artisan()`: ahí la línea que cumple un «contiene» ya no la revisa el «no contiene».
     * Sin interacción: una pregunta se responde con «no» en vez de quedarse esperando.
     */
    private function salida(array $parametros, int $esperado = 1): string
    {
        $this->withoutMockingConsoleOutput();
        $codigo = Artisan::call('datos:copiar', $parametros + ['--no-interaction' => true]);
        $salida = Artisan::output();
        $this->mockConsoleOutput = true;

        $this->assertSame($esperado, $codigo, $salida);
        $this->assertStringNotContainsString(self::SECRETO, $salida);

        return $salida;
    }

    public function test_ca39_no_copia_ni_verifica_una_base_contra_si_misma_con_otro_nombre(): void
    {
        $this->sembrarOrigen();

        // El mismo archivo, escrito de otra forma.
        config(['database.connections.gemela' => [
            'database' => dirname($this->archivo).DIRECTORY_SEPARATOR.'.'.DIRECTORY_SEPARATOR.basename($this->archivo),
        ] + config('database.connections.copia')]);
        $this->assertSeNiega(['origen' => 'copia', '--hacia' => 'gemela']);

        $motor = DB::getDriverName();
        if ($motor !== 'sqlite') {
            // La base de la prueba por otra conexión y declarada de otra forma.
            $otra = config('database.connections.'.config('database.default'));
            if ($motor === 'pgsql') {
                $otra['host'] = $otra['host'] === '127.0.0.1' ? 'localhost' : $otra['host'];
            } else {
                $otra['driver'] = $otra['driver'] === 'mysql' ? 'mariadb' : 'mysql';
            }
            config(['database.connections.gemela' => $otra]);
            DB::purge('gemela');
            $this->assertSeNiega(['origen' => 'gemela']);
        }

        DB::purge('gemela');
    }

    private function assertSeNiega(array $parametros): void
    {
        foreach ([false, true] as $soloVerificar) {
            $this->artisan('datos:copiar', $parametros + ['--solo-verificar' => $soloVerificar])
                ->expectsOutputToContain('la misma base')
                ->assertExitCode(1)
                ->run();
        }
    }

    /** Un fallo en la consulta que cumpla $cuando, con un mensaje que trae datos y la contraseña. */
    private function fallarEn(callable $cuando): void
    {
        DB::listen(function ($consulta) use ($cuando) {
            if ($cuando($consulta->sql)) {
                throw new RuntimeException('Error con persona@ejemplo.test y '.self::SECRETO);
            }
        });
    }

    public function test_ca39_si_la_verificacion_falla_dice_como_quedo_el_destino_sin_mostrar_el_error(): void
    {
        $this->sembrarOrigen();
        $activo = false;
        // Solo la verificación cuenta las filas de «users».
        $this->fallarEn(function (string $sql) use (&$activo) {
            return $activo && str_contains($sql, 'count(*)') && str_contains($sql, 'users');
        });

        $activo = true;
        $salida = $this->salida(['origen' => 'copia']);
        $this->assertStringContainsString('con los datos copiados, pero SIN verificar', $salida);
        $this->assertStringNotContainsString('persona@ejemplo.test', $salida);
        $this->assertSame(1, DB::table('dependencias')->count());

        $salida = $this->salida(['origen' => 'copia', '--solo-verificar' => true]);
        $this->assertStringContainsString('No se modificó ninguna de las dos bases', $salida);
        $this->assertStringNotContainsString('persona@ejemplo.test', $salida);
        $activo = false;
    }

    public function test_ca39_si_el_ajuste_de_secuencias_falla_dice_como_quedo_el_destino(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Solo PostgreSQL ajusta secuencias.');
        }

        $this->sembrarOrigen();
        $this->fallarEn(fn (string $sql) => str_contains($sql, 'setval('));

        $salida = $this->salida(['origen' => 'copia']);
        $this->assertStringContainsString('falló el ajuste de sus secuencias', $salida);
        $this->assertStringNotContainsString('persona@ejemplo.test', $salida);
        $this->assertSame(1, DB::table('dependencias')->count());
    }

    public function test_ca38_en_un_texto_los_ceros_del_final_si_cuentan(): void
    {
        $this->sembrarOrigen();
        DB::connection('copia')->table('carpetas')->where('id', $this->carpetaB)->update(['nombre' => '1.50']);
        // Las marcaciones llevan coordenadas decimales: cada motor las escribe distinto y deben dar igual.
        $this->artisan('datos:copiar', ['origen' => 'copia'])->assertExitCode(0)->run();

        DB::table('carpetas')->where('id', $this->carpetaB)->update(['nombre' => '1.5']);

        $this->artisan('datos:copiar', ['origen' => 'copia', '--solo-verificar' => true])
            ->expectsOutputToContain('DIFIERE')
            ->assertExitCode(1)
            ->run();
    }
}
