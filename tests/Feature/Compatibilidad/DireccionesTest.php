<?php

namespace Tests\Feature\Compatibilidad;

use App\Enums\RolDependencia;
use App\Models\Carpeta;
use App\Models\CasoCctv;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Derivacion;
use App\Models\Documento;
use App\Models\EnlaceCarga;
use App\Models\EnlaceTurno;
use App\Models\Estadia;
use App\Models\User;
use App\Models\UsuarioHc;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * DOC-39 (CA-07, CA-35): las direcciones mal escritas dan «No encontrado» y las válidas no cambian.
 * MariaDB y SQLite callan casi siempre donde PostgreSQL da error; por eso también se comprueba que el
 * valor mal escrito no llegue a ninguna consulta, y así la prueba falla sin su arreglo en los tres motores.
 */
class DireccionesTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    private Componente $componente;

    private User $admin;

    /** @var list<mixed> los valores que llegaron a la base */
    private array $enConsultas = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->dependencia = Dependencia::factory()->create();
        $this->componente = Componente::factory()->create(['dependencia_id' => $this->dependencia->id]);
        $this->admin = $this->usuarioCon(RolDependencia::Administracion, $this->dependencia);

        DB::listen(function ($consulta) {
            array_push($this->enConsultas, ...array_values($consulta->bindings));
        });
    }

    public function test_ca07_una_direccion_mal_escrita_da_no_encontrado(): void
    {
        $persona = Colaborador::factory()->en($this->componente)->create();
        $caso = $this->derivacion();
        $uuid = (string) Str::uuid();
        $grande = '9999999999999999999999';

        // Un número seguido de letras (o con decimales) de un registro que sí existe: MariaDB lo abriría.
        $malas = [
            ['get', '/admin/turnos/colaboradores/%s', "{$persona->id}abc"],
            ['get', '/admin/turnos/colaboradores/%s', "{$persona->id}.0"],
            ['patch', '/admin/turnos/colaboradores/%s/estado', "{$persona->id}abc"],
            ['get', '/admin/turnos/derivaciones/%s', "{$caso->id}abc"],
            ['get', '/admin/turnos/colaboradores/%s', 'abc'],
            ['get', '/admin/turnos/colaboradores/%s', '-1'],
            ['get', '/admin/turnos/colaboradores/%s', '9223372036854775808'], // uno más que el bigint más grande
            ['get', '/admin/turnos/colaboradores/%s', $grande],
            ['get', '/admin/turnos/derivaciones/%s', 'carga-masiva'],
            ['get', '/admin/turnos/cctv/%s', 'persona'],
            ['get', '/admin/turnos/cctv/%s', $grande],
            ['get', '/ingresos-egresos/estadias/%s', $grande],
            ['get', '/usuarios-hc/%s', $grande],
            ['put', '/componente/%s', $grande],
            ['get', '/documentos/%s', 'abc'],
            ['get', '/documentos/%s', substr($uuid, 0, 20)],
            ['get', '/carpetas/%s/editar', 'xx'],
            ['patch', '/carpetas/%s/inactivar', '123'],
            ['patch', '/notificaciones/%s', 'no-es-uuid'],
            ['get', '/documentos?carpeta=%s', 'xx-mal'],
        ];

        foreach ($malas as [$metodo, $patron, $valor]) {
            $this->assertNoEncontradoSinConsultar($metodo, sprintf($patron, $valor), $valor);
        }

        // Los formularios que solo sugieren la carpeta se abren sin ella, como hoy.
        foreach (['/carpetas/nueva', '/documentos/nuevo', '/admin/enlaces/nuevo'] as $url) {
            $this->enConsultas = [];
            $this->actingAs($this->admin)->get("{$url}?carpeta=xx-mal")->assertOk();
            $this->assertNotContains('xx-mal', $this->enConsultas, $url);
        }

        // El parámetro escrito como lista tampoco es un error del servidor.
        $this->actingAs($this->admin)->get('/documentos?carpeta[]=x')->assertNotFound();
        foreach (['/carpetas/nueva?carpeta[]=x', '/documentos/nuevo?carpeta[]=x', '/admin/enlaces/nuevo?carpeta[]=x', '/documentos?q[]=x'] as $url) {
            $this->assertSame(200, $this->actingAs($this->admin)->get($url)->status(), $url);
        }

        $this->assertTrue((bool) Colaborador::withoutGlobalScopes()->find($persona->id)->activo);

        // El bigint más grande sigue siendo válido: se busca (y no está). Con ceros delante, igual que hoy.
        $this->enConsultas = [];
        $this->actingAs($this->admin)->get('/admin/turnos/colaboradores/9223372036854775807')->assertNotFound();
        $this->assertContains('9223372036854775807', $this->enConsultas);
        $this->actingAs($this->admin)->get("/admin/turnos/colaboradores/00{$persona->id}")->assertOk();
    }

    public function test_ca35_las_direcciones_validas_no_cambian(): void
    {
        // El archivo de una derivación pedido con un código mal escrito, aun con la firma buena.
        $mal = URL::temporarySignedRoute('derivaciones.archivo', now()->addDay(), ['documento' => 'codigo-mal']);
        $this->enConsultas = [];
        $this->get($mal)->assertNotFound();
        $this->assertNotContains('codigo-mal', $this->enConsultas);

        // Con un código bien escrito se sigue buscando.
        $uuid = (string) Str::uuid();
        $this->enConsultas = [];
        $this->get(URL::temporarySignedRoute('derivaciones.archivo', now()->addDay(), ['documento' => $uuid]))->assertNotFound();
        $this->assertContains($uuid, $this->enConsultas);

        // Vía pública: tokens, no ids. Las direcciones de los QR impresos.
        foreach (['t' => 'turno', 'd' => 'derivacion', 's' => 'supervision', 'c' => 'seguridad_cctv'] as $via => $tipo) {
            $token = str_repeat($via, 48);
            EnlaceTurno::factory()->de($this->componente)->conToken($token)->create(['tipo' => $tipo]);
            $this->assertSame(200, $this->get("/{$via}/{$token}")->status(), "/{$via}/{token}");
        }

        $carga = str_repeat('e', 48);
        EnlaceCarga::factory()->conToken($carga)->create(['dependencia_id' => $this->dependencia->id]);
        $this->get("/enviar/{$carga}")->assertOk();

        $persona = Colaborador::factory()->en($this->componente)->create();
        $caso = $this->derivacion();
        $cctv = CasoCctv::factory()->de($this->componente)->create();
        $carpeta = Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id]);
        $documento = Documento::factory()->create(['dependencia_id' => $this->dependencia->id]);
        $ficha = UsuarioHc::factory()->en($this->componente)->create();
        $estadia = Estadia::factory()->en($this->componente)->create(['usuario_hc_id' => $ficha->id]);
        $enlace = EnlaceTurno::withoutGlobalScopes()->firstOrFail();

        $validas = [
            "/documentos/{$documento->uuid}",
            "/documentos/{$documento->uuid}/editar",
            "/carpetas/{$carpeta->uuid}/editar",
            "/documentos?carpeta={$carpeta->uuid}",
            "/documentos/nuevo?carpeta={$carpeta->uuid}",
            "/carpetas/nueva?carpeta={$carpeta->uuid}",
            "/admin/enlaces/nuevo?carpeta={$carpeta->uuid}",
            "/admin/turnos/colaboradores/{$persona->id}",
            "/admin/turnos/derivaciones/{$caso->id}",
            "/admin/turnos/cctv/{$cctv->id}",
            "/admin/turnos/enlaces/{$enlace->id}",
            "/admin/usuarios/{$this->admin->id}/editar",
            "/usuarios-hc/{$ficha->id}",
            "/ingresos-egresos/estadias/{$estadia->id}",
        ];

        foreach ($validas as $url) {
            $this->assertSame(200, $this->actingAs($this->admin)->get($url)->status(), $url);
        }

        // La carpeta de la dirección sí se usa, no solo se abre la página.
        $this->assertSame($carpeta->id, $this->actingAs($this->admin)->get("/documentos?carpeta={$carpeta->uuid}")->viewData('carpetaActual')->id);
        foreach (['/documentos/nuevo', '/carpetas/nueva'] as $url) {
            $this->assertSame($carpeta->id, $this->actingAs($this->admin)->get("{$url}?carpeta={$carpeta->uuid}")->viewData('carpetaActual')->id, $url);
        }
        $this->assertSame($carpeta->id, $this->actingAs($this->admin)->get("/admin/enlaces/nuevo?carpeta={$carpeta->uuid}")->viewData('carpetaPorDefecto'));
    }

    private function assertNoEncontradoSinConsultar(string $metodo, string $url, string $valor): void
    {
        $this->enConsultas = [];

        $this->assertSame(404, $this->actingAs($this->admin)->{$metodo}($url)->status(), strtoupper($metodo).' '.$url);
        $this->assertNotContains($valor, $this->enConsultas, "{$url}: el valor llegó a la base.");
    }

    private function derivacion(): Derivacion
    {
        return Derivacion::withoutGlobalScopes()->create([
            'dependencia_id' => $this->dependencia->id, 'componente_id' => $this->componente->id, 'numero' => 1,
            'creado_por' => $this->admin->id, 'remitente' => 'alcaldia', 'entidad' => 'Alcaldía',
            'descripcion' => 'Traslado.', 'ubicacion' => 'Parque de Castilla', 'estado' => Derivacion::PENDIENTE,
            'fecha_requerimiento' => now()->toDateString(), 'hora_requerimiento' => '10:00',
        ]);
    }
}
