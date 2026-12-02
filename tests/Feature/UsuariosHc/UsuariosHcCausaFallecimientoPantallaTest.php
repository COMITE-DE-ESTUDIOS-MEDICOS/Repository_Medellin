<?php

namespace Tests\Feature\UsuariosHc;

use App\Enums\RolDependencia;
use App\Livewire\UsuariosHc\Listado;
use App\Models\Auditoria;
use App\Models\Estadia;
use App\Models\UsuarioHc;
use App\Services\FichasUsuariosHc;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Feature\IngresosEgresos\PreparaEstadias;
use Tests\TestCase;

/** DOC-26 v1.3 (UHC-24): la causa de fallecimiento en «Corregir», en la ficha y fuera de ellas (CA-39, CA-45 a CA-47). */
class UsuariosHcCausaFallecimientoPantallaTest extends TestCase
{
    use PreparaEstadias, RefreshDatabase;

    private const SECRETO = 'Textosecreto de la causa';

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEstadias();
        Notification::fake();
    }

    private function fichaDe(): UsuarioHc
    {
        return UsuarioHc::withoutGlobalScopes()->find($this->persona->id);
    }

    /** Marca «Fallecida» con causa (o sin ella, como la deja un egreso) y vuelve a la sesión de Edición. */
    private function fallecida(?string $causa = self::SECRETO): void
    {
        $this->como($this->usuarioCon(RolDependencia::Administracion, $this->dependencia));
        $servicio = app(FichasUsuariosHc::class);

        if ($causa === null) {
            $servicio->cambiarEstadoVital($this->fichaDe(), UsuarioHc::FALLECIDA, now(), 'Egreso por fallecimiento');
        } else {
            $ficha = $this->fichaDe();
            $servicio->corregir($ficha, ['estado_vital' => 'fallecida', 'fecha_fallecimiento' => '2026-12-01', 'causa_fallecimiento' => $causa], (int) $ficha->revision, 'Prueba');
        }

        $this->como($this->edicion);
    }

    private function datos(array $cambios = []): array
    {
        $f = $this->fichaDe();

        return $cambios + [
            'tipo_documento' => $f->tipo_documento, 'numero_documento' => $f->numero_documento, 'numero_ficha' => $f->numero_ficha,
            'primer_nombre' => $f->primer_nombre, 'primer_apellido' => $f->primer_apellido,
            'estado_vital' => $f->estado_vital, 'revision' => $f->revision, 'motivo' => 'Prueba',
        ];
    }

    public function test_doc26_ca39_el_campo_va_con_la_fecha_y_con_viva_queda_oculto(): void
    {
        $viva = $this->get(route('usuarios-hc.edit', $this->persona))->assertOk()->getContent();

        // Estado y fecha en la primera fila; la causa debajo, a todo el ancho, oculta mientras diga «Viva».
        $this->assertStringContainsString('<div data-fecha-fallecimiento class="hidden">', $viva);
        $this->assertMatchesRegularExpression('/<div data-fecha-fallecimiento class="hidden">.*<div data-causa-fallecimiento class="sm:col-span-2 hidden">\s*<label for="causa_fallecimiento"[^>]*>Causa de fallecimiento<\/label>\s*<textarea id="causa_fallecimiento" name="causa_fallecimiento" rows="3" maxlength="500"/s', $viva);
        $this->assertDoesNotMatchRegularExpression('/<textarea id="causa_fallecimiento"[^>]*(disabled|required)/', $viva);
        $this->assertStringContainsString('Obligatoria al pasar de Viva a Fallecida. Si no se conoce, escribe «No se conoce».', $viva);
    }

    public function test_doc26_ca39_fallecida_sin_causa_vuelve_con_el_mensaje_y_lo_escrito(): void
    {
        $mensaje = 'Escribe la causa de fallecimiento; si no se conoce, escribe «No se conoce».';

        $this->from(route('usuarios-hc.edit', $this->persona))
            ->put(route('usuarios-hc.update', $this->persona), $this->datos(['estado_vital' => 'fallecida', 'alias' => 'Pacho', 'causa_fallecimiento' => '   ']))
            ->assertRedirect(route('usuarios-hc.edit', $this->persona))
            ->assertSessionHasErrors(['causa_fallecimiento' => $mensaje]);

        $html = $this->get(route('usuarios-hc.edit', $this->persona))->assertOk()->getContent();
        $this->assertStringContainsString($mensaje, $html);
        $this->assertStringContainsString('value="Pacho"', $html);
        $this->assertStringContainsString('<option value="fallecida" selected', $html);
        $this->assertStringNotContainsString('<div data-fecha-fallecimiento class="hidden">', $html);
        $this->assertStringContainsString('<div data-causa-fallecimiento class="sm:col-span-2">', $html);
        $this->assertSame(UsuarioHc::VIVA, $this->fichaDe()->estado_vital);

        // Con la causa, se guarda y se ve en la ficha.
        $this->put(route('usuarios-hc.update', $this->persona), $this->datos(['estado_vital' => 'fallecida', 'causa_fallecimiento' => 'No se conoce']))
            ->assertRedirect(route('usuarios-hc.show', $this->persona));
        $this->get(route('usuarios-hc.show', $this->persona))->assertSee('Causa de fallecimiento')->assertSee('No se conoce');
    }

    public function test_doc26_ca45_la_ficha_y_corregir_muestran_la_causa_solo_con_el_permiso(): void
    {
        $this->fallecida();

        foreach ([route('usuarios-hc.show', $this->persona), route('usuarios-hc.edit', $this->persona)] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('Causa de fallecimiento', $html);
            $this->assertStringContainsString(self::SECRETO, $html);
        }

        // Coordinación, el líder y el superadministrador también.
        foreach ([RolDependencia::Coordinacion, RolDependencia::Administracion] as $rol) {
            $this->como($this->usuarioCon($rol, $this->dependencia, $rol === RolDependencia::Administracion ? null : $this->basica));
            $this->get(route('usuarios-hc.show', $this->persona))->assertOk()->assertSee(self::SECRETO);
        }

        // Lectura y otro componente: la ficha sin la causa ni la etiqueta.
        $lectura = $this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica);
        $this->como($lectura);
        $this->get(route('usuarios-hc.show', $this->persona))->assertOk()
            ->assertSee($this->persona->primer_nombre)->assertDontSee('Causa de fallecimiento')->assertDontSee(self::SECRETO);

        $otro = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->estabilizacion);
        $this->como($otro, $this->estabilizacion);
        $this->get(route('usuarios-hc.show', $this->persona))->assertOk()
            ->assertDontSee('Causa de fallecimiento')->assertDontSee(self::SECRETO);
    }

    public function test_doc26_ca45_repetido_y_campana_no_contienen_la_causa(): void
    {
        // Campana: marcarla Fallecida con estadía activa avisa a la Coordinación sin la causa.
        Estadia::factory()->en($this->basica)->create([
            'usuario_hc_id' => $this->persona->id, 'sede_id' => $this->sede->id, 'sede_nombre' => $this->sede->nombre,
        ]);
        $coordinacion = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->basica);
        $this->fallecida();
        Notification::assertSentTo($coordinacion, \App\Notifications\FallecidaConEstadiaActiva::class,
            fn ($aviso) => ! str_contains(json_encode($aviso->toArray($coordinacion), JSON_UNESCAPED_UNICODE), self::SECRETO));

        // Documento repetido: el mensaje nombra la ficha existente, nunca su causa.
        $f = $this->fichaDe();
        $this->post(route('usuarios-hc.store'), [
            'tipo_documento' => $f->tipo_documento, 'numero_documento' => $f->numero_documento,
            'primer_nombre' => 'Otra', 'primer_apellido' => 'Persona',
        ])->assertSessionHasErrors('numero_documento');
        $this->assertStringContainsString('Ya existe una ficha', session('errors')->first('numero_documento'));
        $this->assertStringNotContainsString(self::SECRETO, json_encode(session('errors')->all(), JSON_UNESCAPED_UNICODE));
    }

    public function test_doc26_ca45_lista_busqueda_coincidencias_e_ingresos_no_contienen_la_causa(): void
    {
        $this->fallecida();
        $estadia = Estadia::factory()->en($this->basica)->egresada()->create([
            'usuario_hc_id' => $this->persona->id, 'sede_id' => $this->sede->id, 'sede_nombre' => $this->sede->nombre,
            'ingreso_en' => '2026-12-09 08:00', 'egreso_en' => '2026-12-09 12:00',
            'procedencia' => 'estabilizacion', 'procedencia_texto' => 'Estabilización',
        ]);
        // Con solo estadías egresadas, la ficha la ve el líder (CA-24); ahí se comprueba que el resto no la trae.
        $this->como($this->usuarioCon(RolDependencia::Administracion, $this->dependencia));

        $this->get(route('usuarios-hc.index'))->assertOk()->assertDontSee(self::SECRETO)->assertDontSee('Causa de fallecimiento');
        Livewire::test(Listado::class)->assertCanSeeTableRecords([$this->fichaDe()])->assertDontSee(self::SECRETO);
        Livewire::test(Listado::class)->set('tableSearch', 'Textosecreto')->assertCanNotSeeTableRecords([$this->fichaDe()]);

        $this->get(route('ingresos-egresos.index'))->assertOk()->assertDontSee(self::SECRETO)->assertDontSee('Causa de fallecimiento');
        $this->get(route('ingresos-egresos.estadias.show', $estadia))->assertOk()->assertDontSee(self::SECRETO)->assertDontSee('Causa de fallecimiento');
    }

    public function test_doc26_ca46_abrir_la_ficha_y_corregir_no_deja_registro_en_la_auditoria(): void
    {
        $this->fallecida();
        $antes = Auditoria::withoutGlobalScopes()->count();

        $this->get(route('usuarios-hc.show', $this->persona))->assertOk()->assertSee(self::SECRETO);
        $this->get(route('usuarios-hc.edit', $this->persona))->assertOk()->assertSee(self::SECRETO);

        $this->assertSame($antes, Auditoria::withoutGlobalScopes()->count());
    }

    public function test_doc26_ca47_una_fallecida_de_antes_muestra_no_informada_y_se_corrige(): void
    {
        $this->fallecida(null);

        $this->get(route('usuarios-hc.show', $this->persona))->assertOk()->assertSee('Causa de fallecimiento')->assertSee('No informada');
        $this->get(route('usuarios-hc.edit', $this->persona))->assertOk()->assertSee('Causa de fallecimiento');

        $this->put(route('usuarios-hc.update', $this->persona), $this->datos(['causa_fallecimiento' => 'Cirrosis', 'motivo' => 'Llegó el certificado']))
            ->assertRedirect(route('usuarios-hc.show', $this->persona));
        $this->get(route('usuarios-hc.show', $this->persona))->assertSee('Cirrosis')->assertDontSee('No informada');
    }
}
