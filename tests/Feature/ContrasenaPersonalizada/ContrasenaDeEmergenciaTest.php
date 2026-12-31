<?php

namespace Tests\Feature\ContrasenaPersonalizada;

use App\Enums\AccionAuditoria;
use App\Models\Auditoria;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/** DOC-35, PWD-07: contraseña de emergencia del superadministrador (CA-19 a CA-24). */
class ContrasenaDeEmergenciaTest extends TestCase
{
    use RefreshDatabase;

    private const NUEVA = 'Emergencia-nueva-2026';

    private function superadmin(): User
    {
        return User::factory()->create(['es_superadmin' => true, 'documento' => '900100200']);
    }

    private function datos(array $cambios = []): array
    {
        return $cambios + ['current_password' => 'password', 'password' => self::NUEVA, 'password_confirmation' => self::NUEVA];
    }

    public function test_doc35_ca19_quien_no_es_superadministrador_no_cambia_la_contrasena_de_emergencia(): void
    {
        $editor = User::factory()->create(['es_superadmin' => false]);

        $this->actingAs($editor)->put(route('perfil.password'), $this->datos())
            ->assertForbidden()
            ->assertSee('No tienes permiso');

        $this->assertTrue(Hash::check('password', $editor->fresh()->password));
    }

    public function test_doc35_ca20_la_contrasena_de_emergencia_exige_doce_confirmacion_distinta_y_la_actual(): void
    {
        $super = $this->superadmin();
        $casos = [
            'password' => [['password' => 'Corta-11-ch', 'password_confirmation' => 'Corta-11-ch'], 'al menos 12'],
            'password ' => [['password_confirmation' => 'Otra-distinta-123'], 'no coinciden'],
            'password  ' => [['password' => 'password', 'password_confirmation' => 'password'], 'al menos 12'],
            'current_password' => [['current_password' => 'equivocada'], 'actual no es correcta'],
        ];
        foreach ($casos as $campo => [$cambios, $texto]) {
            $this->actingAs($super)->from(route('perfil.edit'))->put(route('perfil.password'), $this->datos($cambios))
                ->assertSessionHasErrors(trim($campo));
            $this->assertStringContainsString($texto, collect(session('errors')->all())->implode(' '));
        }

        // Igual a la actual (de 12 o más caracteres).
        $super->forceFill(['password' => Hash::make('Misma-de-emergencia')])->save();
        $this->actingAs($super)->put(route('perfil.password'), $this->datos([
            'current_password' => 'Misma-de-emergencia', 'password' => 'Misma-de-emergencia', 'password_confirmation' => 'Misma-de-emergencia',
        ]))->assertSessionHasErrors('password');
        $this->assertStringContainsString('igual a la actual', session('errors')->first('password'));

        $this->assertTrue(Hash::check('Misma-de-emergencia', $super->fresh()->password));
    }

    public function test_doc35_ca21_tras_cinco_fallos_el_sexto_cambio_de_emergencia_se_rechaza(): void
    {
        $super = $this->superadmin();
        RateLimiter::clear("contrasena-emergencia:{$super->id}");

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($super)->put(route('perfil.password'), $this->datos(['current_password' => 'mala']))
                ->assertSessionHasErrors('current_password');
        }

        $this->actingAs($super)->put(route('perfil.password'), $this->datos())
            ->assertSessionHasErrors('password');
        $this->assertStringContainsString('Demasiados intentos', session('errors')->first('password'));
        $this->assertTrue(Hash::check('password', $super->fresh()->password));
    }

    public function test_doc35_ca22_el_cambio_de_emergencia_sirve_para_entrar_y_se_audita_sin_la_contrasena(): void
    {
        Http::fake();
        Log::spy();
        $super = $this->superadmin();

        $this->actingAs($super)->put(route('perfil.password'), $this->datos(), ['User-Agent' => 'NavegadorPrueba'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('exito', 'Tu contraseña de emergencia quedó cambiada.');

        Http::assertNothingSent();

        $auditoria = Auditoria::where('accion', AccionAuditoria::ContrasenaEmergenciaCambiada->value)->sole();
        $this->assertNotNull($auditoria->ip);
        $this->assertNotNull($auditoria->agente);
        $this->assertNull($auditoria->datos);
        $volcado = json_encode(DB::table('auditorias')->get());
        $this->assertStringNotContainsString(self::NUEVA, $volcado);
        $this->assertStringNotContainsString($super->fresh()->password, $volcado);
        Log::shouldNotHaveReceived('info', [\Mockery::on(fn ($m) => str_contains((string) $m, self::NUEVA))]);

        $this->post(route('logout'));
        $this->post(route('login'), ['identificador' => '900100200', 'password' => 'password']);
        $this->assertGuest();
        $this->post(route('login'), ['identificador' => '900100200', 'password' => self::NUEVA]);
        $this->assertAuthenticatedAs($super);
    }

    public function test_doc35_ca23_el_cambio_de_emergencia_cierra_las_demas_sesiones(): void
    {
        $super = $this->superadmin();
        $otro = User::factory()->create();
        $remember = $super->remember_token;
        $fila = fn (string $id, int $usuario) => ['id' => $id, 'user_id' => $usuario, 'ip_address' => '127.0.0.1', 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()];
        DB::table('sessions')->insert([$fila('otra-sesion-del-super', $super->id), $fila('sesion-de-otro', $otro->id)]);

        $this->actingAs($super)->put(route('perfil.password'), $this->datos())->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('sessions', ['id' => 'otra-sesion-del-super']);
        $this->assertDatabaseHas('sessions', ['id' => 'sesion-de-otro']);
        $this->assertNotSame($remember, $super->fresh()->remember_token);
        $this->get(route('perfil.edit'))->assertOk();
    }

    public function test_doc35_ca24_el_formulario_de_emergencia_solo_cambia_la_propia(): void
    {
        $super = $this->superadmin();
        $otro = User::factory()->create(['es_superadmin' => true]);

        $this->actingAs($super)->put(route('perfil.password'), $this->datos(['user_id' => $otro->id, 'id' => $otro->id]))
            ->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check(self::NUEVA, $super->fresh()->password));
        $this->assertTrue(Hash::check('password', $otro->fresh()->password));
    }
}
