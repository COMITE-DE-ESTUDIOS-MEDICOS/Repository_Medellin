<?php

namespace Tests\Feature\ContrasenaPersonalizada;

use App\Enums\ResultadoCambio;
use App\Models\User;
use App\Services\AuthentikContrasena;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/** DOC-35, PWD-03: el servicio que cambia la contraseña en Authentik (CA-06, CA-08, CA-09, CA-10). */
class AuthentikContrasenaTest extends TestCase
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
            'services.authentik.api_token' => 'llave-aprovisionar',
            'services.authentik.password_token' => self::LLAVE,
        ]);

        $this->usuario = User::factory()->create(['documento' => '123456', 'authentik_id' => '42']);
    }

    private function fake(array $cuenta, $set): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory); // cada escenario parte de cero
        Http::fake([
            '*/api/v3/core/users/42/set_password/' => $set,
            '*/api/v3/core/users/42/' => $cuenta === [] ? Http::response([], 404) : Http::response($cuenta),
        ]);
    }

    private function cambiar(): ResultadoCambio
    {
        return app(AuthentikContrasena::class)->cambiar($this->usuario, self::NUEVA);
    }

    private function seEnvioSetPassword(): bool
    {
        return Http::recorded(fn (Request $r) => str_contains($r->url(), 'set_password'))->isNotEmpty();
    }

    public function test_doc35_cambio_valido_usa_la_llave_de_cambio_sobre_el_pk_propio(): void
    {
        $this->fake(['username' => '123456'], Http::response('', 204));

        $this->assertSame(ResultadoCambio::Ok, $this->cambiar());

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && $r->url() === 'https://authentik.test/api/v3/core/users/42/set_password/'
            && $r->hasHeader('Authorization', 'Bearer '.self::LLAVE)
            && $r['password'] === self::NUEVA);
    }

    public function test_doc35_ca06_si_el_usuario_en_authentik_no_es_la_cedula_no_se_cambia(): void
    {
        $this->fake(['username' => '999999'], Http::response('', 204));

        $r = $this->cambiar();

        $this->assertSame(ResultadoCambio::Identidad, $r);
        $this->assertSame('No pudimos confirmar tu cuenta del Comité. Comunícate con tu coordinación.', $r->mensaje());
        $this->assertTrue($r->cuentaComoFallo());
        $this->assertFalse($this->seEnvioSetPassword());
    }

    public function test_doc35_ca08_un_rechazo_por_politica_se_muestra_en_espanol_sin_el_texto_de_authentik(): void
    {
        $servicio = app(AuthentikContrasena::class);

        // Cuerpo desconocido: el genérico, nunca el texto de Authentik.
        $this->fake(['username' => '123456'], Http::response(['password' => ['ZZ texto interno raro']], 400));
        $r = $servicio->cambiar($this->usuario, self::NUEVA);
        $this->assertSame(ResultadoCambio::Rechazada, $r);
        $this->assertTrue($r->cuentaComoFallo());
        $this->assertSame('Tu cuenta del Comité no aceptó esa contraseña. Prueba con otra más larga.', $servicio->mensaje($r));
        $this->assertStringNotContainsString('ZZ', $servicio->mensaje($r));

        // Cuerpo conocido: la frase en español.
        $this->fake(['username' => '123456'], Http::response(['password' => ['This password has been used before.']], 400));
        $r = $servicio->cambiar($this->usuario, self::NUEVA);
        $this->assertSame(ResultadoCambio::Rechazada, $r);
        $this->assertStringContainsString('ya la usaste antes', $servicio->mensaje($r));
        $this->assertStringNotContainsString('used before', $servicio->mensaje($r));
    }

    public static function fallos(): array
    {
        return [[401], [403], [404], [500], ['conexion']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('fallos')]
    public function test_doc35_ca09_si_authentik_falla_todo_queda_igual(int|string $caso): void
    {
        $respuesta = $caso === 'conexion' ? fn () => throw new ConnectionException('sin red') : Http::response('error', $caso);

        // Falla en la segunda llamada: sin red ahí no se sabe si cambió (v1.1).
        $this->fake(['username' => '123456'], $respuesta);
        $esperado = $caso === 'conexion' ? ResultadoCambio::SinConfirmar : ResultadoCambio::Fallo;
        $this->assertSame($esperado, $this->cambiar());
        $this->assertFalse($esperado->cuentaComoFallo());

        // ...y en la primera.
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['*' => $respuesta]);
        $r = $this->cambiar();
        $this->assertSame(ResultadoCambio::Fallo, $r);
        $this->assertFalse($r->cuentaComoFallo());
        $this->assertStringContainsString('Tu contraseña sigue siendo la misma', $r->mensaje());
        $this->assertFalse($this->seEnvioSetPassword());
    }

    public function test_doc35_ca09_sin_llave_sin_cuenta_ligada_o_contrasena_vacia_no_se_llama_a_authentik(): void
    {
        Http::fake();
        $servicio = app(AuthentikContrasena::class);

        $this->assertSame(ResultadoCambio::Fallo, $servicio->cambiar($this->usuario, ''));
        $this->assertSame(ResultadoCambio::Fallo, $servicio->cambiar($this->usuario, '   '));

        $this->usuario->authentik_id = null;
        $this->assertStringContainsString('no está ligada', $servicio->motivoNoDisponible($this->usuario));
        $this->assertSame(ResultadoCambio::Fallo, $servicio->cambiar($this->usuario, self::NUEVA));

        config(['services.authentik.password_token' => null]);
        $this->usuario->authentik_id = '42';
        $this->assertStringContainsString('no está disponible en este servidor', $servicio->motivoNoDisponible($this->usuario));
        $this->assertSame(ResultadoCambio::Fallo, $servicio->cambiar($this->usuario, self::NUEVA));

        Http::assertNothingSent();
    }

    public function test_doc35_ca10_la_llave_y_la_contrasena_no_aparecen_en_ningun_lado(): void
    {
        $casos = [
            [['username' => '123456'], Http::response('', 204)],
            [['username' => '123456'], Http::response('rebota '.self::NUEVA.' '.self::LLAVE, 400)],
            [['username' => '123456'], Http::response('rebota '.self::NUEVA.' '.self::LLAVE, 403)],
            [['username' => '123456'], fn () => throw new ConnectionException('cURL error '.self::LLAVE.' '.self::NUEVA)],
            [['username' => '999'], Http::response('', 204)],
        ];

        $registrado = [];
        Log::swap($log = \Mockery::mock(\Illuminate\Log\LogManager::class));
        $log->shouldReceive('warning')->andReturnUsing(function (...$args) use (&$registrado) {
            $registrado[] = json_encode($args);
        });

        foreach ($casos as [$cuenta, $set]) {
            $this->fake($cuenta, $set);
            $r = $this->cambiar();
            $this->assertStringNotContainsString(self::NUEVA, app(AuthentikContrasena::class)->mensaje($r));
            $this->assertStringNotContainsString(self::LLAVE, app(AuthentikContrasena::class)->mensaje($r));
        }

        $this->assertNotEmpty($registrado);
        foreach ($registrado as $linea) {
            $this->assertStringNotContainsString(self::NUEVA, $linea);
            $this->assertStringNotContainsString(self::LLAVE, $linea);
        }
        $this->assertStringContainsString('HTTP 403', implode($registrado));
        $this->assertStringContainsString('sin respuesta', implode($registrado));
    }
}
