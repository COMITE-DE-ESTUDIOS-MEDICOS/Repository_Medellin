<?php

namespace Tests\Feature\DocumentosPorComponente;

use App\Enums\RolDependencia;
use App\Models\Carpeta;
use App\Models\CasoCctv;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\GrupoCustodia;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** DOC-37, CLI-24 (D5): los grupos de custodia y los responsables de CCTV son de su componente. */
class CustodiaPorComponenteTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dep;

    private Componente $calle;

    private Componente $basica;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dep = Dependencia::factory()->create();
        $this->calle = Componente::factory()->create(['dependencia_id' => $this->dep->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $this->basica = Componente::factory()->create(['dependencia_id' => $this->dep->id, 'nombre' => 'Básica', 'slug' => 'basica']);
    }

    private function grupo(Componente $componente, string $nombre = 'Líderes'): GrupoCustodia
    {
        return GrupoCustodia::withoutGlobalScopes()->create(['dependencia_id' => $this->dep->id, 'componente_id' => $componente->id, 'nombre' => $nombre]);
    }

    private function marcar(User $actor, User $destino, Componente $componente, bool $marcada): void
    {
        $this->actingAs($actor)->put(route('admin.usuarios.update', $destino), [
            'name' => $destino->name, 'documento' => $destino->documento, 'rol' => $destino->rolEn($this->dep->id)->value,
            'componente_id' => $componente->id, 'activo' => '1', 'responsable_cctv' => $marcada ? '1' : '0',
        ])->assertSessionHasNoErrors();
    }

    private function grupoCctv(Componente $componente): ?GrupoCustodia
    {
        return GrupoCustodia::withoutGlobalScopes()->where('componente_id', $componente->id)->where('nombre', CasoCctv::GRUPO_CUSTODIA)->first();
    }

    public function test_doc37_ca10_el_grupo_de_custodia_es_de_su_componente(): void
    {
        $coordinador = $this->usuarioCon(RolDependencia::Coordinacion, $this->dep, $this->calle);
        $deCalle = $this->usuarioCon(RolDependencia::Edicion, $this->dep, $this->calle);
        $deBasica = $this->usuarioCon(RolDependencia::Edicion, $this->dep, $this->basica);
        $this->grupo($this->basica, 'Solo Básica');

        $this->actingAs($coordinador)->get(route('admin.custodia.index'))
            ->assertOk()->assertSee($deCalle->name)->assertDontSee($deBasica->name)->assertDontSee('Solo Básica');

        $this->post(route('admin.custodia.store'), ['nombre' => 'Líderes', 'usuarios' => [$deCalle->id]])->assertSessionHasNoErrors();
        $this->assertSame($this->calle->id, GrupoCustodia::withoutGlobalScopes()->where('nombre', 'Líderes')->value('componente_id'));

        // Una persona de otro componente no entra aunque se arme a mano.
        $this->post(route('admin.custodia.store'), ['nombre' => 'Otro', 'usuarios' => [$deBasica->id]])->assertSessionHasErrors('usuarios.0');
    }

    public function test_doc37_ca10_un_responsable_de_cctv_no_ve_las_imagenes_de_otro(): void
    {
        $coordCalle = $this->usuarioCon(RolDependencia::Coordinacion, $this->dep, $this->calle);
        $coordBasica = $this->usuarioCon(RolDependencia::Coordinacion, $this->dep, $this->basica);
        $respCalle = $this->usuarioCon(RolDependencia::Edicion, $this->dep, $this->calle);
        $respBasica = $this->usuarioCon(RolDependencia::Edicion, $this->dep, $this->basica);

        $this->marcar($coordCalle, $respCalle, $this->calle, true);
        $this->marcar($coordBasica, $respBasica, $this->basica, true);

        $grupoCalle = $this->grupoCctv($this->calle);
        $grupoBasica = $this->grupoCctv($this->basica);
        $this->assertNotSame($grupoCalle->id, $grupoBasica->id);
        $this->assertTrue($grupoCalle->tieneA($respCalle));
        $this->assertFalse($grupoCalle->tieneA($respBasica));
        $this->assertTrue($grupoBasica->tieneA($respBasica));
        $this->assertFalse($grupoBasica->tieneA($respCalle));

        $imagenes = Carpeta::withoutGlobalScopes()->create([
            'dependencia_id' => $this->dep->id, 'componente_id' => $this->basica->id, 'nombre' => 'Imágenes de Básica', 'grupo_custodia_id' => $grupoBasica->id,
        ]);
        $this->actingAs($respCalle)->get(route('carpetas.descargar', $imagenes))->assertNotFound();
        $this->actingAs($respBasica)->get(route('carpetas.descargar', $imagenes))->assertOk();
    }

    public function test_doc37_ca27_el_grupo_de_cctv_queda_en_calle_con_sus_usuarios(): void
    {
        // Calle es el único componente con Documentos: el grupo anterior es suyo y no se duplica.
        $this->basica->forceFill(['modulos' => []])->save();
        $coordinador = $this->usuarioCon(RolDependencia::Coordinacion, $this->dep, $this->calle);
        $existente = $this->usuarioCon(RolDependencia::Edicion, $this->dep, $this->calle);
        $otro = $this->usuarioCon(RolDependencia::Edicion, $this->dep, $this->calle);

        // El grupo de antes del cambio: sin componente.
        $viejo = GrupoCustodia::withoutGlobalScopes()->find(DB::table('grupos_custodia')->insertGetId([
            'dependencia_id' => $this->dep->id, 'nombre' => CasoCctv::GRUPO_CUSTODIA, 'created_at' => now(), 'updated_at' => now(),
        ]));
        $viejo->usuarios()->attach($existente);

        $this->marcar($coordinador, $otro, $this->calle, true);

        $this->assertSame(1, GrupoCustodia::withoutGlobalScopes()->where('nombre', CasoCctv::GRUPO_CUSTODIA)->count());
        $this->assertEqualsCanonicalizing([$existente->id, $otro->id], $viejo->usuarios()->pluck('users.id')->all());
    }

    public function test_doc37_ca10_mismo_nombre_en_dos_componentes_si_dentro_de_uno_no(): void
    {
        $coordinador = $this->usuarioCon(RolDependencia::Coordinacion, $this->dep, $this->calle);
        $this->grupo($this->basica, 'Líderes');

        $this->actingAs($coordinador)->post(route('admin.custodia.store'), ['nombre' => 'Líderes'])->assertSessionHasNoErrors();
        $this->assertSame(2, GrupoCustodia::withoutGlobalScopes()->where('nombre', 'Líderes')->count());

        $this->post(route('admin.custodia.store'), ['nombre' => 'Líderes'])->assertSessionHasErrors('nombre');
        $this->assertSame(2, GrupoCustodia::withoutGlobalScopes()->where('nombre', 'Líderes')->count());
    }

    public function test_doc37_ca10_un_grupo_de_otro_componente_armado_a_mano_es_rechazado(): void
    {
        $coordinador = $this->usuarioCon(RolDependencia::Coordinacion, $this->dep, $this->calle);
        $ajeno = $this->grupo($this->basica, 'De Básica');
        $propio = $this->grupo($this->calle, 'De Calle');
        $carpeta = Carpeta::withoutGlobalScopes()->create(['dependencia_id' => $this->dep->id, 'componente_id' => $this->calle->id, 'nombre' => 'Informes']);

        $this->actingAs($coordinador)->put(route('carpetas.update', $carpeta), ['nombre' => 'Informes', 'grupo_custodia_id' => $ajeno->id])
            ->assertSessionHasErrors(['grupo_custodia_id' => 'Ese grupo de custodia es de otro componente.']);
        $this->post(route('carpetas.store'), ['nombre' => 'Nueva', 'grupo_custodia_id' => $ajeno->id])->assertSessionHasErrors('grupo_custodia_id');
        $this->assertNull($carpeta->fresh()->grupo_custodia_id);

        $this->put(route('carpetas.update', $carpeta), ['nombre' => 'Informes', 'grupo_custodia_id' => $propio->id])->assertSessionHasNoErrors();
        $this->assertSame($propio->id, $carpeta->fresh()->grupo_custodia_id);
    }

    public function test_doc37_ca10_un_responsable_que_cambia_de_componente_sale_del_grupo_anterior(): void
    {
        $admin = $this->usuarioCon(RolDependencia::Administracion, $this->dep);
        $responsable = $this->usuarioCon(RolDependencia::Edicion, $this->dep, $this->calle);

        $this->marcar($admin, $responsable, $this->calle, true);
        $this->assertTrue($this->grupoCctv($this->calle)->tieneA($responsable));

        $this->marcar($admin, $responsable, $this->basica, true);
        $this->assertFalse($this->grupoCctv($this->calle)->tieneA($responsable));
        $this->assertTrue($this->grupoCctv($this->basica)->tieneA($responsable));

        $this->marcar($admin, $responsable, $this->basica, false);
        $this->assertFalse($this->grupoCctv($this->basica)->tieneA($responsable));
    }
}
