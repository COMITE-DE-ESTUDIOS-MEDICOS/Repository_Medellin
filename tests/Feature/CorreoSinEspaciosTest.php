<?php

namespace Tests\Feature;

use App\Enums\RolDependencia;
use App\Http\Controllers\Admin\Turnos\CargaMasivaColaboradoresController as Carga;
use App\Models\Carpeta;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\EnlaceCarga;
use App\Models\EnlaceTurno;
use App\Models\Nodo;
use App\Models\Recepcion;
use App\Models\User;
use App\Support\Xlsx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * email-validator 4.0.7 acepta un espacio después de un punto («ana. perez@x.co»).
 * Documenta rechaza cualquier espacio en blanco dentro del correo, en sus cuatro validaciones.
 */
class CorreoSinEspaciosTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    private Componente $calle;

    private Nodo $nodo;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('repositorio.disco'));
        Storage::fake('public');

        $this->dependencia = Dependencia::factory()->create();
        $this->calle = Componente::factory()->create([
            'dependencia_id' => $this->dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle',
            'config' => ['cargos' => ['Monitor de ruta'], 'foto_obligatoria' => false],
        ]);
        $this->nodo = Nodo::factory()->conZona()->create(['componente_id' => $this->calle->id, 'nombre' => 'Nodo 1']);
        $this->admin = $this->usuarioCon(RolDependencia::Administracion, $this->dependencia);
    }

    public static function conEspacio(): array
    {
        return [
            'espacio tras un punto' => ['ana. perez@example.co'],
            'espacio antes de la arroba' => ['ana @example.co'],
            'espacio antes de un punto' => ['ana .perez@example.co'],
            'tabulador' => ["ana.\tperez@example.co"],
            'salto de línea' => ["ana.\r\n perez@example.co"],
            'espacio duro' => ["ana.\u{00A0}perez@example.co"],
            'espacio ideográfico' => ["ana.\u{3000}perez@example.co"],
            // Este lo rechaza también «email»: el mensaje sale una sola vez.
            'espacio entre dos palabras' => ['ana perez@example.co'],
        ];
    }

    public static function normales(): array
    {
        return [
            'con más' => ['ana.perez+turnos@example.co'],
            'con tildes y eñe' => ['josé.peña@peña.com.co'],
            'con espacios a los lados' => ['  ana@example.co  '],
        ];
    }

    private function mensaje(string $atributo): string
    {
        return trans('validation.email', ['attribute' => $atributo]);
    }

    private function persona(string $correo): array
    {
        return [
            'documento' => '1017000111', 'nombre' => 'Ana Pérez', 'correo' => $correo,
            'cargo' => 'Monitor de ruta', 'componente_id' => $this->calle->id, 'nodo_id' => $this->nodo->id,
        ];
    }

    private function cuenta(string $correo): array
    {
        return [
            'name' => 'Ana Pérez', 'documento' => '1122334455', 'email' => $correo,
            'rol' => 'edicion', 'componente_id' => $this->calle->id, 'activo' => 0,
        ];
    }

    private function excel(string $correo): UploadedFile
    {
        $ruta = Xlsx::guardar(tempnam(sys_get_temp_dir(), 'carga'), 'Personas', Carga::ENCABEZADOS, [
            [1017000111, 'Ana Pérez', 'Calle', 'Nodo 1', 'Monitor de ruta', null, null, null, $correo, null],
        ]);

        return new UploadedFile($ruta, 'carga.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function enviarEvidencia(string $correo)
    {
        $token = EnlaceCarga::generarToken();
        EnlaceCarga::factory()->conToken($token)
            ->hacia(Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id]))->create();

        return $this->post(route('envio.recibir', ['token' => $token]), [
            'remitente_nombre' => 'Ana Ramírez', 'remitente_email' => $correo,
            'remitente_entidad' => 'Contratista Uno', 'nodo' => 3,
            'archivo' => [$this->archivoPdf()],
        ]);
    }

    private function registrarseAlMarcar(string $correo)
    {
        $token = EnlaceTurno::generarToken();
        EnlaceTurno::factory()->de($this->calle)->conToken($token)->create();

        return $this->post(route('turno.marcar', ['token' => $token]), [
            'cedula' => '1017000111', 'lat' => 6.2476, 'lng' => -75.5658, 'precision_m' => 15,
            'municipio' => 'Medellín, Antioquia', 'epp' => 'si',
            'colaborador' => ['nombre' => 'Ana Pérez', 'correo' => $correo, 'nodo_id' => $this->nodo->id, 'cargo' => 'Monitor de ruta'],
        ]);
    }

    #[DataProvider('conEspacio')]
    public function test_correo_con_espacio_no_crea_la_persona(string $correo): void
    {
        $this->actingAs($this->admin)->post(route('admin.turnos.colaboradores.store'), $this->persona($correo))
            ->assertSessionHasErrors('correo');

        $this->assertSame([$this->mensaje('correo')], session('errors')->get('correo'));
        $this->assertSame(0, Colaborador::count());
    }

    #[DataProvider('conEspacio')]
    public function test_correo_con_espacio_no_crea_ni_edita_el_usuario(string $correo): void
    {
        $antes = User::count();

        $this->actingAs($this->admin)->post(route('admin.usuarios.store'), $this->cuenta($correo))
            ->assertSessionHasErrors('email');

        $this->assertSame([$this->mensaje('correo')], session('errors')->get('email'));
        $this->assertSame($antes, User::count());

        $usuario = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia);
        $original = $usuario->email;

        $this->actingAs($this->admin)
            ->put(route('admin.usuarios.update', $usuario), ['documento' => $usuario->documento] + $this->cuenta($correo))
            ->assertSessionHasErrors('email');

        $this->assertSame([$this->mensaje('correo')], session('errors')->get('email'));
        $this->assertSame($original, $usuario->fresh()->email);
    }

    #[DataProvider('conEspacio')]
    public function test_correo_con_espacio_detiene_la_carga_masiva_con_el_mensaje_de_la_fila(string $correo): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.turnos.colaboradores.carga.importar'), ['archivo' => $this->excel($correo)])
            ->assertSessionHas('carga_errores', ['Fila 2: '.$this->mensaje('correo')]);

        $this->assertSame(0, Colaborador::count());
    }

    #[DataProvider('conEspacio')]
    public function test_correo_con_espacio_no_entra_por_el_enlace_publico_de_evidencias(string $correo): void
    {
        $this->enviarEvidencia($correo)->assertSessionHasErrors('remitente_email');

        $this->assertSame([$this->mensaje('remitente email')], session('errors')->get('remitente_email'));
        $this->assertSame(0, Recepcion::count());
    }

    #[DataProvider('conEspacio')]
    public function test_correo_con_espacio_no_registra_a_quien_marca_por_el_enlace(string $correo): void
    {
        $this->registrarseAlMarcar($correo)->assertSessionHasErrors('colaborador.correo');

        $this->assertSame([$this->mensaje('colaborador.correo')], session('errors')->get('colaborador.correo'));
        $this->assertSame(0, Colaborador::count());
    }

    /** El recorte de la carga (trim) no quita el espacio duro y no se ve en la celda: esas filas entran como antes. */
    public function test_el_espacio_duro_en_los_extremos_de_una_celda_no_detiene_la_carga(): void
    {
        $correos = ['1017000111' => "ana@example.co\u{00A0}", '1017000222' => "\u{00A0}luis@example.co"];
        $filas = [];
        foreach ($correos as $documento => $correo) {
            $filas[] = [$documento, 'Persona', 'Calle', 'Nodo 1', 'Monitor de ruta', null, null, null, $correo, null];
        }
        $ruta = Xlsx::guardar(tempnam(sys_get_temp_dir(), 'carga'), 'Personas', Carga::ENCABEZADOS, $filas);

        $this->actingAs($this->admin)->post(route('admin.turnos.colaboradores.carga.importar'), [
            'archivo' => new UploadedFile($ruta, 'carga.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
        ])->assertSessionHasNoErrors()->assertSessionMissing('carga_errores');

        foreach ($correos as $documento => $correo) {
            $this->assertSame($correo, Colaborador::where('documento', $documento)->sole()->correo);
        }
    }

    /**
     * «bail»: si «email» ya rechazó el valor, la regla propia no se ejecuta. Sin él, una lista en
     * vez de texto llega a (string) y la petición termina en un error 500.
     */
    public function test_un_correo_que_no_es_texto_se_rechaza_sin_reventar_en_las_cuatro_validaciones(): void
    {
        $lista = ['ana@example.co'];
        $token = EnlaceCarga::generarToken();
        EnlaceCarga::factory()->conToken($token)
            ->hacia(Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id]))->create();

        $this->actingAs($this->admin)
            ->post(route('admin.turnos.colaboradores.store'), ['correo' => $lista] + $this->persona(''))
            ->assertRedirect()->assertSessionHasErrors('correo');
        $this->post(route('admin.usuarios.store'), ['email' => $lista] + $this->cuenta(''))
            ->assertRedirect()->assertSessionHasErrors('email');
        $this->post(route('envio.recibir', ['token' => $token]), [
            'remitente_nombre' => 'Ana', 'remitente_email' => $lista, 'remitente_entidad' => 'Uno',
            'nodo' => 3, 'archivo' => [$this->archivoPdf()],
        ])->assertRedirect()->assertSessionHasErrors('remitente_email');

        $turno = EnlaceTurno::generarToken();
        EnlaceTurno::factory()->de($this->calle)->conToken($turno)->create();
        $this->post(route('turno.marcar', ['token' => $turno]), [
            'cedula' => '1017000111', 'lat' => 6.2476, 'lng' => -75.5658, 'precision_m' => 15,
            'municipio' => 'Medellín, Antioquia', 'epp' => 'si',
            'colaborador' => ['nombre' => 'Ana', 'correo' => $lista, 'nodo_id' => $this->nodo->id, 'cargo' => 'Monitor de ruta'],
        ])->assertRedirect()->assertSessionHasErrors('colaborador.correo');

        $this->assertSame(0, Colaborador::count());
        $this->assertSame(0, Recepcion::count());
    }

    #[DataProvider('normales')]
    public function test_los_correos_normales_siguen_pasando(string $correo): void
    {
        $this->actingAs($this->admin)->post(route('admin.turnos.colaboradores.store'), $this->persona($correo))
            ->assertSessionHasNoErrors();
        $this->assertSame(trim($correo), Colaborador::sole()->correo);
        Colaborador::query()->delete();

        $this->post(route('admin.usuarios.store'), $this->cuenta($correo))->assertSessionHasNoErrors();
        $this->assertSame(trim($correo), User::where('documento', '1122334455')->sole()->email);
    }

    #[DataProvider('normales')]
    public function test_los_correos_normales_pasan_por_la_carga_masiva(string $correo): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.turnos.colaboradores.carga.importar'), ['archivo' => $this->excel($correo)])
            ->assertSessionHasNoErrors()->assertSessionMissing('carga_errores');

        $this->assertSame(trim($correo), Colaborador::sole()->correo);
    }

    #[DataProvider('normales')]
    public function test_los_correos_normales_pasan_por_el_enlace_publico_de_evidencias(string $correo): void
    {
        $this->enviarEvidencia($correo)->assertSessionHasNoErrors();

        $this->assertSame(trim($correo), Recepcion::sole()->remitente_email);
    }

    #[DataProvider('normales')]
    public function test_los_correos_normales_pasan_al_registrarse_por_el_enlace(string $correo): void
    {
        $this->registrarseAlMarcar($correo)->assertSessionHasNoErrors();

        $this->assertSame(trim($correo), Colaborador::sole()->correo);
    }

    public function test_quien_ya_tiene_un_correo_con_espacio_puede_corregirlo(): void
    {
        $persona = Colaborador::factory()->create([
            'dependencia_id' => $this->dependencia->id, 'componente_id' => $this->calle->id,
            'nodo_id' => $this->nodo->id, 'cargo' => 'Monitor de ruta',
            'documento' => '1017000111', 'correo' => 'ana. perez@example.co',
        ]);

        $this->actingAs($this->admin)->get(route('admin.turnos.colaboradores.edit', $persona))
            ->assertOk()->assertSee('value="ana. perez@example.co"', false);

        $this->put(route('admin.turnos.colaboradores.update', $persona), $this->persona('ana. perez@example.co'))
            ->assertSessionHasErrors('correo');

        $this->put(route('admin.turnos.colaboradores.update', $persona), $this->persona('ana.perez@example.co'))
            ->assertSessionHasNoErrors();
        $this->assertSame('ana.perez@example.co', $persona->fresh()->correo);

        $usuario = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia);
        $usuario->update(['email' => 'luis. gomez@example.co']);
        $ficha = fn (string $correo) => ['documento' => $usuario->documento] + $this->cuenta($correo);

        $this->get(route('admin.usuarios.edit', $usuario))
            ->assertOk()->assertSee('value="luis. gomez@example.co"', false);

        $this->put(route('admin.usuarios.update', $usuario), $ficha('luis. gomez@example.co'))
            ->assertSessionHasErrors('email');

        $this->put(route('admin.usuarios.update', $usuario), $ficha('luis.gomez@example.co'))
            ->assertSessionHasNoErrors();
        $this->assertSame('luis.gomez@example.co', $usuario->fresh()->email);
    }
}
