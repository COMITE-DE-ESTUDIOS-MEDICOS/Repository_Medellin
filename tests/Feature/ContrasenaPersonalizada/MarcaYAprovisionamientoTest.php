<?php

namespace Tests\Feature\ContrasenaPersonalizada;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Livewire\Usuarios;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\User;
use App\Services\ContextoDependencia;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** DOC-35, PWD-02: la marca de cambio obligatorio (CA-16) y que aprovisionar no toque contraseñas (CA-17). */
class MarcaYAprovisionamientoTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'https://authentik.test';

    private Dependencia $dependencia;

    private User $admin;

    /** Cuentas que ya existen en Authentik: username => pk. */
    private array $existentes = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.authentik.base_url' => self::BASE,
            'services.authentik.api_token' => 'llave-aprovisionar',
            'services.authentik.password_token' => 'llave-cambio',
            'services.authentik.grupo_id' => 'uuid-de-prueba',
        ]);

        $this->dependencia = Dependencia::factory()->create();
        $this->admin = $this->usuarioCon(RolDependencia::Administracion, $this->dependencia);
        $this->authentikContesta();
    }

    public function test_doc35_ca16_la_marca_se_pone_al_crear_la_cuenta_y_no_a_las_que_ya_existian(): void
    {
        $this->existentes = ['2000000002' => 55];

        $this->actingAs($this->admin)->post(route('admin.usuarios.store'), $this->altaDe('1000000001'))->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('admin.usuarios.store'), $this->altaDe('2000000002'))->assertSessionHasNoErrors();

        $this->assertTrue(User::where('documento', '1000000001')->firstOrFail()->debe_cambiar_password);
        $this->assertFalse(User::where('documento', '2000000002')->firstOrFail()->debe_cambiar_password);
        $this->assertSame('55', User::where('documento', '2000000002')->value('authentik_id'));
    }

    public function test_doc35_ca16_las_personas_actuales_no_quedan_marcadas_y_la_marca_no_es_asignable_en_masa(): void
    {
        $this->assertFalse(User::factory()->create()->fresh()->debe_cambiar_password);
        $this->assertFalse((new User)->isFillable('debe_cambiar_password'));

        // Ya ligada a Authentik: dar acceso de nuevo no la marca.
        $ligada = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia);
        $ligada->forceFill(['authentik_id' => '77'])->save();
        $this->artisan('authentik:sincronizar-grupo')->assertSuccessful();
        $this->assertFalse($ligada->fresh()->debe_cambiar_password);
    }

    public function test_doc35_ca16_sincronizar_desde_la_tabla_marca_solo_si_crea_la_cuenta(): void
    {
        $coordinador = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia);
        $nueva = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia);
        $existente = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia);
        $this->existentes = [$existente->documento => 55];

        $this->actingAs($coordinador);
        app(ContextoDependencia::class)->establecer($this->dependencia);

        Livewire::test(Usuarios::class)
            ->callAction(TestAction::make('sincronizar')->table($nueva))
            ->callAction(TestAction::make('sincronizar')->table($existente));

        $this->assertTrue($nueva->fresh()->debe_cambiar_password);
        $this->assertFalse($existente->fresh()->debe_cambiar_password);
    }

    public function test_doc35_ca16_el_comando_sincronizar_grupo_marca_solo_las_cuentas_que_crea(): void
    {
        $nueva = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia);
        $existente = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia);
        $this->existentes = [$existente->documento => 55];

        $this->artisan('authentik:sincronizar-grupo')->assertSuccessful();

        $this->assertTrue($nueva->fresh()->debe_cambiar_password);
        $this->assertFalse($existente->fresh()->debe_cambiar_password);
    }

    public function test_doc35_ca16_la_marca_se_conserva_al_dar_acceso_otra_vez(): void
    {
        $this->actingAs($this->admin)->post(route('admin.usuarios.store'), $this->altaDe('1000000001'))->assertSessionHasNoErrors();
        $persona = User::where('documento', '1000000001')->firstOrFail();

        $this->artisan('authentik:sincronizar-grupo')->assertSuccessful();

        $this->assertTrue($persona->fresh()->debe_cambiar_password);
    }

    public function test_doc35_ca16_pedir_cambio_de_contrasena_pone_la_marca_audita_y_no_llama_a_authentik(): void
    {
        $coordinador = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia);
        $persona = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia);
        $persona->forceFill(['authentik_id' => '55'])->save();
        $this->actingAs($coordinador);
        app(ContextoDependencia::class)->establecer($this->dependencia);
        Http::fake();

        $tabla = Livewire::test(Usuarios::class)->assertActionVisible(TestAction::make('pedir-cambio-contrasena')->table($persona));
        $tabla->callAction(TestAction::make('pedir-cambio-contrasena')->table($persona))->assertHasNoActionErrors();

        $this->assertTrue($persona->fresh()->debe_cambiar_password);
        $this->assertDatabaseHas('auditorias', ['accion' => AccionAuditoria::ContrasenaCambioPedido->value, 'user_id' => $coordinador->id]);
        Http::assertNothingSent();

        // Ya con la marca, la acción no se ofrece.
        Livewire::test(Usuarios::class)->assertActionHidden(TestAction::make('pedir-cambio-contrasena')->table($persona));
    }

    public function test_doc35_ca16_pedir_cambio_no_se_ofrece_sin_cuenta_en_authentik_ni_fuera_del_alcance(): void
    {
        $coordinador = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia);
        $sinCuenta = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia);
        $porEncima = $this->usuarioCon(RolDependencia::Administracion, $this->dependencia);
        $porEncima->forceFill(['authentik_id' => '56'])->save();
        $this->actingAs($coordinador);
        app(ContextoDependencia::class)->establecer($this->dependencia);

        $tabla = Livewire::test(Usuarios::class)
            ->assertActionHidden(TestAction::make('pedir-cambio-contrasena')->table($sinCuenta));

        // Aunque la fila estuviera visible, el servidor rechaza a quien no alcanza.
        try {
            $tabla->callAction(TestAction::make('pedir-cambio-contrasena')->table($porEncima));
        } catch (\Throwable) {
        }
        $this->assertFalse($porEncima->fresh()->debe_cambiar_password);
        $this->assertFalse($sinCuenta->fresh()->debe_cambiar_password);
    }

    public function test_doc35_ca16_lectura_y_edicion_no_pueden_pedir_cambio_de_contrasena(): void
    {
        $persona = $this->usuarioCon(RolDependencia::Lectura, $this->dependencia);
        $persona->forceFill(['authentik_id' => '55'])->save();

        foreach ([RolDependencia::Lectura, RolDependencia::Edicion] as $rol) {
            $this->actingAs($this->usuarioCon($rol, $this->dependencia));
            app(ContextoDependencia::class)->establecer($this->dependencia);

            Livewire::test(Usuarios::class)->assertForbidden();
        }

        $this->assertFalse($persona->fresh()->debe_cambiar_password);
    }

    public function test_doc35_ca16_las_acciones_de_auditoria_tienen_etiqueta(): void
    {
        $this->assertSame('Cambió su contraseña', AccionAuditoria::ContrasenaCambiada->etiqueta());
        $this->assertSame('Cambió su contraseña de emergencia', AccionAuditoria::ContrasenaEmergenciaCambiada->etiqueta());
        $this->assertSame('Pidió el cambio de contraseña de una persona', AccionAuditoria::ContrasenaCambioPedido->etiqueta());
        $this->assertSame('contrasena.cambio_pedido', AccionAuditoria::ContrasenaCambioPedido->value);
    }

    public function test_doc35_ca17_aprovisionar_no_envia_contrasenas_ni_usa_la_llave_de_cambio(): void
    {
        $this->actingAs($this->admin)->post(route('admin.usuarios.store'), $this->altaDe('1000000001'))->assertSessionHasNoErrors();
        $persona = User::where('documento', '1000000001')->firstOrFail();

        $this->actingAs($this->admin)->put(route('admin.usuarios.update', $persona), $this->altaDe('1000000001', 'Otro Nombre'))->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->put(route('admin.usuarios.update', $persona), $this->altaDe('1000000001', 'Otro Nombre', false))->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->put(route('admin.usuarios.update', $persona), $this->altaDe('1000000001', 'Otro Nombre'))->assertSessionHasNoErrors();

        $coordinador = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia);
        $this->actingAs($coordinador);
        app(ContextoDependencia::class)->establecer($this->dependencia);
        Livewire::test(Usuarios::class)->callAction(TestAction::make('sincronizar')->table($persona));

        $this->assertNotEmpty(Http::recorded());
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'set_password') || str_contains($r->url(), 'recovery'));
        Http::assertNotSent(fn (Request $r) => array_key_exists('password', $r->data()));
        Http::assertNotSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer llave-cambio'));
    }

    /** Authentik fingido: busca en $existentes, crea con pk 77, lo demás responde 204. */
    private function authentikContesta(): void
    {
        Http::fake(function (Request $r) {
            if ($r->method() === 'GET' && str_starts_with($r->url(), self::BASE.'/api/v3/core/users/')) {
                $resultados = collect($this->existentes)
                    ->filter(fn ($pk, $username) => (string) $username === (string) $r['username'])
                    ->map(fn ($pk, $username) => ['pk' => $pk, 'username' => (string) $username])
                    ->values();

                return Http::response(['results' => $resultados]);
            }

            if ($r->method() === 'POST' && $r->url() === self::BASE.'/api/v3/core/users/') {
                return Http::response(['pk' => 77], 201);
            }

            return Http::response(null, 204);
        });
    }

    /** @return array<string, mixed> */
    private function altaDe(string $documento, string $nombre = 'Nueva Auxiliar', bool $activo = true): array
    {
        return [
            'name' => $nombre,
            'documento' => $documento,
            'email' => 'nueva'.$documento.'@cem.test',
            'rol' => RolDependencia::Edicion->value,
            'componente_id' => Componente::withoutGlobalScopes()->where('dependencia_id', $this->dependencia->id)->orderBy('id')->value('id'),
            'activo' => $activo ? 1 : 0,
        ];
    }
}
