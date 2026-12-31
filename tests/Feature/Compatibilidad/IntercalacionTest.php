<?php

namespace Tests\Feature\Compatibilidad;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Enums\TipoMarcacion;
use App\Livewire\IngresosEgresos\Estadias;
use App\Livewire\SeguridadCctv\Casos;
use App\Livewire\Turnos\Componentes;
use App\Livewire\Turnos\EnTurno;
use App\Livewire\Turnos\PuntosCriticos;
use App\Livewire\Turnos\TiposTurno;
use App\Livewire\Usuarios;
use App\Livewire\UsuariosHc\Listado;
use App\Models\Auditoria;
use App\Models\Carpeta;
use App\Models\CasoCctv;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Derivacion;
use App\Models\Documento;
use App\Models\Estadia;
use App\Models\GrupoCustodia;
use App\Models\Marcacion;
use App\Models\Nodo;
use App\Models\PuntoCritico;
use App\Models\Sede;
use App\Models\Supervision;
use App\Models\TipoDocumento;
use App\Models\TipoTurno;
use App\Models\User;
use App\Models\UsuarioHc;
use App\Services\ContextoDependencia;
use App\Services\SedesIngresos;
use App\Support\IntercalacionPostgres;
use Closure;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * DOC-39 (PA-04, PA-05, PA-06): buscar, repetir y ordenar ignoran mayúsculas, tildes y «ñ», como
 * con `utf8mb4_unicode_ci` de MariaDB. En PostgreSQL, repetir y ordenar lo dan la intercalación
 * `documenta_ci_ai`, y buscar, las macros `whereTexto` / `orWhereTexto` con `unaccent`.
 */
class IntercalacionTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    private Componente $calle;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dependencia = Dependencia::factory()->create();
        $this->calle = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle']);
    }

    private function sinTildesEnSqlite(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            $this->markTestSkipped('SQLite no ignora las tildes; se prueba en MariaDB y PostgreSQL.');
        }
    }

    /** Una cuenta con un nombre fijo, para que ningún nombre al azar coincida con lo buscado. */
    private function cuenta(RolDependencia $rol, string $nombre = 'Quien Consulta', string $correo = 'consulta@correo.test'): User
    {
        $usuario = $this->usuarioCon($rol, $this->dependencia, $this->calle);
        $usuario->update(['name' => $nombre, 'email' => $correo]);

        return $usuario;
    }

    private function como(User $usuario): void
    {
        $this->actingAs($usuario);
        app(ContextoDependencia::class)->establecer($this->dependencia);
        app(ContextoDependencia::class)->establecerComponente($this->calle);
    }

    /** Lo guardado, como se escribe y en mayúsculas con tilde y ñ. */
    public static function textosGuardados(): array
    {
        return ['como se escribe' => ['José Peña'], 'en mayúsculas' => ['JOSÉ PEÑA']];
    }

    #[DataProvider('textosGuardados')]
    public function test_ca01_los_buscadores_ignoran_mayusculas_y_tildes(string $guardado): void
    {
        $this->sinTildesEnSqlite();

        [$nombreDePila, $apellido] = explode(' ', $guardado);
        $coordinacion = $this->cuenta(RolDependencia::Coordinacion);
        $this->como($coordinacion);
        $d = $this->dependencia->id;
        $nodo = Nodo::factory()->create(['componente_id' => $this->calle->id]);

        $documento = Documento::factory()->create(['dependencia_id' => $d, 'nombre' => "Informe de {$guardado}", 'descripcion' => null]);
        Documento::factory()->create(['dependencia_id' => $d, 'nombre' => 'Otro informe', 'descripcion' => null]);
        $carpeta = Carpeta::factory()->create(['dependencia_id' => $d, 'nombre' => "Carpeta de {$guardado}"]);
        Carpeta::factory()->create(['dependencia_id' => $d, 'nombre' => 'Otra carpeta']);

        $persona = Colaborador::factory()->en($this->calle)->create(['nombre' => $guardado, 'documento' => '1017000111']);
        $otra = Colaborador::factory()->en($this->calle)->create(['nombre' => 'Carlos Gómez', 'documento' => '2028000222']);
        $entrada = Marcacion::factory()->de($persona)->create(['tipo' => TipoMarcacion::Entrada]);
        $otraEntrada = Marcacion::factory()->de($otra)->create(['tipo' => TipoMarcacion::Entrada]);

        $derivacion = fn (string $nombre) => Derivacion::create([
            'dependencia_id' => $d, 'componente_id' => $this->calle->id, 'cedula' => '1017000111', 'nombre' => $nombre,
            'cargo' => 'Monitor', 'nodo_id' => $nodo->id, 'fecha_requerimiento' => now()->toDateString(),
            'hora_requerimiento' => '10:00', 'entidad' => 'Policía', 'descripcion' => 'Traslado.',
            'ubicacion' => 'Castilla', 'estado' => Derivacion::PENDIENTE,
        ]);
        $derivada = $derivacion($guardado);
        $derivacion('Carlos Gómez');

        $visita = fn (string $nombre) => Supervision::create([
            'dependencia_id' => $d, 'componente_id' => $this->calle->id,
            'supervisor_id' => $persona->id, 'supervisor_nombre' => $nombre, 'supervisor_cedula' => $persona->documento,
            'dinamizador1_id' => $persona->id, 'visita_at' => now()->subHour(), 'descripcion_punto' => 'Visita',
            ...array_fill_keys(array_keys(Supervision::CRITERIOS), 4),
            'calificacion_global' => 4, 'incidencia' => 'leve', 'casos_escalados' => false, 'recomendaciones' => 'Ninguna',
        ]);
        $supervision = $visita($guardado);
        $visita('Carlos Gómez');

        $registro = fn (string $texto) => Auditoria::create([
            'dependencia_id' => $d, 'componente_id' => $this->calle->id, 'accion' => 'documento.creado', 'descripcion' => $texto,
        ]);
        $auditada = $registro("Subió el acta de {$guardado}");
        $registro('Subió otra acta');

        foreach ([$guardado, 'Carlos Gómez'] as $nombre) {
            CasoCctv::factory()->de($this->calle)->create(['nombre' => $nombre, 'descripcion' => 'Traslado', 'ubicacion' => 'Castilla']);
        }

        $cuentaBuscada = $this->cuenta(RolDependencia::Edicion, $guardado, 'buscada@correo.test');
        $otraCuenta = $this->cuenta(RolDependencia::Edicion, 'Carlos Gómez', 'otra@correo.test');

        $ficha = UsuarioHc::factory()->en($this->calle)->create(['primer_nombre' => $nombreDePila, 'primer_apellido' => $apellido]);
        $otraFicha = UsuarioHc::factory()->en($this->calle)->create(['primer_nombre' => 'Carlos', 'primer_apellido' => 'Gómez']);
        $estadia = Estadia::factory()->en($this->calle)->create(['usuario_hc_id' => $ficha->id]);
        $otraEstadia = Estadia::factory()->en($this->calle)->create(['usuario_hc_id' => $otraFicha->id]);

        $punto = PuntoCritico::create(['componente_id' => $this->calle->id, 'nombre' => 'Parque Peña de José']);
        $otroPunto = PuntoCritico::create(['componente_id' => $this->calle->id, 'nombre' => 'Parque Central']);
        $turno = fn (string $codigo, string $nombre) => TipoTurno::create(['componente_id' => $this->calle->id, 'codigo' => $codigo, 'nombre' => $nombre]);
        $turnoBuscado = $turno('A1', "Turno {$guardado}");
        $otroTurno = $turno('B2', 'Turno de noche');
        $componenteBuscado = Componente::factory()->create(['dependencia_id' => $d, 'nombre' => "Equipo {$guardado}"]);
        $superadministrador = User::factory()->superadmin()->create(['name' => 'Plataforma', 'email' => 'plataforma@correo.test']);

        // iterator_to_array: unas son páginas y otras colecciones.
        $ids = fn (iterable $filas) => collect(iterator_to_array($filas))->pluck('id')->all();
        $pagina = fn (string $ruta, array $consulta, string $dato) => $this->get(route($ruta, $consulta))->assertOk()->viewData($dato);

        foreach (['jose', 'JOSE', 'josé', 'pena', 'PEÑA'] as $q) {
            $this->como($coordinacion);

            $this->assertSame([$documento->id], $ids($pagina('documentos.index', ['q' => $q], 'documentos')), "documentos: {$q}");
            $this->assertSame([$carpeta->id], $ids($pagina('documentos.index', ['q' => $q], 'carpetas')), "carpetas: {$q}");
            $this->assertSame([$persona->id], $ids($pagina('admin.turnos.colaboradores.index', ['q' => $q], 'colaboradores')), "personas de campo: {$q}");
            $this->assertSame([$derivada->id], $ids($pagina('admin.turnos.derivaciones.index', ['q' => $q], 'derivaciones')), "derivaciones: {$q}");
            $this->assertSame([$supervision->id], $ids($pagina('admin.turnos.supervisiones.index', ['supervisor' => $q], 'supervisiones')), "supervisión: {$q}");
            $this->assertSame([$auditada->id], $ids($pagina('auditoria.index', ['q' => $q], 'registros')), "auditoría: {$q}");
            $this->assertSame(1, $pagina('admin.turnos.cctv.reporte', ['q' => $q], 'resumen')['total'], "Seguridad CCTV: {$q}");

            $this->como($coordinacion);
            foreach ([
                'usuarios' => [Usuarios::class, $cuentaBuscada, $otraCuenta],
                'En turno' => [EnTurno::class, $entrada, $otraEntrada],
                'Usuarios HC' => [Listado::class, $ficha, $otraFicha],
                'ingresos y egresos' => [Estadias::class, $estadia, $otraEstadia],
                'puntos críticos' => [PuntosCriticos::class, $punto, $otroPunto],
                'tipos de turno' => [TiposTurno::class, $turnoBuscado, $otroTurno],
                'componentes' => [Componentes::class, $componenteBuscado, $this->calle],
            ] as $tabla => [$clase, $buscado, $ajeno]) {
                if ($clase === Componentes::class) {
                    $this->como($superadministrador); // coordinación solo ve el suyo
                }
                Livewire::test($clase)->searchTable($q)
                    ->assertCanSeeTableRecords([$buscado])
                    ->assertCanNotSeeTableRecords([$ajeno]);
            }
        }

        // Las marcaciones se buscan por cédula, que se guarda y se compara normalizada.
        $this->assertSame([$entrada->id], $ids($pagina('admin.turnos.marcaciones.index', ['cedula' => '1.017'], 'marcaciones')));
    }

    public function test_ca02_los_signos_se_buscan_como_texto(): void
    {
        $nombres = ['Ejecución 50% del plan', 'Ejecución 500 del plan', 'Archivo a_b', 'Archivo axb', 'Ruta c\\d', 'Ruta cd'];
        foreach ($nombres as $nombre) {
            Documento::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => $nombre, 'descripcion' => null]);
        }
        $this->actingAs($this->cuenta(RolDependencia::Lectura));

        $encuentra = fn (string $q) => $this->get(route('documentos.index', ['q' => $q]))->assertOk()
            ->viewData('documentos')->pluck('nombre')->all();

        $this->assertSame(['Ejecución 50% del plan'], $encuentra('50%'));
        $this->assertSame(['Ejecución 50% del plan'], $encuentra('%'));
        $this->assertSame(['Archivo a_b'], $encuentra('a_b'));
        $this->assertSame(['Archivo a_b'], $encuentra('_'));
        $this->assertSame(['Ruta c\\d'], $encuentra('c\\d'));
        $this->assertSame(['Ruta c\\d'], $encuentra('\\'));

        // Y con los signos dentro, sigue sin distinguir mayúsculas ni tildes.
        if (DB::getDriverName() !== 'sqlite') {
            $this->assertSame(['Ejecución 50% del plan'], $encuentra('EJECUCION 50%'));
            $this->assertSame(['Archivo a_b'], $encuentra('Á_B'));
            $this->assertSame(['Ruta c\\d'], $encuentra('RUTA C\\D'));
        }

        // Lo mismo en una columna de Filament, que antes escapaba Filament y ahora la macro.
        $this->como($this->cuenta(RolDependencia::Coordinacion, 'Quien Coordina', 'coordina@correo.test'));
        $puntos = collect(['Zona 50% norte', 'Zona 500 norte', 'Punto a_b', 'Punto axb'])
            ->mapWithKeys(fn (string $n) => [$n => PuntoCritico::create(['componente_id' => $this->calle->id, 'nombre' => $n])]);

        foreach (['50%' => 'Zona 50% norte', '%' => 'Zona 50% norte', 'a_b' => 'Punto a_b', '_' => 'Punto a_b'] as $q => $unico) {
            Livewire::test(PuntosCriticos::class)->searchTable((string) $q)
                ->assertCanSeeTableRecords([$puntos[$unico]])
                ->assertCanNotSeeTableRecords($puntos->except($unico)->values());
        }
    }

    public function test_ca01_sin_permiso_para_crear_unaccent_la_migracion_falla_con_un_mensaje_claro(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('La extensión unaccent solo existe en PostgreSQL.');
        }
        if (! DB::scalar('select rolsuper or rolcreaterole from pg_roles where rolname = current_user')) {
            $this->markTestSkipped('La cuenta de la conexión no puede crear roles para probar la falta de permiso.');
        }

        $migracion = require database_path('migrations/2026_12_26_000002_pgsql_intercalacion_sin_mayusculas_ni_tildes.php');
        $rol = 'doc39_sin_permiso_'.getmypid();

        // Todo va en la transacción de la prueba, que se deshace: la extensión y el rol vuelven a como estaban.
        DB::statement('drop extension unaccent');
        DB::statement("create role {$rol}");
        DB::statement("grant {$rol} to current_user");
        DB::statement("set role {$rol}");

        try {
            DB::transaction(fn () => $migracion->up()); // punto de guardado: PostgreSQL aborta la transacción
            $this->fail('La migración no falló sin permiso para crear la extensión.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('No se pudo crear la extensión «unaccent» en la base «'.DB::getDatabaseName().'»', $e->getMessage());
            $this->assertStringContainsString('permiso CREATE', $e->getMessage());
            $this->assertStringContainsString('CREATE EXTENSION unaccent;', $e->getMessage());
            $this->assertSame('42501', $e->getPrevious()?->getCode());
        } finally {
            DB::statement('reset role');
            DB::statement("drop role {$rol}");
        }
    }

    public function test_ca03_lo_repetido_sin_mayusculas_ni_tildes_se_rechaza(): void
    {
        $this->sinTildesEnSqlite();

        $d = $this->dependencia->id;
        $administracion = $this->cuenta(RolDependencia::Administracion);
        $this->como($administracion);

        // El mensaje de la regla, por donde guarda la gente.
        Sede::factory()->en($this->calle)->create(['nombre' => 'Belén']);
        $this->como(User::factory()->superadmin()->create()); // las sedes, solo el superadministrador
        try {
            app(SedesIngresos::class)->crear(['nombre' => 'belen', 'capacidad' => 5, 'vigente_desde' => '2026-01-01']);
            $this->fail('La sede repetida no se rechazó.');
        } catch (ValidationException $e) {
            $this->assertSame(['Ya hay una sede con ese nombre en el componente'], $e->errors()['nombre']);
        }

        $this->como($administracion);
        GrupoCustodia::create(['dependencia_id' => $d, 'nombre' => 'Jurídica']);
        $this->post(route('admin.custodia.store'), ['nombre' => 'JURIDICA'])
            ->assertSessionHasErrors(['nombre' => 'Ya hay un grupo con ese nombre.']);

        TipoDocumento::factory()->create(['dependencia_id' => $d, 'nombre' => 'Resolución', 'slug' => 'resolucion']);
        $this->post(route('admin.tipos.store'), ['nombre' => 'RESOLUCION'])->assertSessionHasErrors('nombre');

        $ficha = $this->cuenta(RolDependencia::Edicion, 'Ana Peña', 'ana.pena@correo.test');
        $otra = $this->cuenta(RolDependencia::Edicion, 'Otra Persona', 'otra@correo.test');
        $this->put(route('admin.usuarios.update', $otra), [
            'name' => 'Otra Persona', 'documento' => $otra->documento, 'email' => 'ANA.PENA@correo.test',
            'rol' => RolDependencia::Edicion->value, 'componente_id' => $this->calle->id, 'activo' => 1,
        ])->assertSessionHasErrors('email');
        $this->assertSame('ana.pena@correo.test', $ficha->fresh()->email);

        $this->como($administracion);
        PuntoCritico::create(['componente_id' => $this->calle->id, 'nombre' => 'Parque Belén']);
        TipoTurno::create(['componente_id' => $this->calle->id, 'codigo' => 'Ñ1', 'nombre' => 'Mañana']);
        foreach ([
            [PuntosCriticos::class, ['componente_id' => $this->calle->id, 'nombre' => 'parque belen'], 'nombre'],
            [TiposTurno::class, ['componente_id' => $this->calle->id, 'codigo' => 'n1', 'nombre' => 'Otro'], 'codigo'],
        ] as [$clase, $datos, $campo]) {
            Livewire::test($clase)
                ->callAction(TestAction::make(CreateAction::class)->table(), $datos)
                ->assertHasFormErrors([$campo => 'unique']);
        }

        // Y el índice único de la base compara igual, que es lo que frena dos guardados a la vez.
        $repetidos = [
            'sedes' => fn (string $n) => Sede::factory()->en($this->calle)->create(['nombre' => $n]),
            'grupos de custodia' => fn (string $n) => GrupoCustodia::create(['dependencia_id' => $d, 'nombre' => $n]),
            'puntos críticos' => fn (string $n) => PuntoCritico::create(['componente_id' => $this->calle->id, 'nombre' => $n]),
            'tipos de turno' => fn (string $n) => TipoTurno::create(['componente_id' => $this->calle->id, 'codigo' => $n, 'nombre' => 'T']),
            'tipos de documento' => fn (string $n) => TipoDocumento::factory()->create(['dependencia_id' => $d, 'nombre' => 'Tipo '.uniqid(), 'slug' => $n]),
            'correo' => fn (string $n) => User::factory()->create(['email' => $n.'@correo.test']),
            'documento de la cuenta' => fn (string $n) => User::factory()->create(['documento' => $n]),
            'alias' => fn (string $n) => User::factory()->create(['usuario' => $n]),
        ];

        foreach ($repetidos as $que => $crear) {
            $crear('Simón');
            try {
                DB::transaction(fn () => $crear('SIMON')); // punto de guardado: PostgreSQL aborta la transacción
                $this->fail("El repetido de {$que} no se rechazó.");
            } catch (UniqueConstraintViolationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_ca03_dos_guardados_a_la_vez_dejan_uno_y_el_otro_recibe_el_mensaje(): void
    {
        // SQLite no ignora las tildes: allí los dos guardan exactamente lo mismo.
        $otro = fn (string $conTildes, string $sin) => DB::getDriverName() === 'sqlite' ? $conTildes : $sin;
        $d = $this->dependencia->id;
        $administracion = $this->cuenta(RolDependencia::Administracion);
        $this->como($administracion);

        // Grupos de custodia, al crear y al cambiar el nombre.
        $mensaje = ['nombre' => 'Ya hay un grupo con ese nombre.'];
        $this->seAdelanta(fn () => GrupoCustodia::create(['dependencia_id' => $d, 'nombre' => 'Jurídica']));
        $this->post(route('admin.custodia.store'), ['nombre' => $otro('Jurídica', 'JURIDICA')])->assertSessionHasErrors($mensaje);
        $this->assertSame(['Jurídica'], GrupoCustodia::pluck('nombre')->all());
        $this->assertSame(0, Auditoria::where('accion', AccionAuditoria::GrupoCustodiaGuardado)->count());

        $grupo = GrupoCustodia::create(['dependencia_id' => $d, 'nombre' => 'Archivo']);
        $this->seAdelanta(fn () => GrupoCustodia::create(['dependencia_id' => $d, 'nombre' => 'Nómina']));
        $this->put(route('admin.custodia.update', $grupo), ['nombre' => $otro('Nómina', 'nomina')])->assertSessionHasErrors($mensaje);
        $this->assertSame('Archivo', $grupo->fresh()->nombre);

        // Tipos de documento.
        $this->seAdelanta(fn () => TipoDocumento::factory()->create(['dependencia_id' => $d, 'nombre' => 'Resolución', 'slug' => 'resolucion']));
        $this->post(route('admin.tipos.store'), ['nombre' => $otro('Resolución', 'RESOLUCION')])
            ->assertSessionHasErrors(['nombre' => 'El valor de nombre ya está registrado.']);
        $this->assertSame(1, TipoDocumento::where('slug', 'resolucion')->count());

        // Puntos críticos y códigos de tipo de turno, al crear y al editar.
        foreach ([
            [PuntosCriticos::class, PuntoCritico::class, 'nombre', ['Parque Belén', 'parque belen'], ['Plaza Botero', 'plaza botero'], []],
            [TiposTurno::class, TipoTurno::class, 'codigo', ['Ñ1', 'n1'], ['Ú2', 'u2'], ['nombre' => 'Mañana']],
        ] as [$pantalla, $modelo, $campo, $alCrear, $alEditar, $resto]) {
            $crear = fn (string $valor) => $modelo::create([$campo => $valor, 'componente_id' => $this->calle->id] + $resto);
            $datos = fn (string $valor) => [$campo => $valor, 'componente_id' => $this->calle->id] + $resto;

            $this->como($administracion);
            $this->seAdelanta(fn () => $crear($alCrear[0]));
            Livewire::test($pantalla)
                ->callAction(TestAction::make(CreateAction::class)->table(), $datos($otro(...$alCrear)))
                ->assertHasFormErrors([$campo => 'unique']);
            $this->assertSame([$alCrear[0]], $modelo::pluck($campo)->all());

            $editado = $crear('Z9');
            $this->seAdelanta(fn () => $crear($alEditar[0]));
            Livewire::test($pantalla)
                ->callAction(TestAction::make(EditAction::class)->table($editado), $datos($otro(...$alEditar)))
                ->assertHasFormErrors([$campo => 'unique']);
            $this->assertSame('Z9', $editado->fresh()->{$campo});
        }

        // Cuentas: correo, documento y alias.
        $this->como($administracion);
        $alta = fn (string $documento, string $correo) => [
            'name' => 'Ana Peña', 'documento' => $documento, 'email' => $correo,
            'rol' => RolDependencia::Edicion->value, 'componente_id' => $this->calle->id, 'activo' => 1,
        ];

        $this->seAdelanta(fn () => User::factory()->create(['email' => 'ana.peña@correo.test']));
        $this->post(route('admin.usuarios.store'), $alta('1017000111', $otro('ana.peña@correo.test', 'ANA.PENA@correo.test')))
            ->assertSessionHasErrors(['email' => 'El valor de correo ya está registrado.']);
        $this->assertFalse(User::where('documento', '1017000111')->exists());

        // La otra persona crea la cuenta y le da acceso aquí: no se le pisa el rol.
        $this->seAdelanta(fn () => User::factory()->create(['documento' => '1017000222', 'email' => null])
            ->dependencias()->attach($d, ['rol' => RolDependencia::Lectura->value, 'componente_id' => $this->calle->id]));
        $this->post(route('admin.usuarios.store'), $alta('1017000222', ''))
            ->assertSessionHasErrors(['documento' => 'Esa persona ya tiene acceso aquí; edítala desde la lista.']);
        $this->assertSame(RolDependencia::Lectura, User::where('documento', '1017000222')->sole()->rolEn($d));
        $this->assertSame(0, Auditoria::where('accion', AccionAuditoria::UsuarioCreado)->count());

        $ficha = $this->cuenta(RolDependencia::Edicion, 'Beto', 'beto@correo.test');
        $antes = $ficha->documento;
        $cambio = fn (string $documento, string $correo) => $this->put(route('admin.usuarios.update', $ficha), $alta($documento, $correo));

        $this->seAdelanta(fn () => User::factory()->create(['email' => 'josé@correo.test']));
        $cambio($antes, $otro('josé@correo.test', 'JOSE@correo.test'))
            ->assertSessionHasErrors(['email' => 'El valor de correo ya está registrado.']);
        $this->seAdelanta(fn () => User::factory()->create(['documento' => '1017000333']));
        $cambio('1017000333', 'beto@correo.test')
            ->assertSessionHasErrors(['documento' => 'Ese usuario ya lo tiene otra persona con acceso web.']);
        $this->assertSame([$antes, 'beto@correo.test'], [$ficha->fresh()->documento, $ficha->fresh()->email]);

        // El alias solo lo tiene el superadministrador.
        $jefe = User::factory()->superadmin()->create(['documento' => 'adminDocumenta', 'email' => null]);
        $jefe->dependencias()->attach($d, ['rol' => RolDependencia::Administracion->value]);
        $this->como($jefe);
        $this->seAdelanta(fn () => User::factory()->create(['usuario' => 'simon']));
        $this->put(route('admin.usuarios.update', $jefe), [
            'name' => 'Jefe', 'documento' => 'adminDocumenta', 'usuario' => 'simon',
            'rol' => RolDependencia::Administracion->value, 'activo' => 1,
        ])->assertSessionHasErrors(['usuario' => 'El valor de alias de emergencia ya está registrado.']);
        $this->assertNull($jefe->fresh()->usuario);
    }

    /**
     * La carrera: otra persona guarda entre la validación y el guardado, que es
     * donde empieza la transacción.
     */
    private function seAdelanta(Closure $guarda): void
    {
        DB::beforeStartingTransaction(function () use (&$guarda) {
            if ($guarda) {
                [$ahora, $guarda] = [$guarda, null];
                $ahora();
            }
        });
    }

    public function test_ca04_el_orden_de_las_listas_no_cambia(): void
    {
        $this->sinTildesEnSqlite();

        $coordinacion = $this->cuenta(RolDependencia::Coordinacion);
        $this->como($coordinacion);
        $nodo = Nodo::factory()->create(['componente_id' => $this->calle->id]);

        foreach (['Beatriz', 'nora', 'Ángela', 'Ñandú', 'andrés'] as $nombre) {
            Colaborador::factory()->en($this->calle)->create(['nombre' => $nombre]);
            PuntoCritico::create(['componente_id' => $this->calle->id, 'nombre' => $nombre]);
        }

        $personas = $this->get(route('admin.turnos.colaboradores.index'))->assertOk()->viewData('colaboradores')->pluck('nombre')->all();
        $this->assertSame(['andrés', 'Ángela', 'Beatriz'], array_slice($personas, 0, 3));
        // La «ñ» queda junto a la «n».
        $this->assertContains(array_slice($personas, 3), [['Ñandú', 'nora'], ['nora', 'Ñandú']]);

        $this->como($coordinacion);
        $puntos = PuntoCritico::get()->keyBy('nombre');
        Livewire::test(PuntosCriticos::class)->sortTable('nombre')
            ->assertCanSeeTableRecords([$puntos['andrés'], $puntos['Ángela'], $puntos['Beatriz']], inOrder: true);

        // El espacio cuenta, como en MariaDB: «Ana Zapata» va antes que «Anabel». La intercalación de
        // partida de PostgreSQL lo pasa por alto, así que sin la regla este orden cambiaría.
        foreach (['Anabel', 'Ana Zapata'] as $nombre) {
            Colaborador::factory()->en($this->calle)->create(['nombre' => $nombre]);
        }
        $this->assertSame(['Ana Zapata', 'Anabel', 'andrés'], array_slice($this->get(route('admin.turnos.colaboradores.index'))
            ->viewData('colaboradores')->pluck('nombre')->all(), 0, 3));

        // La cédula exacta sale primero.
        Colaborador::factory()->en($this->calle)->create(['nombre' => 'Aaron', 'documento' => '10170001110']);
        Colaborador::factory()->en($this->calle)->create(['nombre' => 'Zoe', 'documento' => '1017000111']);
        $this->assertSame(['Zoe', 'Aaron'], $this->get(route('admin.turnos.colaboradores.index', ['q' => '1017000111']))
            ->viewData('colaboradores')->pluck('nombre')->all());

        // Las derivaciones pendientes salen primero, aunque sean más viejas.
        foreach ([[Derivacion::PENDIENTE, 5], [Derivacion::SOLUCIONADA, 0]] as [$estado, $dias]) {
            Derivacion::create([
                'dependencia_id' => $this->dependencia->id, 'componente_id' => $this->calle->id, 'cedula' => '1017000111',
                'nombre' => $estado, 'cargo' => 'Monitor', 'nodo_id' => $nodo->id,
                'fecha_requerimiento' => now()->subDays($dias)->toDateString(), 'hora_requerimiento' => '10:00',
                'entidad' => 'Policía', 'descripcion' => 'Traslado.', 'ubicacion' => 'Castilla', 'estado' => $estado,
            ]);
        }
        $this->assertSame([Derivacion::PENDIENTE, Derivacion::SOLUCIONADA],
            $this->get(route('admin.turnos.derivaciones.index'))->viewData('derivaciones')->pluck('estado')->all());

        // Los vacíos, como en MariaDB: primero al subir y últimos al bajar.
        $this->como($coordinacion);
        $vacioPrimero = function (string $tabla, string $columna, array $filas): void {
            Livewire::test($tabla)->sortTable($columna, 'asc')->assertCanSeeTableRecords($filas, inOrder: true)
                ->sortTable($columna, 'desc')->assertCanSeeTableRecords(array_reverse($filas), inOrder: true);
        };

        $acceso = function (User $usuario, ?int $dias): User {
            $usuario->forceFill(['ultimo_acceso_at' => $dias === null ? null : now()->subDays($dias)])->save();

            return $usuario;
        };
        // Los nombres van al revés que las fechas, para que no acierte el orden por nombre.
        $vacioPrimero(Usuarios::class, 'ultimo_acceso_at', [
            $acceso($this->cuenta(RolDependencia::Edicion, 'Marta', 'nunca@correo.test'), null),
            $acceso($this->cuenta(RolDependencia::Edicion, 'Zulma', 'antes@correo.test'), 5),
            $acceso($coordinacion, 1),
        ]);

        $caso = fn (?int $comuna) => CasoCctv::factory()->de($this->calle)->create(['comuna' => $comuna]);
        $vacioPrimero(Casos::class, 'comuna', [$caso(null), $caso(2), $caso(10)]);

        $enNodo = fn (string $punto, string $nombre) => PuntoCritico::create([
            'componente_id' => $this->calle->id, 'nombre' => $punto,
            'nodo_id' => Nodo::factory()->create(['componente_id' => $this->calle->id, 'nombre' => $nombre])->id,
        ]);
        $vacioPrimero(PuntosCriticos::class, 'nodo.nombre', [$puntos['Beatriz'], $enNodo('Zona norte', 'Alfa'), $enNodo('Bodega', 'Beta')]);
    }

    public function test_ca11_el_ingreso_compara_como_hoy(): void
    {
        $this->sinTildesEnSqlite();

        $ana = User::factory()->create(['email' => 'Ana.Peña@Correo.test', 'documento' => '1017000111']);
        $jefe = User::factory()->superadmin()->create(['documento' => 'adminDocumenta', 'usuario' => 'jefe']);

        // El ingreso de emergencia: por correo, documento (con puntos) o alias.
        $this->assertTrue($ana->is(User::porIdentificador('ana.pena@correo.test')));
        $this->assertTrue($ana->is(User::porIdentificador('1.017.000.111')));
        $this->assertTrue($jefe->is(User::porIdentificador('JEFE')));
        $this->assertTrue($jefe->is(User::porIdentificador('ADMINDOCUMENTA')));
        $this->assertNull(User::porIdentificador('ana@correo.test'));
        // Que Authentik ligue el usuario tal cual (DOC-22) ya lo cubre
        // IngresoAuthentikTest::test_doc22_el_usuario_se_compara_tal_cual, en los tres motores.
    }

    public function test_ca36_ninguna_columna_de_texto_queda_sin_la_regla(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('La intercalación documenta_ci_ai solo existe en PostgreSQL.');
        }

        $this->assertSame([], IntercalacionPostgres::columnasSinRegla(),
            'Hay columnas de texto sin la regla: su migración debe terminar con IntercalacionPostgres::aplicar().');

        // Las que se comparan exactas no la llevan.
        $conRegla = collect(DB::select(
            "select c.relname || '.' || a.attname as columna from pg_attribute a
               join pg_class c on c.oid = a.attrelid and c.relkind = 'r'
               join pg_collation o on o.oid = a.attcollation
              where o.collname = 'documenta_ci_ai'"
        ))->pluck('columna');
        $this->assertContains('users.email', $conRegla);
        $this->assertContains('cierres.periodo', $conRegla); // también las `char`
        $exactas = ['users.password', 'users.remember_token', 'users.authentik_id', 'users.authentik_sub',
            'documento_versiones.hash', 'documento_versiones.ruta', 'enlaces_carga.token_hash', 'enlaces_carga.token_cifrado',
            'enlaces_turno.token_hash', 'enlaces_turno.token_cifrado', 'recepciones.hash', 'recepciones.ruta',
            'cierres.ruta', 'usuario_hc_fotos.ruta', 'password_reset_tokens.token', 'sessions.id'];
        $this->assertSame([], $conRegla->intersect($exactas)->values()->all());

        User::factory()->create(['authentik_sub' => 'AbC']);
        $this->assertFalse(User::where('authentik_sub', 'abc')->exists());

        // Y detecta la que falte: una columna nueva, o una a la que un ->change() se la quitó.
        Schema::create('prueba_sin_regla', function (Blueprint $tabla) {
            $tabla->string('nombre')->unique();
            $tabla->char('letra', 1);
            $tabla->text('ruta');
        });
        Schema::table('sedes', fn (Blueprint $tabla) => $tabla->string('nombre', 130)->change());

        $this->assertEqualsCanonicalizing(['prueba_sin_regla.nombre', 'prueba_sin_regla.letra', 'sedes.nombre'],
            IntercalacionPostgres::columnasSinRegla());

        IntercalacionPostgres::aplicar();
        $this->assertSame([], IntercalacionPostgres::columnasSinRegla());

        // Con la regla puesta, aplicar otra vez no reescribe ninguna tabla.
        DB::enableQueryLog();
        IntercalacionPostgres::aplicar();
        $this->assertSame([], array_values(array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $q) => str_starts_with($q, 'alter'))));
        DB::disableQueryLog();
    }
}
