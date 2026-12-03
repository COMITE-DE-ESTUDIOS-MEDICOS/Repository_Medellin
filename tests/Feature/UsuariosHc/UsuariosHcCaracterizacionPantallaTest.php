<?php

namespace Tests\Feature\UsuariosHc;

use App\Enums\RolDependencia;
use App\Livewire\UsuariosHc\Caracterizacion;
use App\Models\Cie10;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Pais;
use App\Models\RespuestaUsuarioHc;
use App\Models\User;
use App\Models\UsuarioHc;
use App\Services\ContextoDependencia;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\TestCase;

/** DOC-26 (UHC-14): la pantalla de la caracterización (Livewire + Filament). */
class UsuariosHcCaracterizacionPantallaTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    private Componente $basica;

    private User $editor;

    private UsuarioHc $ficha;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dependencia = Dependencia::factory()->create();
        $this->basica = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Básica', 'slug' => 'basica', 'modulos' => ['usuarios_hc']]);
        $this->editor = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->basica);
        $this->ficha = UsuarioHc::factory()->en($this->basica)->create(['primer_nombre' => 'Ana', 'primer_apellido' => 'Gómez']);
    }

    /** Livewire::test no pasa por los middlewares: la dependencia y el componente se fijan a mano. */
    private function pantalla(?User $usuario = null)
    {
        $contexto = app(ContextoDependencia::class);
        $contexto->establecer($this->dependencia);
        $contexto->establecerComponente($this->basica);
        $this->actingAs($usuario ?? $this->editor);

        return Livewire::test(Caracterizacion::class, ['fichaId' => $this->ficha->id]);
    }

    private function respuesta(string $campo, string $opcion, string $texto, bool $principal = false): void
    {
        RespuestaUsuarioHc::create(['usuario_hc_id' => $this->ficha->id, 'campo' => $campo, 'fuente' => 'x',
            'opcion' => $opcion, 'texto' => $texto, 'principal' => $principal]);
    }

    public function test_doc26_ca13_con_edicion_se_ve_y_guarda_y_la_ruta_monta_el_componente(): void
    {
        $this->actingAs($this->editor)->get(route('usuarios-hc.caracterizacion', $this->ficha))
            ->assertOk()->assertSeeLivewire(Caracterizacion::class)->assertSee('Caracterización de')->assertSee('Guardar caracterización');

        $this->pantalla()
            ->assertFormSet(['escolaridad' => null, 'edad_vista' => 'Sin información'])
            ->fillForm(['escolaridad' => 'tecnico', 'calle_anios' => 2])
            ->callAction('guardar')
            ->assertHasNoFormErrors();

        $this->assertSame(['tecnico' => 'Técnico'], RespuestaUsuarioHc::where('campo', 'escolaridad')->pluck('texto', 'opcion')->all());
        $this->assertSame(2, $this->ficha->fresh()->caracterizacion->calle_anios);
    }

    public function test_doc26_ca13_sin_permiso_de_editar_el_formulario_sale_deshabilitado_y_no_guarda(): void
    {
        $this->actingAs($this->editor);
        // Hoy quien ve la caracterización también la edita (DOC-26 sola): se simula que «update» se niega.
        Gate::before(fn ($usuario, $habilidad) => $habilidad === 'update' ? false : null);

        $contexto = app(ContextoDependencia::class);
        $contexto->establecer($this->dependencia);
        $contexto->establecerComponente($this->basica);

        Livewire::test(Caracterizacion::class, ['fichaId' => $this->ficha->id])
            ->assertSee('Puedes ver estos datos, pero no cambiarlos')
            ->assertDontSee('Guardar caracterización')
            ->assertFormFieldIsDisabled('escolaridad')
            ->set('data.escolaridad', 'tecnico')
            ->call('guardarCambios')
            ->assertForbidden();

        $this->assertSame(0, RespuestaUsuarioHc::count());
    }

    public function test_doc26_ca14_ca37_llenar_vacio_no_pide_motivo_y_cambiar_uno_informado_si(): void
    {
        $this->pantalla()->fillForm(['sexo' => array_key_first(config('repositorio.usuarios_hc.sexo.opciones'))])->callAction('guardar')->assertHasNoFormErrors();
        $this->assertSame(1, RespuestaUsuarioHc::where('campo', 'sexo')->count());

        $opcion = array_key_first(config('repositorio.usuarios_hc.sexo.opciones') ?? []);
        $otra = array_keys(config('repositorio.usuarios_hc.sexo.opciones'))[1] ?? null;
        $this->assertNotNull($otra);
        $actual = RespuestaUsuarioHc::where('campo', 'sexo')->value('opcion');
        $nueva = $actual === $opcion ? $otra : $opcion;

        $pantalla = $this->pantalla()->fillForm(['sexo' => $nueva])->callAction('guardar')
            ->assertHasFormErrors(['motivo']);
        $this->assertSame($actual, RespuestaUsuarioHc::where('campo', 'sexo')->value('opcion'));

        $pantalla->fillForm(['sexo' => $nueva, 'motivo' => 'Se corrigió'])->callAction('guardar')->assertHasNoFormErrors();
        $this->assertSame($nueva, RespuestaUsuarioHc::where('campo', 'sexo')->value('opcion'));
    }

    public function test_doc26_ca15_con_revision_vieja_sale_el_aviso_con_el_enlace_y_no_se_guarda(): void
    {
        $pantalla = $this->pantalla();
        $this->ficha->forceFill(['revision' => $this->ficha->revision + 2])->saveQuietly();

        $pantalla->fillForm(['escolaridad' => 'tecnico'])->callAction('guardar')
            ->assertSee('Recargar la caracterización')
            ->assertSeeHtml('href="'.route('usuarios-hc.caracterizacion', $this->ficha).'"');

        $this->assertSame(0, RespuestaUsuarioHc::count());
    }

    public function test_doc26_sin_cambios_avisa_y_no_escribe(): void
    {
        $this->pantalla()->callAction('guardar')->assertNotified('No cambiaste ningún dato');
    }

    public function test_doc26_ca33_un_codigo_deshabilitado_sale_con_su_texto_guardado(): void
    {
        Pais::create(['codigo' => '170', 'nombre' => 'Colombia nueva', 'nombre_oficial' => 'Colombia', 'habilitado' => false]);
        Cie10::create(['codigo' => 'F200', 'nombre' => 'Esquizofrenia paranoide nueva', 'habilitado' => false]);
        Cie10::create(['codigo' => 'I10X', 'nombre' => 'Hipertensión', 'habilitado' => true]);
        $this->respuesta('nacionalidad', '170', 'Colombia vieja');
        $this->respuesta('otros_diagnosticos_psiquiatria', 'F200', 'F200 - Esquizofrenia paranoide vieja');

        $this->pantalla()
            ->assertFormFieldExists('nacionalidad', fn (Select $campo) => $campo->getOptionLabel() === 'Colombia vieja')
            ->assertFormFieldExists('otros_diagnosticos_psiquiatria', fn (Select $campo) => $campo->getOptionLabels() === ['F200' => 'F200 - Esquizofrenia paranoide vieja'])
            ->assertFormSet(['nacionalidad' => '170', 'otros_diagnosticos_psiquiatria' => ['F200']]);
    }

    public function test_doc26_los_campos_de_catalogo_vacio_no_aparecen(): void
    {
        $this->pantalla()
            ->assertFormFieldDoesNotExist('nacionalidad')
            ->assertFormFieldDoesNotExist('diagnostico_psiquiatria')
            ->assertFormFieldDoesNotExist('diagnosticos_medicina_general')
            ->assertFormFieldExists('escolaridad');

        Cie10::create(['codigo' => 'I10X', 'nombre' => 'Hipertensión', 'habilitado' => true]);
        $this->pantalla()->assertFormFieldExists('diagnosticos_medicina_general')->assertFormFieldDoesNotExist('nacionalidad');
    }

    public function test_doc26_medicina_general_exige_la_principal_entre_las_elegidas(): void
    {
        Cie10::create(['codigo' => 'I10X', 'nombre' => 'Hipertensión', 'habilitado' => true]);
        Cie10::create(['codigo' => 'E119', 'nombre' => 'Diabetes', 'habilitado' => true]);

        $this->pantalla()
            ->fillForm(['diagnosticos_medicina_general' => ['I10X', 'E119']])
            ->callAction('guardar')
            ->assertHasFormErrors(['diagnosticos_medicina_general_principal']);
        $this->assertSame(0, RespuestaUsuarioHc::count());

        $this->pantalla()
            ->fillForm(['diagnosticos_medicina_general' => ['I10X', 'E119'], 'diagnosticos_medicina_general_principal' => 'E119'])
            ->callAction('guardar')
            ->assertHasNoFormErrors();
        $this->assertSame(['E119'], RespuestaUsuarioHc::where('principal', true)->pluck('opcion')->all());
    }

    public function test_doc26_ca10_las_excluyentes_se_rechazan_con_el_mensaje_en_el_campo(): void
    {
        $lista = config('repositorio.usuarios_hc.sustancias');
        $excluyente = $lista['excluyentes'][0] ?? null;
        $this->assertNotNull($excluyente, 'La lista de sustancias debe tener una opción excluyente.');
        $otra = collect(array_keys($lista['opciones']))->first(fn ($c) => $c !== $excluyente);

        $this->pantalla()->fillForm(['sustancias' => [$excluyente, $otra]])->callAction('guardar')->assertHasFormErrors(['sustancias']);
        $this->assertSame(0, RespuestaUsuarioHc::count());
    }
}
