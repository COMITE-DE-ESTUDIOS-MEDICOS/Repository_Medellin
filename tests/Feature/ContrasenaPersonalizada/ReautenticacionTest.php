<?php

namespace Tests\Feature\ContrasenaPersonalizada;

use App\Http\Controllers\Auth\ContrasenaController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use SocialiteProviders\Manager\OAuth2\User as UsuarioRemoto;
use Tests\TestCase;

/** DOC-35, PWD-04: reautenticación reciente (D4) y la ruta de regreso fuera de `guest`. */
class ReautenticacionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.authentik.base_url' => 'https://authentik.test', 'services.authentik.password_token' => 'llave']);
    }

    private function remoto(string $sub, string $documento, ?int $authTime): UsuarioRemoto
    {
        $remoto = (new UsuarioRemoto)->map(['id' => $sub, 'preferred_username' => $documento, 'name' => 'X', 'email' => null]);
        $b64 = fn (array $a) => rtrim(strtr(base64_encode(json_encode($a)), '+/', '-_'), '=');
        $cuerpo = $authTime === null ? ['sub' => $sub] : ['sub' => $sub, 'auth_time' => $authTime];
        $remoto->setAccessTokenResponseBody(['id_token' => $b64(['alg' => 'none']).'.'.$b64($cuerpo).'.']);

        return $remoto;
    }

    private ?Provider $proveedor = null;

    private array $cola = [];

    /** Un solo proveedor por prueba; cada `user()` devuelve el siguiente de la cola. */
    private function authentikDevuelve(UsuarioRemoto $remoto): Provider
    {
        $this->cola[] = $remoto;

        if ($this->proveedor === null) {
            $this->proveedor = Mockery::mock(Provider::class);
            $this->proveedor->shouldReceive('user')->andReturnUsing(fn () => array_shift($this->cola));
            Socialite::shouldReceive('driver')->with('authentik')->andReturn($this->proveedor);
        }

        return $this->proveedor;
    }

    public function test_doc35_ca12_sin_ingreso_reciente_se_pide_la_contrasena_en_authentik_y_vuelve_al_formulario(): void
    {
        $usuario = User::factory()->create(['documento' => '1122334455', 'authentik_sub' => 'sub-1', 'authentik_id' => '42']);

        // Sin ingreso reciente: el formulario manda a verificar.
        $this->actingAs($usuario)->get(route('perfil.contrasena'))->assertRedirect(route('perfil.contrasena.verificar'));

        // verificar va a Authentik con prompt=login y max_age=0.
        $proveedor = $this->authentikDevuelve($this->remoto('sub-1', '1122334455', now()->timestamp));
        $proveedor->shouldReceive('with')->once()->with(['prompt' => 'login', 'max_age' => 0])->andReturnSelf();
        $proveedor->shouldReceive('redirect')->once()->andReturn(redirect('https://auth.cem.test/authorize'));

        $this->actingAs($usuario)->get(route('perfil.contrasena.verificar'))->assertRedirect('https://auth.cem.test/authorize');
        $this->assertTrue(session('authentik_reautenticar'));

        // Vuelve la misma persona con un auth_time de ahora: reciente y al formulario.
        $ahora = now()->timestamp;
        $this->cola = [$this->remoto('sub-1', '1122334455', $ahora)];
        $this->get(route('authentik.callback'))->assertRedirect(route('perfil.contrasena'));

        $this->assertSame($ahora, session('authentik_auth_at'));
        $this->assertNull(session('authentik_reautenticar'));
        $this->assertAuthenticatedAs($usuario);
        $this->get(route('perfil.contrasena'))->assertOk();
    }

    /** R4: si Authentik no pidió la contraseña (auth_time viejo o ausente), no se confirma y no hay bucle con `verificar`. */
    public function test_doc35_ca12_el_regreso_sin_un_ingreso_reciente_no_confirma_ni_vuelve_a_verificar(): void
    {
        $usuario = User::factory()->create(['documento' => '1122334455', 'authentik_sub' => 'sub-1', 'authentik_id' => '42']);
        $this->authentikDevuelve($this->remoto('sub-1', '1122334455', now()->subHour()->timestamp));
        $this->authentikDevuelve($this->remoto('sub-1', '1122334455', null));

        foreach (['viejo', 'ausente'] as $caso) {
            $this->actingAs($usuario)->withSession(['authentik_reautenticar' => true])
                ->get(route('authentik.callback'))
                ->assertRedirect(route('perfil.edit'))
                ->assertSessionHas('error');

            $this->assertFalse(ContrasenaController::ingresoReciente(request()), "auth_time {$caso}");
            $this->assertAuthenticatedAs($usuario);
        }
    }

    public function test_doc35_ca12_al_ingresar_se_guarda_el_auth_time_y_sin_el_no_es_reciente(): void
    {
        $usuario = User::factory()->create(['documento' => '1122334455', 'authentik_id' => '42']);

        $this->authentikDevuelve($this->remoto('sub-1', '1122334455', now()->subSeconds(ContrasenaController::SEGUNDOS_INGRESO_RECIENTE + 5)->timestamp));
        $this->get(route('authentik.callback'))->assertRedirect(route('inicio'));
        $this->get(route('perfil.contrasena'))->assertRedirect(route('perfil.contrasena.verificar'));

        $this->post(route('logout'));
        $this->app['auth']->forgetGuards();

        $this->authentikDevuelve($this->remoto('sub-1', '1122334455', null));
        $this->get(route('authentik.callback'))->assertRedirect(route('inicio'));
        $this->assertNull(session('authentik_auth_at'));
        $this->get(route('perfil.contrasena'))->assertRedirect(route('perfil.contrasena.verificar'));

        $this->post(route('logout'));
        $this->app['auth']->forgetGuards();

        $this->authentikDevuelve($this->remoto('sub-1', '1122334455', now()->subMinutes(2)->timestamp));
        $this->get(route('authentik.callback'));
        $this->get(route('perfil.contrasena'))->assertOk();
    }

    public function test_doc35_ca12_con_sesion_y_sin_la_marca_el_regreso_va_a_inicio(): void
    {
        $usuario = User::factory()->create();

        $this->actingAs($usuario)->get(route('authentik.callback'))->assertRedirect(route('inicio'));
    }

    public function test_doc35_ca12_si_vuelve_otra_persona_la_sesion_no_cambia(): void
    {
        $usuario = User::factory()->create(['documento' => '1122334455', 'authentik_sub' => 'sub-1', 'authentik_id' => '42']);
        $otra = User::factory()->create(['documento' => '9988776655', 'authentik_sub' => 'sub-2', 'authentik_id' => '43']);
        RateLimiter::clear("contrasena:{$usuario->id}");

        $this->authentikDevuelve($this->remoto('sub-2', '9988776655', now()->timestamp));
        $this->actingAs($usuario)->withSession(['authentik_reautenticar' => true])
            ->get(route('authentik.callback'))
            ->assertRedirect(route('perfil.edit'))
            ->assertSessionHas('error');

        $this->assertAuthenticatedAs($usuario);
        $this->assertNull(session('authentik_auth_at'));
        $this->assertSame(1, RateLimiter::attempts("contrasena:{$usuario->id}"));
        $this->assertNotSame($otra->id, auth()->id());
    }

    public function test_doc35_ca12_si_authentik_falla_al_volver_no_se_confirma_nada(): void
    {
        $usuario = User::factory()->create();
        $proveedor = Mockery::mock(Provider::class);
        $proveedor->shouldReceive('user')->andThrow(new \RuntimeException('boom'));
        Socialite::shouldReceive('driver')->with('authentik')->andReturn($proveedor);

        $this->actingAs($usuario)->withSession(['authentik_reautenticar' => true])
            ->get(route('authentik.callback'))
            ->assertRedirect(route('perfil.edit'))
            ->assertSessionHas('error');

        $this->assertNull(session('authentik_auth_at'));
    }

    public function test_doc35_ca12_sin_sesion_las_rutas_de_contrasena_piden_ingresar(): void
    {
        $this->get(route('perfil.contrasena'))->assertRedirect(route('login'));
        $this->get(route('perfil.contrasena.verificar'))->assertRedirect(route('login'));
    }
}
