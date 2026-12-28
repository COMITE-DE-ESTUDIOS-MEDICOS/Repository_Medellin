<?php

namespace Tests\Feature\Aws;

use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * DOC-39 (CA-48): detrás del balanceador se ve la IP de quien visita y el https, pero solo si la
 * petición llega desde la red de `PROXIES_CONFIABLES`.
 */
class ProxiesTest extends TestCase
{
    use RefreshDatabase;

    private const RED = '10.20.0.0/16';

    private const BALANCEADOR = '10.20.1.5';

    private const VISITANTE = '203.0.113.7';

    protected function setUp(): void
    {
        parent::setUp();

        Route::get('_prueba/proxy', fn (Request $peticion) => [
            'ip' => $peticion->ip(),
            'https' => $peticion->isSecure(),
            'url' => $peticion->url(),
            'firmada' => URL::signedRoute('prueba.firmada'),
        ]);
        Route::get('_prueba/firmada', fn () => 'ok')->middleware('signed')->name('prueba.firmada');
        Route::getRoutes()->refreshNameLookups();
    }

    /** El arranque de la aplicación con esa red puesta. */
    private function arrancarCon(string $red): void
    {
        config(['repositorio.proxies_confiables' => $red]);

        (new AppServiceProvider($this->app))->boot();
    }

    /** Una visita que entra por $desde con los encabezados que pondría un balanceador. */
    private function visita(string $desde, array $encabezados = []): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $desde])->get('http://localhost/_prueba/proxy', $encabezados + [
            'X-Forwarded-For' => self::VISITANTE,
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Port' => '443',
        ]);
    }

    public function test_ca48_la_red_sale_de_la_variable_y_por_defecto_esta_vacia(): void
    {
        $leer = fn () => (require config_path('repositorio.php'))['proxies_confiables'];
        $antes = $_SERVER['PROXIES_CONFIABLES'] ?? null;

        try {
            unset($_SERVER['PROXIES_CONFIABLES']);
            $this->assertSame('', $leer());

            $_SERVER['PROXIES_CONFIABLES'] = self::RED;
            $this->assertSame(self::RED, $leer());
        } finally {
            unset($_SERVER['PROXIES_CONFIABLES']);

            if ($antes !== null) {
                $_SERVER['PROXIES_CONFIABLES'] = $antes;
            }
        }
    }

    public function test_ca48_desde_la_red_del_balanceador_se_ven_https_y_la_ip_real(): void
    {
        $this->arrancarCon(self::RED);

        $respuesta = $this->visita(self::BALANCEADOR)->assertJson([
            'ip' => self::VISITANTE,
            'https' => true,
            'url' => 'https://localhost/_prueba/proxy',
        ]);

        $firmada = $respuesta->json('firmada');
        $this->assertStringStartsWith('https://localhost/', $firmada);

        // Y el enlace firmado abre cuando vuelve por el mismo camino.
        $this->get(str_replace('https://', 'http://', $firmada), ['X-Forwarded-Proto' => 'https', 'X-Forwarded-Port' => '443'])
            ->assertOk();
    }

    public function test_ca48_no_se_cree_la_ip_que_el_visitante_escribio_ni_otro_dominio(): void
    {
        $this->arrancarCon(self::RED);

        // El balanceador añade la IP que él vio al final de lo que ya venía escrito.
        $this->visita(self::BALANCEADOR, [
            'X-Forwarded-For' => '198.51.100.99, '.self::VISITANTE,
            'X-Forwarded-Host' => 'otro.example.com',
        ])->assertJson(['ip' => self::VISITANTE, 'url' => 'https://localhost/_prueba/proxy']);
    }

    public function test_ca48_desde_la_red_del_balanceador_se_respeta_el_puerto(): void
    {
        $this->arrancarCon(self::RED);

        $respuesta = $this->visita(self::BALANCEADOR, ['X-Forwarded-Port' => '8443'])
            ->assertJson(['url' => 'https://localhost:8443/_prueba/proxy']);

        $this->assertStringStartsWith('https://localhost:8443/', $respuesta->json('firmada'));
    }

    public function test_ca48_desde_fuera_de_la_red_los_encabezados_se_ignoran(): void
    {
        $this->arrancarCon(self::RED);

        $this->visita('192.0.2.10')->assertJson(['ip' => '192.0.2.10', 'https' => false]);
    }

    public function test_ca48_sin_red_puesta_no_se_confia_en_nadie(): void
    {
        $this->arrancarCon('');

        $this->visita(self::BALANCEADOR)->assertJson(['ip' => self::BALANCEADOR, 'https' => false]);
    }

    public function test_ca48_el_limite_de_la_via_publica_cuenta_por_la_ip_real(): void
    {
        $this->arrancarCon(self::RED);

        $consultar = fn (string $ip) => $this->withServerVariables(['REMOTE_ADDR' => self::BALANCEADOR])
            ->post('t/no-existe/cedula', ['cedula' => '123'], ['X-Forwarded-For' => $ip]);

        for ($i = 0; $i < 20; $i++) {
            $this->assertNotSame(429, $consultar(self::VISITANTE)->status());
        }

        $consultar(self::VISITANTE)->assertTooManyRequests();

        // Otra persona, por el mismo balanceador, no paga el cupo de la primera.
        $this->assertNotSame(429, $consultar('203.0.113.8')->status());
    }
}
