<?php

namespace Tests\Feature\ContrasenaPersonalizada;

use App\Enums\ResultadoCambio;
use App\Http\Middleware\ExigirContrasenaPropia;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

/** DOC-35, PWD-06: middleware del cambio obligatorio (CA-14, CA-15). */
class CambioObligatorioTest extends TestCase
{
    use RefreshDatabase;

    private const AVISO = 'Tu contraseña es temporal';

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.authentik.base_url' => 'https://authentik.test', 'services.authentik.password_token' => 'llave']);
        $this->usuario = User::factory()->create(['documento' => '123456', 'authentik_id' => '42', 'debe_cambiar_password' => true]);
        RateLimiter::clear("contrasena:{$this->usuario->id}");
    }

    public function test_doc35_ca14_con_la_marca_solo_se_abre_la_pantalla_de_cambio_hasta_lograrlo(): void
    {
        $this->actingAs($this->usuario);

        foreach (['inicio', 'documentos.index', 'admin.usuarios.index', 'admin.turnos.colaboradores.index', 'usuarios-hc.index', 'perfil.edit'] as $ruta) {
            $this->get(route($ruta))->assertRedirect(route('perfil.contrasena'));
        }

        // Livewire y JSON no se redirigen y no filtran datos; la pantalla del cambio y salir sí pasan.
        $this->getJson(route('documentos.index'))->assertForbidden();
        $this->withSession(['authentik_auth_at' => now()->timestamp])->get(route('perfil.contrasena'))->assertOk();
        $this->assertContains(ExigirContrasenaPropia::class, Livewire::getPersistentMiddleware());

        // Un fallo de Authentik no quita la marca ni abre el resto.
        $estado = 500;
        Http::fake(['*/set_password/' => function () use (&$estado) { return Http::response('', $estado); }, '*/users/42/' => Http::response(['username' => '123456'])]);
        $this->withSession(['authentik_auth_at' => now()->timestamp])->put(route('perfil.contrasena.update'), ['password' => 'Clave-nueva-muy-secreta-77', 'password_confirmation' => 'Clave-nueva-muy-secreta-77']);
        $this->get(route('inicio'))->assertRedirect(route('perfil.contrasena'));

        // El cambio exitoso la quita y abre todo.
        $estado = 204;
        $this->withSession(['authentik_auth_at' => now()->timestamp])->put(route('perfil.contrasena.update'), ['password' => 'Clave-nueva-muy-secreta-77', 'password_confirmation' => 'Clave-nueva-muy-secreta-77'])->assertRedirect(route('inicio'));
        $this->assertFalse($this->usuario->fresh()->debe_cambiar_password);
        $this->get(route('inicio'))->assertOk();
    }

    public function test_doc35_ca14_salir_funciona_con_la_marca_y_el_superadmin_de_emergencia_no_la_tiene(): void
    {
        $this->actingAs($this->usuario)->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();

        $super = User::factory()->create(['es_superadmin' => true, 'password' => 'clave-de-emergencia', 'debe_cambiar_password' => true]);
        $this->post(route('login'), ['identificador' => $super->documento, 'password' => 'clave-de-emergencia']);
        $this->get(route('inicio'))->assertOk();
    }

    public function test_doc35_ca15_con_la_marca_sin_llave_o_sin_cuenta_ligada_entra_con_el_aviso(): void
    {
        $this->actingAs($this->usuario);

        config(['services.authentik.password_token' => null]);
        $this->get(route('inicio'))->assertOk();
        $this->assertTrue(view()->shared('contrasenaTemporal'));
        $this->get(route('inicio'))->assertSee(self::AVISO);

        config(['services.authentik.password_token' => 'llave']);
        $this->usuario->forceFill(['authentik_id' => null])->save();
        $this->get(route('inicio'))->assertOk()->assertSee(self::AVISO);
    }
}
