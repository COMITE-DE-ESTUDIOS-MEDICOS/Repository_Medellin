<?php

namespace Tests\Feature\DocumentosPorComponente;

use App\Enums\RolDependencia;
use App\Models\Carpeta;
use App\Models\CasoCctv;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Derivacion;
use App\Models\Documento;
use App\Models\EnlaceTurno;
use App\Models\Marcacion;
use App\Models\Nodo;
use App\Models\PuntoCritico;
use App\Models\Supervision;
use App\Models\TipoTurno;
use App\Services\ContextoDependencia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** QA CLI-23: por la RUTA HTTP REAL (vía pública, sin sesión), con dos componentes con Documentos. */
class Cli23RutaHttpQaTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    private Componente $calle;

    private Componente $basica;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('repositorio.disco'));
        Carbon::setTestNow(Carbon::today()->setTime(11, 0));
        $this->dependencia = Dependencia::factory()->create();
        $this->calle = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $this->basica = Componente::factory()->create([
            'dependencia_id' => $this->dependencia->id, 'nombre' => 'Básica', 'slug' => 'basica',
            'config' => ['cargos' => ['Educador'], 'cargos_supervision' => ['Educador']],
        ]);
    }

    private function persona(string $doc, string $cargo = 'Educador'): Colaborador
    {
        $nodo = Nodo::factory()->create(['componente_id' => $this->basica->id]);
        $p = Colaborador::factory()->en($this->basica, $nodo)->create(['documento' => $doc, 'nombre' => 'Persona '.$doc, 'cargo' => $cargo]);
        Marcacion::factory()->de($p)->create(['marcada_at' => now()->subHours(2)]);

        return $p;
    }

    private function enlace(string $tipo): string
    {
        $t = EnlaceTurno::generarToken();
        EnlaceTurno::factory()->de($this->basica)->conToken($t)->create(['tipo' => $tipo]);

        return $t;
    }

    private function verifica(int $documentoId, string $carpeta): void
    {
        $d = Documento::withoutGlobalScopes()->findOrFail($documentoId);
        $this->assertSame($this->basica->id, $d->componente_id);
        $c = Carpeta::withoutGlobalScopes()->findOrFail($d->carpeta_id);
        $this->assertSame($carpeta.' · Básica', $c->nombre);
        $this->assertSame($this->basica->id, $c->componente_id);
        $ctx = app(ContextoDependencia::class);
        $ctx->establecer($this->dependencia);
        $ctx->establecerComponente($this->basica);
        $this->assertNotNull(Documento::find($d->id));
        $ctx->establecerComponente($this->calle);
        $this->assertNull(Documento::find($d->id));
    }

    public function test_cli23_derivacion_publica_de_basica_por_ruta_http(): void
    {
        $this->persona('1017000111');
        $token = $this->enlace('derivacion');
        $caso = Derivacion::create([
            'dependencia_id' => $this->dependencia->id, 'componente_id' => $this->basica->id, 'numero' => 1,
            'remitente' => 'alcaldia', 'entidad' => 'Alcaldía', 'descripcion' => 'Requiere traslado.', 'ubicacion' => 'Parque',
            'comuna' => 3, 'estado' => Derivacion::PENDIENTE, 'fecha_requerimiento' => now()->toDateString(), 'hora_requerimiento' => '10:00',
        ]);

        $r = $this->post(route('derivacion.atender', ['token' => $token]), [
            'cedula' => '1017000111', 'numero' => '1', 'nodo_id' => Nodo::first()->id,
            'gestion_realizada' => str_repeat('Se gestionó el traslado con la entidad. ', 3), 'cumplio_requerimiento' => '1',
            'evidencia1' => $this->archivoJpg('uno.jpg'), 'evidencia2' => $this->archivoJpg('dos.jpg'), 'evidencia3' => $this->archivoJpg('tres.jpg'),
        ]);
        $r->assertSessionHasNoErrors();
        $this->assertNotNull($caso->fresh()->evidencia1_documento_id, 'no se guardó la evidencia: '.$r->getStatusCode());
        $this->verifica($caso->fresh()->evidencia1_documento_id, 'Derivaciones');
    }

    public function test_cli23_cctv_publico_de_basica_por_ruta_http(): void
    {
        $this->persona('1017000111');
        $token = $this->enlace('seguridad_cctv');
        $caso = CasoCctv::factory()->de($this->basica)->create(['numero' => 1, 'requerido_at' => now()->subMinutes(85)]);

        $r = $this->post(route('cctv.atender', ['token' => $token]), [
            'cedula' => '1.017.000.111', 'numero' => '1', 'evidencia1' => $this->archivoJpg('uno.jpg'), 'derivacion_realizada' => 'si',
        ]);
        $r->assertSessionHasNoErrors();
        $this->assertNotNull($caso->fresh()->evidencia1_documento_id);
        $this->verifica($caso->fresh()->evidencia1_documento_id, 'Seguridad CCTV');
    }

    public function test_cli23_supervision_publica_de_basica_por_ruta_http(): void
    {
        $this->persona('1001');
        $this->persona('2001');
        $this->persona('2002');
        $nodo = Nodo::where('componente_id', $this->basica->id)->first();
        $punto = PuntoCritico::create(['componente_id' => $this->basica->id, 'nombre' => 'Parque', 'activo' => true]);
        $turno = TipoTurno::create(['componente_id' => $this->basica->id, 'codigo' => 'N1', 'nombre' => 'Mañana', 'es_turno' => true, 'hora_inicio' => '05:00', 'hora_fin' => '12:30', 'horas_nomina' => 7, 'activo' => true]);
        $token = $this->enlace('supervision');

        $r = $this->post(route('supervision.registrar', ['token' => $token]), [
            'cedula' => '1.001', 'punto_critico_id' => $punto->id, 'nodo_id' => $nodo->id,
            'fecha_visita' => now()->toDateString(), 'hora_visita' => '10:15',
            'dinamizador1' => '2001', 'dinamizador2' => '2.002', 'tipo_turno_id' => $turno->id,
            'descripcion_punto' => 'Punto con 12 personas, consumo activo.',
            ...array_fill_keys(array_keys(Supervision::CRITERIOS), 5),
            'calificacion_global' => 4, 'incidencia' => 'leve', 'casos_escalados' => 'no', 'recomendaciones' => 'Reforzar.',
            'evidencia1' => $this->archivoJpg('uno.jpg'),
            'lat' => 6.2547, 'lng' => -75.5655, 'precision_m' => 12, 'municipio' => 'Medellín',
        ]);
        $r->assertSessionHasNoErrors();
        $s = Supervision::withoutGlobalScopes()->firstOrFail();
        $this->assertNotNull($s->evidencia1_documento_id ?? null, 'sin evidencia');
        $this->verifica($s->evidencia1_documento_id, 'Supervisiones');
    }

    public function test_cli23_un_usuario_de_calle_no_sube_evidencia_a_un_caso_de_basica(): void
    {
        $usuario = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->calle);
        $caso = Derivacion::create([
            'dependencia_id' => $this->dependencia->id, 'componente_id' => $this->basica->id, 'numero' => 1,
            'remitente' => 'alcaldia', 'entidad' => 'Alcaldía', 'descripcion' => 'x', 'ubicacion' => 'P', 'comuna' => 3,
            'estado' => Derivacion::SOLUCIONADA, 'fecha_requerimiento' => now()->toDateString(), 'hora_requerimiento' => '10:00',
            'atendida_at' => now(), 'tiempo_respuesta_min' => 85, 'cumplio_requerimiento' => true, 'nombre' => 'Ana', 'cedula' => '1',
        ]);
        $cctv = CasoCctv::factory()->de($this->basica)->atendido()->create(['nombre' => 'Ana', 'cedula' => '1']);

        $this->actingAs($usuario)->post(route('admin.turnos.derivaciones.evidencia', [$caso->id, 2]), ['evidencia2' => $this->archivoJpg()])->assertNotFound();
        $this->actingAs($usuario)->post(route('admin.turnos.cctv.evidencia', [$cctv->id, 2]), ['evidencia2' => $this->archivoJpg()])->assertNotFound();
        $this->assertSame(0, Documento::withoutGlobalScopes()->count());
    }
}
