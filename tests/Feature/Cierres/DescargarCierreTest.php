<?php

namespace Tests\Feature\Cierres;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Models\Auditoria;
use App\Models\Cierre;
use App\Models\Componente;
use App\Models\Sede;
use App\Services\CierresDePeriodo;
use App\Services\ContextoDependencia;
use Carbon\Carbon;
use Database\Factories\CierreFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\IngresosEgresos\PreparaEstadias;
use Tests\TestCase;

/** DOC-30 (CIE-04): descargar el archivo guardado de un cierre. */
class DescargarCierreTest extends TestCase
{
    use PreparaEstadias, RefreshDatabase;

    private Cierre $cierre;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEstadias();
        Storage::fake(config('repositorio.disco'));
        Carbon::setTestNow(Carbon::parse('2027-01-10 15:00', 'America/Bogota'));
        $this->cierre = Cierre::factory()->en($this->sede)->create();
    }

    private function descargar(Cierre $cierre)
    {
        return $this->get(route('ingresos-egresos.cierres.descargar', $cierre->id));
    }

    private function bytes($respuesta): string
    {
        return $respuesta->streamedContent();
    }

    public function test_doc30_ca03_la_descarga_es_el_archivo_guardado_byte_a_byte(): void
    {
        $coordinacion = $this->como($this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->basica));

        $r = $this->descargar($this->cierre)->assertOk();
        $this->assertSame(CierreFactory::BYTES, $this->bytes($r));
        $this->assertStringContainsString('Cierre%202026-12%20San%20Crist%C3%B3bal%20v1.xlsx', $r->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
        $this->assertSame('nosniff', $r->headers->get('X-Content-Type-Options'));

        // Cambia la persona y la sede: el archivo no.
        $this->persona->update(['nombre' => 'Otro Nombre', 'documento' => '99999999']);
        $this->sede->update(['nombre' => 'Sede Renombrada']);
        $r = $this->descargar($this->cierre)->assertOk();
        $this->assertSame(CierreFactory::BYTES, $this->bytes($r));
        $this->assertStringContainsString('Sede Renombrada', $r->headers->get('Content-Disposition'));

        // Tras reabrir, una estadía en el mes: sigue igual.
        app(CierresDePeriodo::class)->reabrir($this->cierre->id, 'Faltaba un ingreso');
        $this->ingresar();
        $this->assertSame(CierreFactory::BYTES, $this->bytes($this->descargar($this->cierre)->assertOk()));
        $this->assertSame($coordinacion->id, auth()->id());
    }

    public function test_doc30_ca21_otro_componente_y_otra_dependencia_no_encontrado_y_sin_modulo_403(): void
    {
        // Sin contexto (como la consola), para poder crear en cualquier componente y dependencia.
        app(ContextoDependencia::class)->establecer(null);
        $otroComponente = Cierre::factory()->en(Sede::factory()->en($this->estabilizacion)->create())->create();
        $deOtra = Cierre::factory()->create();
        $sin = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Sin módulo', 'slug' => 'sin-modulo', 'modulos' => ['usuarios_hc']]);
        $deSin = Cierre::factory()->en(Sede::factory()->en($sin)->create())->create();

        $this->como($this->usuarioCon(RolDependencia::Administracion, $this->dependencia, $this->basica));
        $this->descargar($otroComponente)->assertNotFound();
        $this->descargar($deOtra)->assertNotFound();

        $this->como($this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $sin), $sin);
        $this->withSession(['componente_id' => $sin->id])->get(route('ingresos-egresos.cierres.descargar', $deSin->id))->assertForbidden();
    }

    public function test_doc30_ca21_si_el_archivo_falta_es_404_y_no_audita(): void
    {
        $this->como($this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica));
        Storage::disk(config('repositorio.disco'))->delete($this->cierre->ruta);

        $this->descargar($this->cierre)->assertNotFound();
        $this->assertSame(0, Auditoria::withoutGlobalScopes()->where('accion', AccionAuditoria::CierreDescargado->value)->count());
    }

    public function test_doc30_ca22_el_archivo_solo_sale_por_la_descarga_con_permiso(): void
    {
        // Sin sesión no sale.
        auth()->logout();
        $this->descargar($this->cierre)->assertRedirect();

        // La única dirección con {cierre} es la descarga, y solo por GET.
        $rutas = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_contains($r->uri(), '{cierre}'));
        $this->assertCount(1, $rutas);
        $this->assertSame(['GET', 'HEAD'], $rutas->first()->methods());
        $this->assertSame('ingresos-egresos.cierres.descargar', $rutas->first()->getName());

        // Ni por el disco ni por una dirección pública.
        $this->como($this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica));
        $this->assertContains($this->get('/storage/'.$this->cierre->ruta)->status(), [403, 404]);
        $this->assertContains($this->get('/'.$this->cierre->ruta)->status(), [403, 404]);
    }

    public function test_doc30_ca23_cada_descarga_queda_en_la_auditoria(): void
    {
        $lectura = $this->como($this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica));

        $this->descargar($this->cierre)->assertOk();
        $this->descargar($this->cierre)->assertOk();

        $filas = Auditoria::withoutGlobalScopes()->where('accion', AccionAuditoria::CierreDescargado->value)->get();
        $this->assertCount(2, $filas);
        $fila = $filas->first();
        $this->assertSame($lectura->id, $fila->user_id);
        $this->assertSame($this->cierre->id, (int) $fila->auditable_id);
        $this->assertSame($this->basica->id, (int) $fila->componente_id);
        $this->assertEquals(['sede' => 'San Cristóbal', 'mes' => '2026-12', 'version' => 1], $fila->datos);
    }
}
