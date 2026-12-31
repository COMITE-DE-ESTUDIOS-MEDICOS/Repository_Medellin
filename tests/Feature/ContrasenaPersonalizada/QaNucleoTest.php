<?php

namespace Tests\Feature\ContrasenaPersonalizada;

use App\Models\Auditoria;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use SocialiteProviders\Manager\OAuth2\User as UsuarioRemoto;
use Tests\TestCase;

/**
 * QA de DOC-35 (núcleo, PWD-02 a PWD-05). Pruebas que demuestran hallazgos y
 * algunos bordes que la suite del equipo no cubre. Los que fallan son hallazgos.
 */
class QaNucleoTest extends TestCase
{
    use RefreshDatabase;

    private const LLAVE = 'llave-cambio-secreta';

    private const NUEVA = 'Clave-nueva-muy-secreta-77';

    private ?Provider $proveedor = null;

    private array $cola = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.authentik.base_url' => 'https://authentik.test',
            'services.authentik.password_token' => self::LLAVE,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Mockery::close();

        parent::tearDown();
    }

    private function remoto(string $sub, string $documento, int $authTime): UsuarioRemoto
    {
        $remoto = (new UsuarioRemoto)->map(['id' => $sub, 'preferred_username' => $documento, 'name' => 'X', 'email' => null]);
        $b64 = fn (array $a) => rtrim(strtr(base64_encode(json_encode($a)), '+/', '-_'), '=');
        $remoto->setAccessTokenResponseBody(['id_token' => $b64(['alg' => 'none']).'.'.$b64(['sub' => $sub, 'auth_time' => $authTime]).'.']);

        return $remoto;
    }

    private function authentikDevuelve(UsuarioRemoto $remoto): void
    {
        $this->cola[] = $remoto;

        if ($this->proveedor === null) {
            $this->proveedor = Mockery::mock(Provider::class);
            $this->proveedor->shouldReceive('user')->andReturnUsing(fn () => array_shift($this->cola));
            Socialite::shouldReceive('driver')->with('authentik')->andReturn($this->proveedor);
        }
    }

    private function fakeAuthentik(string $documento = '123456'): void
    {
        Http::fake([
            '*/api/v3/core/users/42/set_password/' => Http::response('', 204),
            '*/api/v3/core/users/42/' => Http::response(['username' => $documento]),
        ]);
    }

    /** Envío válido de la persona (cuenta 42, cédula 123456) con un ingreso reciente. */
    private function enviar(User $usuario, array $campos, ?int $authAt = null)
    {
        return $this->actingAs($usuario)
            ->withSession(['authentik_auth_at' => $authAt ?? now()->timestamp])
            ->from(route('perfil.contrasena'))
            ->put(route('perfil.contrasena.update'), $campos);
    }

    /** QA-01 (medio). Reautenticación: la identidad de Authentik con otro `sub` pero la misma cédula debe rechazarse, como en el ingreso. */
    public function test_qa_reautenticacion_con_otro_sub_y_la_misma_cedula_no_confirma(): void
    {
        $usuario = User::factory()->create(['documento' => '123456', 'authentik_sub' => 'sub-A', 'authentik_id' => '42']);
        $this->authentikDevuelve($this->remoto('sub-B', '123456', now()->timestamp));

        $this->actingAs($usuario)
            ->withSession(['authentik_reautenticar' => true])
            ->get(route('authentik.callback'))
            ->assertRedirect(route('perfil.edit'))
            ->assertSessionMissing('authentik_auth_at');
    }

    /** QA-02 (menor). La cédula escrita con puntos es la misma cédula y no debe ir en la contraseña (spec §4). */
    public function test_qa_la_cedula_escrita_con_puntos_no_puede_ir_en_la_contrasena(): void
    {
        $usuario = User::factory()->create(['documento' => '1017000111', 'authentik_id' => '42']);
        Http::fake();

        $clave = 'Clave-1.017.000.111';
        $this->enviar($usuario, ['password' => $clave, 'password_confirmation' => $clave])
            ->assertSessionHasErrors('password');

        Http::assertNothingSent();
    }

    /** QA-03 (menor). El ingreso de emergencia no debe heredar un «ingreso reciente» de Authentik de la sesión anterior. */
    public function test_qa_el_ingreso_de_emergencia_no_hereda_el_ingreso_reciente_de_authentik(): void
    {
        User::factory()->create(['documento' => '999888', 'es_superadmin' => true, 'activo' => true]);

        $this->withSession(['authentik_auth_at' => now()->timestamp])
            ->post('/ingresar', ['identificador' => '999888', 'password' => 'password'])
            ->assertRedirect();

        $this->assertNull(session('authentik_auth_at'));
    }

    /** QA-04 (borde de CA-12). Exactamente 10 minutos todavía cuenta como reciente; 10 min y 1 s no. */
    public function test_qa_ca12_diez_minutos_exactos_son_reciente_y_un_segundo_mas_no(): void
    {
        $usuario = User::factory()->create(['documento' => '123456', 'authentik_id' => '42']);
        $this->fakeAuthentik();
        Carbon::setTestNow(now());

        $this->enviar($usuario, ['password' => self::NUEVA, 'password_confirmation' => self::NUEVA], now()->subMinutes(10)->timestamp)
            ->assertRedirect(route('perfil.edit'));
        Http::assertSentCount(2);

        Http::fake();
        $this->enviar($usuario, ['password' => self::NUEVA, 'password_confirmation' => self::NUEVA], now()->subMinutes(10)->subSecond()->timestamp)
            ->assertRedirect(route('perfil.contrasena.verificar'));
        Http::assertNothingSent();
    }

    /** QA-05 (CA-04). La auditoría del cambio deja la IP y el navegador. */
    public function test_qa_ca04_la_auditoria_del_cambio_lleva_ip_y_navegador(): void
    {
        $usuario = User::factory()->create(['documento' => '123456', 'authentik_id' => '42']);
        $this->fakeAuthentik();

        $this->withServerVariables(['REMOTE_ADDR' => '10.1.2.3', 'HTTP_USER_AGENT' => 'QA-Navegador'])
            ->actingAs($usuario)
            ->withSession(['authentik_auth_at' => now()->timestamp])
            ->put(route('perfil.contrasena.update'), ['password' => self::NUEVA, 'password_confirmation' => self::NUEVA]);

        $registro = Auditoria::where('user_id', $usuario->id)->where('accion', 'contrasena.cambiada')->sole();
        $this->assertSame('10.1.2.3', $registro->ip);
        $this->assertSame('QA-Navegador', $registro->agente);
    }

    /** QA-06 (robustez). Un envío con la contraseña como arreglo no debe dar error de servidor ni llegar a Authentik. */
    public function test_qa_una_contrasena_enviada_como_arreglo_no_da_error_ni_llega_a_authentik(): void
    {
        $usuario = User::factory()->create(['documento' => '123456', 'authentik_id' => '42']);
        Http::fake();

        $this->enviar($usuario, ['password' => ['a', 'b'], 'password_confirmation' => ['a', 'b']])
            ->assertSessionHasErrors('password');

        Http::assertNothingSent();
    }

    /** QA-07 (menor). El texto de la reautenticación de otra persona debe ser el de la spec (§2). */
    public function test_qa_el_texto_de_otra_persona_en_la_reautenticacion_es_el_de_la_spec(): void
    {
        $usuario = User::factory()->create(['documento' => '123456', 'authentik_sub' => 'sub-A', 'authentik_id' => '42']);
        $this->authentikDevuelve($this->remoto('sub-C', '999999', now()->timestamp));

        $this->actingAs($usuario)
            ->withSession(['authentik_reautenticar' => true])
            ->get(route('authentik.callback'))
            ->assertSessionHas('error', 'No pudimos confirmar tu cuenta del Comité. Comunícate con tu coordinación.');

        $this->assertSame(1, RateLimiter::attempts("contrasena:{$usuario->id}"));
    }
}
