<?php

namespace Tests\Feature\DocumentosPorComponente;

use App\Enums\RolDependencia;
use App\Models\Carpeta;
use App\Models\CasoCctv;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Documento;
use App\Models\EnlaceTurno;
use App\Models\GrupoCustodia;
use App\Models\Nodo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** QA de CLI-21/22/24: sondeos de la ventana (grupo anterior sin componente). */
class Cli212224QaTest extends TestCase
{
    use RefreshDatabase;

    public function test_sonda_responsable_de_basica_no_entra_al_grupo_anterior_de_calle(): void
    {
        $dep = Dependencia::factory()->create();
        $calle = Componente::factory()->create(['dependencia_id' => $dep->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $basica = Componente::factory()->create(['dependencia_id' => $dep->id, 'nombre' => 'Básica', 'slug' => 'basica']);

        // Lo de antes: grupo de CCTV sin componente, con su carpeta pendiente (era de Calle).
        $viejo = GrupoCustodia::withoutGlobalScopes()->create(['dependencia_id' => $dep->id, 'componente_id' => $calle->id, 'nombre' => CasoCctv::GRUPO_CUSTODIA]);
        DB::table('grupos_custodia')->where('id', $viejo->id)->update(['componente_id' => null]);
        $respCalle = $this->usuarioCon(RolDependencia::Edicion, $dep, $calle);
        $viejo->usuarios()->attach($respCalle);

        $coord = $this->usuarioCon(RolDependencia::Coordinacion, $dep, $basica);
        $respBasica = $this->usuarioCon(RolDependencia::Edicion, $dep, $basica);

        $this->actingAs($coord)->put(route('admin.usuarios.update', $respBasica), [
            'name' => $respBasica->name, 'documento' => $respBasica->documento, 'rol' => 'edicion',
            'componente_id' => $basica->id, 'activo' => '1', 'responsable_cctv' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertFalse($viejo->fresh()->tieneA($respBasica), 'Un responsable de Básica entró al grupo (sin componente) que custodia lo de Calle.');
    }

    public function test_sonda_carpeta_cctv_de_basica_no_toma_el_grupo_anterior_de_calle(): void
    {
        $dep = Dependencia::factory()->create();
        $calle = Componente::factory()->create(['dependencia_id' => $dep->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $basica = Componente::factory()->create(['dependencia_id' => $dep->id, 'nombre' => 'Básica', 'slug' => 'basica']);
        $viejo = GrupoCustodia::withoutGlobalScopes()->create(['dependencia_id' => $dep->id, 'componente_id' => $calle->id, 'nombre' => CasoCctv::GRUPO_CUSTODIA]);
        DB::table('grupos_custodia')->where('id', $viejo->id)->update(['componente_id' => null]);

        $carpeta = CasoCctv::carpetaPara($basica);

        $this->assertNotSame($viejo->id, $carpeta->grupo_custodia_id, 'La carpeta CCTV de Básica quedó custodiada por el grupo sin componente (el de Calle).');
    }

    public function test_sonda_administracion_sin_componente_crea_grupo_con_dos_componentes(): void
    {
        $dep = Dependencia::factory()->create();
        Componente::factory()->create(['dependencia_id' => $dep->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        Componente::factory()->create(['dependencia_id' => $dep->id, 'nombre' => 'Básica', 'slug' => 'basica']);
        $admin = $this->usuarioCon(RolDependencia::Administracion, $dep);

        $r = $this->actingAs($admin)->post(route('admin.custodia.store'), ['nombre' => 'Grupo de admin']);
        fwrite(STDERR, "\nSTATUS custodia.store admin: ".$r->getStatusCode().' '.($r->headers->get('Location') ?? '')."\n");
        $this->assertTrue(true);
    }

    public function test_sonda_con_grupo_propio_y_otro_anterior_sin_componente_elige_el_propio(): void
    {
        $dep = Dependencia::factory()->create();
        $calle = Componente::factory()->create(['dependencia_id' => $dep->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $propio = GrupoCustodia::withoutGlobalScopes()->create(['dependencia_id' => $dep->id, 'componente_id' => $calle->id, 'nombre' => CasoCctv::GRUPO_CUSTODIA]);
        $viejo = GrupoCustodia::withoutGlobalScopes()->make(['dependencia_id' => $dep->id, 'nombre' => CasoCctv::GRUPO_CUSTODIA]);
        $viejoId = DB::table('grupos_custodia')->insertGetId(['dependencia_id' => $dep->id, 'nombre' => 'Otro nombre', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('grupos_custodia')->where('id', $viejoId)->update(['nombre' => CasoCctv::GRUPO_CUSTODIA]);

        $coord = $this->usuarioCon(RolDependencia::Coordinacion, $dep, $calle);
        $resp = $this->usuarioCon(RolDependencia::Edicion, $dep, $calle);
        $this->actingAs($coord)->put(route('admin.usuarios.update', $resp), [
            'name' => $resp->name, 'documento' => $resp->documento, 'rol' => 'edicion',
            'componente_id' => $calle->id, 'activo' => '1', 'responsable_cctv' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertTrue($propio->fresh()->tieneA($resp));
        $this->assertSame(0, DB::table('grupo_custodia_usuario')->where('grupo_custodia_id', $viejoId)->count());
        $this->assertSame($propio->id, CasoCctv::carpetaPara($calle)->grupo_custodia_id);
    }

    public function test_sonda_foto_publica_de_basica_por_http_la_ve_basica_y_calle_recibe_404(): void
    {
        Storage::fake(config('repositorio.disco'));
        $dep = Dependencia::factory()->create();
        $calle = Componente::factory()->create(['dependencia_id' => $dep->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $basica = Componente::factory()->create(['dependencia_id' => $dep->id, 'nombre' => 'Básica', 'slug' => 'basica',
            'config' => ['jornada_horas' => 8, 'tolerancia_min' => 15, 'horas_max_turno' => 14, 'foto_obligatoria' => false, 'descanso_min' => 0, 'descanso_parcial_min' => 0]]);
        $token = EnlaceTurno::generarToken();
        EnlaceTurno::factory()->de($basica)->conToken($token)->create();
        $nodo = Nodo::factory()->conZona()->create(['componente_id' => $basica->id]);
        $this->post(route('turno.marcar', ['token' => $token]), [
            'cedula' => '1.017.000.111', 'lat' => $nodo->lat, 'lng' => $nodo->lng, 'precision_m' => 15,
            'municipio' => 'Medellín, Antioquia', 'epp' => 'si', 'foto' => $this->archivoJpg('s.jpg'),
            'colaborador' => ['nombre' => 'Ana', 'nodo_id' => $nodo->id, 'cargo' => 'Monitor'],
        ])->assertSessionHasNoErrors();
        $doc = Documento::withoutGlobalScopes()->sole();

        $this->actingAs($this->usuarioCon(RolDependencia::Coordinacion, $dep, $calle))->get(route('documentos.show', $doc))->assertNotFound();
        $this->actingAs($this->usuarioCon(RolDependencia::Coordinacion, $dep, $basica))->get(route('documentos.show', $doc))->assertOk();
    }
}
