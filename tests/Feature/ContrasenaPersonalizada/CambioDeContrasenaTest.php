<?php

namespace Tests\Feature\ContrasenaPersonalizada;

use App\Enums\AccionAuditoria;
use App\Enums\ResultadoCambio;
use App\Models\Auditoria;
use App\Models\User;
use App\Notifications\ContrasenaCambiada;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/** DOC-35, PWD-05: `update` del cambio de contraseña (CA-02 a CA-05, CA-07, CA-09 a CA-11, CA-13). */
class CambioDeContrasenaTest extends TestCase
{
    use RefreshDatabase;

    private const LLAVE = 'llave-cambio-secreta';

    private const NUEVA = 'Clave-nueva-muy-secreta-77';

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.authentik.base_url' => 'https://authentik.test',
            'services.authentik.password_token' => self::LLAVE,
        ]);

        $this->usuario = User::factory()->create(['documento' => '123456', 'authentik_id' => '42', 'debe_cambiar_password' => true]);
        RateLimiter::clear("contrasena:{$this->usuario->id}");
    }

    private function fakeAuthentik($set = null): void
    {
        Http::fake([
            '*/api/v3/core/users/42/set_password/' => $set ?? Http::response('', 204),
            '*/api/v3/core/users/42/' => Http::response(['username' => '123456']),
        ]);
    }

    private function envia(array $campos = [], ?User $como = null)
    {
        return $this->actingAs($como ?? $this->usuario)
            ->withSession(['authentik_auth_at' => now()->timestamp])
            ->from(route('perfil.contrasena'))
            ->put(route('perfil.contrasena.update'), $campos + ['password' => self::NUEVA, 'password_confirmation' => self::NUEVA]);
    }

    private function seEnvioSetPassword(): bool
    {
        return Http::recorded(fn (Request $r) => str_contains($r->url(), 'set_password'))->isNotEmpty();
    }

    public function test_doc35_ca02_sin_llave_no_se_ofrece_y_el_envio_directo_no_llama_a_authentik(): void
    {
        config(['services.authentik.password_token' => null]);
        Http::fake();

        $this->envia()->assertSessionHasErrors('password');
        $this->actingAs($this->usuario)->get(route('perfil.contrasena'))->assertRedirect(route('perfil.edit'));
        $this->actingAs($this->usuario->fresh())->withoutMiddleware(\App\Http\Middleware\ExigirContrasenaPropia::class)
            ->get(route('perfil.edit'))->assertOk()
            ->assertSee('El cambio de contraseña no está disponible en este servidor')
            ->assertDontSee('Cambiar mi contraseña');

        Http::assertNothingSent();
        $this->assertTrue($this->usuario->fresh()->debe_cambiar_password);
    }

    public function test_doc35_ca01_con_llave_y_cuenta_ligada_mi_perfil_ofrece_cambiar_mi_contrasena(): void
    {
        $this->actingAs($this->usuario)->withoutMiddleware(\App\Http\Middleware\ExigirContrasenaPropia::class)
            ->get(route('perfil.edit'))->assertOk()
            ->assertSee('Cambiar mi contraseña')
            ->assertSee(route('perfil.contrasena'), false);
    }

    public function test_doc35_pantalla_obligatoria_sin_menu_y_voluntaria_con_volver_a_mi_perfil(): void
    {
        $this->actingAs($this->usuario)->withSession(['authentik_auth_at' => now()->timestamp])
            ->get(route('perfil.contrasena'))->assertOk()
            ->assertSee('Antes de seguir, ponte una contraseña propia.')
            ->assertSee('Cerrar sesión')
            ->assertDontSee('menu-lateral', false)
            ->assertDontSee('Volver a mi perfil');

        $this->usuario->forceFill(['debe_cambiar_password' => false])->save();
        $this->actingAs($this->usuario->fresh())->withSession(['authentik_auth_at' => now()->timestamp])
            ->get(route('perfil.contrasena'))->assertOk()
            ->assertSee('Volver a mi perfil')
            ->assertSee('menu-lateral', false);
    }

    public function test_doc35_ca03_sin_cuenta_ligada_no_se_ofrece_y_el_envio_directo_no_llama_a_authentik(): void
    {
        $sinCuenta = User::factory()->create(['authentik_id' => null]);
        Http::fake();

        $this->envia([], $sinCuenta)->assertSessionHasErrors('password');
        $this->actingAs($sinCuenta)->get(route('perfil.contrasena'))->assertRedirect(route('perfil.edit'));
        $this->actingAs($sinCuenta)->withoutMiddleware(\App\Http\Middleware\ExigirContrasenaPropia::class)
            ->get(route('perfil.edit'))->assertOk()
            ->assertSee('Tu cuenta todavía no está ligada')
            ->assertDontSee('Cambiar mi contraseña');

        Http::assertNothingSent();
    }

    public function test_doc35_ca04_un_cambio_valido_llama_una_vez_con_la_llave_de_cambio_avisa_y_audita(): void
    {
        $this->fakeAuthentik();
        RateLimiter::hit("contrasena:{$this->usuario->id}", 900);

        $this->envia()->assertRedirect(route('inicio'))->assertSessionHas('exito');

        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->hasHeader('Authorization', 'Bearer '.self::LLAVE));
        Http::assertSentCount(2);
        $this->assertFalse($this->usuario->fresh()->debe_cambiar_password);
        $this->assertSame(0, RateLimiter::attempts("contrasena:{$this->usuario->id}"));

        $this->assertSame(1, Auditoria::where('accion', AccionAuditoria::ContrasenaCambiada->value)->where('user_id', $this->usuario->id)->count());

        $aviso = $this->usuario->notifications()->sole();
        $this->assertSame(ContrasenaCambiada::class, $aviso->type);
        $this->assertSame('/perfil', $aviso->data['url']);
        $this->assertStringContainsString('Si no fuiste tú', $aviso->data['mensaje']);
        $this->assertMatchesRegularExpression('/ de [a-z]+ a las \d{1,2}:\d{2} [ap]\. m\./u', $aviso->data['mensaje']);
    }

    public function test_doc35_ca04_sin_la_marca_vuelve_a_mi_perfil(): void
    {
        $this->usuario->forceFill(['debe_cambiar_password' => false])->save();
        $this->fakeAuthentik();

        $this->envia()->assertRedirect(route('perfil.edit'));
    }

    public function test_doc35_ca05_un_identificador_ajeno_en_el_envio_se_ignora(): void
    {
        $otro = User::factory()->create(['documento' => '999', 'authentik_id' => '77']);
        $this->fakeAuthentik();

        $this->envia(['user' => $otro->id, 'user_id' => $otro->id, 'authentik_id' => '77', 'documento' => '999']);

        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/users/77/'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/users/42/set_password/'));
        $this->assertCount(1, $this->usuario->notifications);
        $this->assertCount(0, $otro->notifications);
    }

    public function test_doc35_ca07_las_reglas_se_comprueban_antes_de_llamar_a_authentik(): void
    {
        Http::fake();
        $casos = [
            ['password' => 'corta', 'password_confirmation' => 'corta', 'al menos 10 caracteres'],
            ['password' => 'Clave-larga-1234', 'password_confirmation' => 'otra-distinta-12', 'no coinciden'],
            ['password' => 'xx-123456-xx-yy', 'password_confirmation' => 'xx-123456-xx-yy', 'número de cédula'],
            ['password' => '', 'password_confirmation' => '', 'Escribe tu contraseña'],
        ];

        foreach ($casos as $caso) {
            $mensaje = array_pop($caso);
            $this->envia($caso)->assertSessionHasErrors('password');
            $this->assertStringContainsString($mensaje, session('errors')->first('password'));
        }

        Http::assertNothingSent();
        $this->assertTrue($this->usuario->fresh()->debe_cambiar_password);
        $this->assertSame(4, RateLimiter::attempts("contrasena:{$this->usuario->id}"));
    }

    public function test_doc35_ca09_si_authentik_falla_todo_queda_igual(): void
    {
        foreach ([401, 403, 404, 500, 'sin conexión'] as $caso) {
            $this->fakeAuthentik($caso === 'sin conexión'
                ? fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout')
                : Http::response('', $caso));

            $this->envia()->assertSessionHasErrors('password');

            $this->assertTrue($this->usuario->fresh()->debe_cambiar_password, (string) $caso);
            $this->assertSame(0, $this->usuario->notifications()->count());
            $this->assertSame(0, Auditoria::where('accion', AccionAuditoria::ContrasenaCambiada->value)->count());
            $this->assertSame(0, RateLimiter::attempts("contrasena:{$this->usuario->id}"), 'el fallo del servidor no cuenta');
        }
    }

    /** v1.1: el envío salió y Authentik no respondió: no se afirma nada, queda en la auditoría y la marca sigue. */
    public function test_doc35_ca09_sin_respuesta_al_cambiar_dice_que_no_se_sabe_y_queda_en_la_auditoria(): void
    {
        $this->fakeAuthentik(fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout'));

        $this->envia()->assertSessionHasErrors(['password' => ResultadoCambio::SinConfirmar->mensaje()]);

        $this->assertTrue($this->usuario->fresh()->debe_cambiar_password);
        $this->assertSame(0, $this->usuario->notifications()->count());
        $this->assertSame(1, Auditoria::where('accion', AccionAuditoria::ContrasenaCambioSinConfirmar->value)->count());
        $this->assertSame(0, Auditoria::where('accion', AccionAuditoria::ContrasenaCambiada->value)->count());
        $this->assertSame(0, RateLimiter::attempts("contrasena:{$this->usuario->id}"));
    }

    public function test_doc35_ca09_un_rechazo_de_authentik_se_muestra_en_espanol_y_cuenta_para_el_limite(): void
    {
        $this->fakeAuthentik(Http::response(['password' => ['detalle técnico de Authentik']], 400));

        $this->envia()->assertSessionHasErrors('password');

        $this->assertStringNotContainsString('técnico', session('errors')->first('password'));
        $this->assertSame(1, RateLimiter::attempts("contrasena:{$this->usuario->id}"));
    }

    public function test_doc35_ca10_la_llave_y_la_contrasena_no_aparecen_en_ningun_lado(): void
    {
        Log::spy();
        $this->fakeAuthentik(Http::response('', 500));
        // Falla las reglas (no coincide) y luego falla Authentik: nada debe volver a la sesión.
        $this->envia(['password_confirmation' => 'otra'])->assertSessionDoesntHaveErrors('xx');
        $this->envia();
        $this->envia();

        $this->assertNull(session()->getOldInput('password'));
        $this->assertNull(session()->getOldInput('password_confirmation'));
        $this->assertStringNotContainsString(self::NUEVA, json_encode(session()->all()));

        $this->fakeAuthentik();
        $this->envia();

        $this->assertStringNotContainsString(self::NUEVA, json_encode(Auditoria::all()->toArray()));
        $this->assertStringNotContainsString(self::NUEVA, json_encode($this->usuario->notifications()->get()->toArray()));
        Log::shouldNotHaveReceived('warning', fn ($m, $c = []) => str_contains(json_encode($c), self::NUEVA) || str_contains(json_encode($c), self::LLAVE));
    }

    public function test_doc35_ca11_tras_cinco_fallos_en_quince_minutos_el_sexto_no_llega_a_authentik(): void
    {
        Http::fake();

        for ($i = 0; $i < 5; $i++) {
            $this->envia(['password' => 'corta', 'password_confirmation' => 'corta']);
        }

        // Aunque ahora sea válido, el sexto no llega.
        $this->fakeAuthentik();
        $this->envia()->assertSessionHasErrors('password');

        $this->assertStringContainsString('Demasiados intentos', session('errors')->first('password'));
        Http::assertNothingSent();
        $this->assertTrue($this->usuario->fresh()->debe_cambiar_password);
    }

    public function test_doc35_ca13_sin_sesion_no_se_llama_a_authentik(): void
    {
        Http::fake();

        $this->put(route('perfil.contrasena.update'), ['password' => self::NUEVA, 'password_confirmation' => self::NUEVA])
            ->assertRedirect(route('login'));

        Http::assertNothingSent();
    }

    public function test_doc35_ca13_sin_proteccion_contra_falsificacion_no_se_llama_a_authentik(): void
    {
        Http::fake();
        // Laravel apaga la comprobación en pruebas: se enciende a propósito.
        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });

        $this->actingAs($this->usuario)
            ->withSession(['authentik_auth_at' => now()->timestamp])
            ->put(route('perfil.contrasena.update'), ['password' => self::NUEVA, 'password_confirmation' => self::NUEVA])
            ->assertStatus(419);

        Http::assertNothingSent();
        $this->assertSame('La página venció. Vuelve a cargarla.', __('Page Expired'));
    }
}
