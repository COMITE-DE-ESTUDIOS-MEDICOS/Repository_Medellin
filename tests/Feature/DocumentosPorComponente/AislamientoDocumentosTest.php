<?php

namespace Tests\Feature\DocumentosPorComponente;

use App\Enums\RolDependencia;
use App\Models\Carpeta;
use App\Models\ComentarioDocumento;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Documento;
use App\Models\DocumentoVersion;
use App\Models\TipoDocumento;
use App\Models\User;
use App\Services\AlmacenamientoDocumentos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * DOC-37 (CLI-20): cada quien ve solo lo del componente donde está (CA-07), lo de otro no existe por su
 * dirección directa, ni siquiera para Coordinación (CA-08), nada se crea, copia ni mueve hacia otro (CA-09)
 * y el coordinador líder ve el componente que eligió (CA-11).
 *
 * Los dos componentes (Calle y Básica) tienen Documentos: la pantalla lo impide, el modelo no.
 */
class AislamientoDocumentosTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    private Componente $calle;

    private Componente $basica;

    /** Lo de Básica, que desde Calle no debe existir. */
    private Carpeta $carpetaAjena;

    private Documento $documentoAjeno;

    private DocumentoVersion $versionAjena;

    private ComentarioDocumento $comentarioAjeno;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('repositorio.disco'));

        $this->dependencia = Dependencia::factory()->create();
        $this->calle = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $this->basica = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Básica', 'slug' => 'basica']);

        $this->carpetaAjena = Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id, 'componente_id' => $this->basica->id, 'nombre' => 'Carpeta de Básica']);
        $this->documentoAjeno = Documento::factory()->en($this->carpetaAjena)->create(['nombre' => 'Acta de Básica']);
        $this->versionAjena = DocumentoVersion::factory()->conArchivoEnDisco('de Básica')->create(['documento_id' => $this->documentoAjeno->id]);
        $this->comentarioAjeno = ComentarioDocumento::create(['documento_id' => $this->documentoAjeno->id, 'user_id' => User::factory()->create()->id, 'texto' => 'Comentario de Básica']);
    }

    /** @return array<string, User> */
    private function roles(): array
    {
        return [
            'Lectura' => $this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->calle),
            'Edición' => $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->calle),
            'Coordinación' => $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->calle),
            'Administración' => $this->usuarioCon(RolDependencia::Administracion, $this->dependencia),
        ];
    }

    private function usuarioDe(RolDependencia $rol, ?Componente $componente = null): User
    {
        return $this->usuarioCon($rol, $this->dependencia, $componente ?? $this->calle);
    }

    /** Lo de Calle, donde está parado el usuario: un documento con su archivo en una carpeta. */
    private function deCalle(string $carpeta = 'Carpeta de Calle', string $documento = 'Acta de Calle'): array
    {
        $c = Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id, 'componente_id' => $this->calle->id, 'nombre' => $carpeta]);
        $d = Documento::factory()->en($c)->create(['nombre' => $documento]);
        DocumentoVersion::factory()->conArchivoEnDisco('de Calle')->create(['documento_id' => $d->id]);

        return [$c, $d];
    }

    /** Calle (y la sesión de Administración, que elige) pide algo de Básica: debe ser «No encontrado» para todos los roles. */
    private function assertNoExisteParaTodos(string $metodo, string $url, array $datos = []): void
    {
        foreach ($this->roles() as $rol => $usuario) {
            $respuesta = $this->actingAs($usuario)->withSession(['componente_id' => $this->calle->id])->call($metodo, $url, $datos);

            $this->assertSame(404, $respuesta->getStatusCode(), "{$rol} debía recibir «No encontrado» en {$metodo} {$url}, recibió {$respuesta->getStatusCode()}.");
        }
    }

    // -------------------------------------------------------------------------------------------------
    // CA-08: por dirección directa, una prueba por ruta
    // -------------------------------------------------------------------------------------------------

    public function test_doc37_ca08_por_direccion_directa_lo_de_otro_componente_no_existe_control_lo_propio_si_abre(): void
    {
        [$carpeta, $documento] = $this->deCalle();

        foreach ($this->roles() as $usuario) {
            $this->actingAs($usuario)->withSession(['componente_id' => $this->calle->id])
                ->get(route('documentos.show', $documento))->assertOk();
        }

        $this->actingAs($this->usuarioDe(RolDependencia::Coordinacion))->get(route('documentos.descargar', $documento))->assertOk();
        $this->actingAs($this->usuarioDe(RolDependencia::Coordinacion))->get(route('documentos.index', ['carpeta' => $carpeta->uuid]))->assertOk();
    }

    public function test_doc37_ca08_por_direccion_directa_lo_de_otro_componente_no_existe_documentos_show(): void
    {
        $this->assertNoExisteParaTodos('GET', route('documentos.show', $this->documentoAjeno));
    }

    public function test_doc37_ca08_por_direccion_directa_lo_de_otro_componente_no_existe_documentos_edit(): void
    {
        $this->assertNoExisteParaTodos('GET', route('documentos.edit', $this->documentoAjeno));
    }

    public function test_doc37_ca08_por_direccion_directa_lo_de_otro_componente_no_existe_documentos_update(): void
    {
        $this->assertNoExisteParaTodos('PUT', route('documentos.update', $this->documentoAjeno), ['nombre' => 'Cambiado']);
        $this->assertSame('Acta de Básica', $this->documentoAjeno->fresh()->nombre);
    }

    public function test_doc37_ca08_por_direccion_directa_lo_de_otro_componente_no_existe_documentos_versiones_store(): void
    {
        $this->assertNoExisteParaTodos('POST', route('documentos.versiones.store', $this->documentoAjeno), ['archivo' => $this->archivoPdf()]);
        $this->assertSame(1, $this->documentoAjeno->versiones()->count());
    }

    public function test_doc37_ca08_por_direccion_directa_lo_de_otro_componente_no_existe_documentos_descargar(): void
    {
        $this->assertNoExisteParaTodos('GET', route('documentos.descargar', $this->documentoAjeno));
    }

    public function test_doc37_ca08_por_direccion_directa_lo_de_otro_componente_no_existe_documentos_versiones_descargar(): void
    {
        $this->assertNoExisteParaTodos('GET', route('documentos.versiones.descargar', [$this->documentoAjeno, $this->versionAjena]));
    }

    public function test_doc37_ca08_por_direccion_directa_lo_de_otro_componente_no_existe_documentos_previsualizar(): void
    {
        $this->assertNoExisteParaTodos('GET', route('documentos.previsualizar', $this->documentoAjeno));
    }

    public function test_doc37_ca08_por_direccion_directa_lo_de_otro_componente_no_existe_documentos_copiar(): void
    {
        $this->assertNoExisteParaTodos('POST', route('documentos.copiar', $this->documentoAjeno), ['carpeta_id' => null]);
        $this->assertSame(1, Documento::withoutGlobalScopes()->count());
    }

    public function test_doc37_ca08_por_direccion_directa_lo_de_otro_componente_no_existe_documentos_comentarios_store(): void
    {
        $this->assertNoExisteParaTodos('POST', route('documentos.comentarios.store', $this->documentoAjeno), ['texto' => 'Hola']);
        $this->assertSame(1, ComentarioDocumento::count());
    }

    public function test_doc37_ca08_por_direccion_directa_lo_de_otro_componente_no_existe_documentos_comentarios_destroy(): void
    {
        $this->assertNoExisteParaTodos('DELETE', route('documentos.comentarios.destroy', [$this->documentoAjeno, $this->comentarioAjeno]));
        $this->assertSame(1, ComentarioDocumento::count());
    }

    public function test_doc37_ca08_por_direccion_directa_lo_de_otro_componente_no_existe_documentos_inactivar(): void
    {
        $this->assertNoExisteParaTodos('PATCH', route('documentos.inactivar', $this->documentoAjeno), ['motivo' => 'Porque sí']);
        $this->assertTrue($this->documentoAjeno->fresh()->activo);
    }

    public function test_doc37_ca08_por_direccion_directa_lo_de_otro_componente_no_existe_documentos_reactivar(): void
    {
        $this->documentoAjeno->forceFill(['activo' => false, 'motivo_inactivacion' => 'x'])->save();

        $this->assertNoExisteParaTodos('PATCH', route('documentos.reactivar', $this->documentoAjeno));
        $this->assertFalse($this->documentoAjeno->fresh()->activo);
    }

    public function test_doc37_ca08_por_direccion_directa_lo_de_otro_componente_no_existe_carpetas_edit(): void
    {
        $this->assertNoExisteParaTodos('GET', route('carpetas.edit', $this->carpetaAjena));
    }

    public function test_doc37_ca08_por_direccion_directa_lo_de_otro_componente_no_existe_carpetas_update(): void
    {
        $this->assertNoExisteParaTodos('PUT', route('carpetas.update', $this->carpetaAjena), ['nombre' => 'Cambiada']);
        $this->assertSame('Carpeta de Básica', $this->carpetaAjena->fresh()->nombre);
    }

    public function test_doc37_ca08_por_direccion_directa_lo_de_otro_componente_no_existe_carpetas_descargar(): void
    {
        $this->assertNoExisteParaTodos('GET', route('carpetas.descargar', $this->carpetaAjena));
    }

    public function test_doc37_ca08_por_direccion_directa_lo_de_otro_componente_no_existe_carpetas_copiar(): void
    {
        $this->assertNoExisteParaTodos('POST', route('carpetas.copiar', $this->carpetaAjena), ['carpeta_id' => null]);
        $this->assertSame(1, Carpeta::withoutGlobalScopes()->count());
    }

    public function test_doc37_ca08_por_direccion_directa_lo_de_otro_componente_no_existe_carpetas_inactivar(): void
    {
        $this->assertNoExisteParaTodos('PATCH', route('carpetas.inactivar', $this->carpetaAjena));
        $this->assertTrue($this->carpetaAjena->fresh()->activa);
    }

    public function test_doc37_ca08_por_direccion_directa_lo_de_otro_componente_no_existe_carpetas_reactivar(): void
    {
        $this->carpetaAjena->forceFill(['activa' => false])->save();

        $this->assertNoExisteParaTodos('PATCH', route('carpetas.reactivar', $this->carpetaAjena));
        $this->assertFalse($this->carpetaAjena->fresh()->activa);
    }

    public function test_doc37_ca08_por_direccion_directa_lo_de_otro_componente_no_existe_explorador_dentro_de_su_carpeta(): void
    {
        // El explorador abre una carpeta por «?carpeta=uuid»: la de Básica no existe para Calle.
        $this->assertNoExisteParaTodos('GET', route('documentos.index', ['carpeta' => $this->carpetaAjena->uuid]));
    }

    public function test_doc37_ca08_por_direccion_directa_lo_de_otro_componente_no_existe_el_pendiente_si_se_ve_en_el_componente_con_documentos(): void
    {
        // CA-24: lo que aún no tiene componente se sigue viendo como hoy dentro de Calle.
        [, $documento] = $this->deCalle();
        DB::table('documentos')->where('id', $documento->id)->update(['componente_id' => null]);

        $this->actingAs($this->usuarioDe(RolDependencia::Coordinacion))->get(route('documentos.show', $documento))->assertOk();
        $this->actingAs($this->usuarioDe(RolDependencia::Coordinacion))->get(route('documentos.descargar', $documento))->assertOk();
    }

    // -------------------------------------------------------------------------------------------------
    // CA-07: lista, búsqueda, filtros y contadores
    // -------------------------------------------------------------------------------------------------

    public function test_doc37_ca07_lista_busqueda_filtros_y_contadores_solo_del_componente(): void
    {
        $tipo = TipoDocumento::factory()->create(['dependencia_id' => $this->dependencia->id]);
        [$carpeta, $documento] = $this->deCalle('Carpeta de Calle', 'Acta compartida');
        $documento->update(['tipo_documento_id' => $tipo->id, 'fecha_documento' => '2026-01-10']);
        Documento::factory()->en($carpeta)->create(['nombre' => 'Otra de Calle']);
        $this->documentoAjeno->update(['nombre' => 'Acta compartida de Básica', 'tipo_documento_id' => $tipo->id, 'fecha_documento' => '2026-01-10']);
        $enRaizAjena = Documento::factory()->create(['dependencia_id' => $this->dependencia->id, 'componente_id' => $this->basica->id, 'nombre' => 'Raíz de Básica']);

        foreach ([RolDependencia::Lectura, RolDependencia::Coordinacion] as $rol) {
            $calle = $this->actingAs($this->usuarioDe($rol));

            // Lista de la raíz y de la carpeta.
            $calle->get(route('documentos.index'))->assertOk()
                ->assertSee('Carpeta de Calle')->assertDontSee('Carpeta de Básica')->assertDontSee('Raíz de Básica');
            $calle->get(route('documentos.index', ['carpeta' => $carpeta->uuid]))->assertOk()
                ->assertSee('Acta compartida')->assertDontSee('Acta de Básica');

            // Búsqueda por nombre (documentos y carpetas) y por palabra común.
            $calle->get(route('documentos.index', ['q' => 'Acta']))->assertOk()
                ->assertSee('Acta compartida')->assertDontSee('Acta compartida de Básica')->assertDontSee('Acta de Básica');
            $calle->get(route('documentos.index', ['q' => 'Básica']))->assertOk()
                ->assertDontSee('Carpeta de Básica')->assertDontSee('Acta de Básica')->assertDontSee('Raíz de Básica');

            // Filtros por tipo y por fecha: el tipo es compartido, los documentos no.
            $calle->get(route('documentos.index', ['carpeta' => $carpeta->uuid, 'tipo' => $tipo->id, 'desde' => '2026-01-01', 'hasta' => '2026-02-01']))->assertOk()
                ->assertSee('Acta compartida')->assertDontSee('Otra de Calle')->assertDontSee('de Básica');
            $calle->get(route('documentos.index', ['tipo' => $tipo->id, 'q' => 'Acta']))->assertOk()
                ->assertDontSee('de Básica');
        }

        // Contadores: tarjeta de la carpeta (solo lo suyo) y pantalla de tipos (solo lo del componente).
        $respuesta = $this->actingAs($this->usuarioDe(RolDependencia::Coordinacion))->get(route('documentos.index'))->assertOk();
        $this->assertSame(2, $respuesta->viewData('carpetas')->firstWhere('id', $carpeta->id)->documentos_count);
        $this->assertNull($respuesta->viewData('carpetas')->firstWhere('id', $this->carpetaAjena->id));

        $conteo = fn (User $u) => $this->actingAs($u)->get(route('admin.tipos.index'))->assertOk()->viewData('tipos')->firstWhere('id', $tipo->id)->documentos_count;
        $this->assertSame(1, $conteo($this->usuarioDe(RolDependencia::Coordinacion)), 'Calle cuenta solo el documento del tipo que es suyo.');

        // Y desde Básica, lo contrario: ve lo suyo y nada de Calle.
        $deBasica = $this->usuarioDe(RolDependencia::Coordinacion, $this->basica);
        $this->actingAs($deBasica)->get(route('documentos.index'))->assertOk()
            ->assertSee('Carpeta de Básica')->assertSee('Raíz de Básica')->assertDontSee('Carpeta de Calle');
        $this->actingAs($deBasica)->get(route('documentos.index', ['q' => 'Acta']))->assertOk()
            ->assertSee('Acta compartida de Básica')->assertDontSee('Acta compartida de Calle')->assertDontSee('Otra de Calle');
        $this->assertSame(1, $conteo($deBasica));
        $this->actingAs($deBasica)->get(route('documentos.show', $documento))->assertNotFound();
        $this->assertNotNull($enRaizAjena);
    }

    public function test_doc37_ca07_los_pendientes_se_siguen_viendo_dentro_del_componente_con_documentos(): void
    {
        // CA-24 con CA-07: sin llenar, lo pendiente sale en la lista, la búsqueda y el contador como hoy.
        [$carpeta, $documento] = $this->deCalle('Carpeta pendiente', 'Acta pendiente');
        DB::table('documentos')->where('id', $documento->id)->update(['componente_id' => null]);
        DB::table('carpetas')->where('id', $carpeta->id)->update(['componente_id' => null]);

        $respuesta = $this->actingAs($this->usuarioDe(RolDependencia::Lectura))->get(route('documentos.index'))->assertOk()->assertSee('Carpeta pendiente');
        $this->assertSame(1, $respuesta->viewData('carpetas')->firstWhere('id', $carpeta->id)->documentos_count);
        $this->actingAs($this->usuarioDe(RolDependencia::Lectura))->get(route('documentos.index', ['q' => 'pendiente']))->assertOk()->assertSee('Acta pendiente');
    }

    // -------------------------------------------------------------------------------------------------
    // CA-09: nada se crea, copia ni mueve hacia otro componente
    // -------------------------------------------------------------------------------------------------

    public function test_doc37_ca09_no_se_crea_copia_ni_mueve_hacia_otro_componente(): void
    {
        [$carpeta, $documento] = $this->deCalle();
        $propia = $this->usuarioDe(RolDependencia::Coordinacion);
        $destino = $this->carpetaAjena->id;
        $antes = [Documento::withoutGlobalScopes()->count(), Carpeta::withoutGlobalScopes()->count()];

        $this->actingAs($propia);

        // Crear un documento y una carpeta dentro de la carpeta de otro componente.
        $this->post(route('documentos.store'), ['nombre' => 'Intruso', 'carpeta_id' => $destino, 'archivo' => $this->archivoPdf()])
            ->assertSessionHasErrors('carpeta_id');
        $this->post(route('carpetas.store'), ['nombre' => 'Intrusa', 'carpeta_id' => $destino])->assertSessionHasErrors('carpeta_id');

        // Copiar un documento y una carpeta hacia ella.
        $this->post(route('documentos.copiar', $documento), ['carpeta_id' => $destino])->assertSessionHasErrors('carpeta_id');
        $this->post(route('carpetas.copiar', $carpeta), ['carpeta_id' => $destino])->assertSessionHasErrors('carpeta_id');

        // Mover (editar) un documento y una carpeta hacia ella.
        $this->put(route('documentos.update', $documento), ['nombre' => $documento->nombre, 'carpeta_id' => $destino])->assertSessionHasErrors('carpeta_id');
        $this->put(route('carpetas.update', $carpeta), ['nombre' => $carpeta->nombre, 'carpeta_id' => $destino])->assertSessionHasErrors('carpeta_id');

        // Lote: copiar y mover, a mano, con el id de la carpeta ajena.
        foreach (['copiar', 'mover'] as $accion) {
            $this->post(route('documentos.lote'), ['accion' => $accion, 'documentos' => [$documento->uuid], 'carpetas' => [$carpeta->uuid], 'destino' => $destino])
                ->assertSessionHasErrors('destino');
        }

        // Y lo ajeno marcado en un lote hacia la carpeta propia ni se toca: «Marca al menos uno».
        $this->post(route('documentos.lote'), ['accion' => 'mover', 'documentos' => [$this->documentoAjeno->uuid], 'carpetas' => [$this->carpetaAjena->uuid], 'destino' => $carpeta->id])
            ->assertSessionHasErrors('documentos');

        $this->assertSame($antes, [Documento::withoutGlobalScopes()->count(), Carpeta::withoutGlobalScopes()->count()]);
        $this->assertSame($carpeta->id, $documento->fresh()->carpeta_id);
        $this->assertNull($carpeta->fresh()->carpeta_id);
        $this->assertSame($this->carpetaAjena->id, $this->documentoAjeno->fresh()->carpeta_id);
        $this->assertSame(0, Documento::withoutGlobalScopes()->where('carpeta_id', $destino)->where('id', '!=', $this->documentoAjeno->id)->count());
    }

    public function test_doc37_ca09_copiar_en_la_raiz_conserva_el_componente_y_en_una_carpeta_toma_el_de_ella(): void
    {
        [$carpeta, $documento] = $this->deCalle();
        $hija = Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id, 'carpeta_id' => $carpeta->id, 'componente_id' => $this->calle->id, 'nombre' => 'Hija']);
        Documento::factory()->en($hija)->create(['nombre' => 'En la hija']);
        DocumentoVersion::factory()->conArchivoEnDisco('hija')->create(['documento_id' => Documento::where('nombre', 'En la hija')->value('id')]);
        $destinoPropio = Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id, 'componente_id' => $this->calle->id, 'nombre' => 'Destino']);
        $coordinacion = $this->usuarioDe(RolDependencia::Coordinacion);

        $this->actingAs($coordinacion);

        // En la raíz, sin estar parado en otro componente que el del original (el contexto es Calle).
        $this->post(route('documentos.copiar', $documento), ['carpeta_id' => null])->assertSessionHasNoErrors();
        $this->post(route('carpetas.copiar', $carpeta), ['carpeta_id' => null])->assertSessionHasNoErrors();
        $this->post(route('documentos.lote'), ['accion' => 'copiar', 'documentos' => [$documento->uuid], 'carpetas' => [$carpeta->uuid]])->assertSessionHasNoErrors();

        $copias = Documento::withoutGlobalScopes()->where('id', '>', $this->documentoAjeno->id)->where('id', '!=', $documento->id)->get();
        $this->assertGreaterThanOrEqual(4, $copias->count());
        $this->assertSame([$this->calle->id], $copias->pluck('componente_id')->unique()->values()->all());
        $nuevas = Carpeta::withoutGlobalScopes()->where('id', '>', $destinoPropio->id)->get();
        $this->assertCount(4, $nuevas, 'Dos copias de la carpeta con su hija.');
        $this->assertSame([$this->calle->id], $nuevas->pluck('componente_id')->unique()->values()->all());

        // En una carpeta de su componente, toma el de ella.
        $this->post(route('documentos.copiar', $documento), ['carpeta_id' => $destinoPropio->id])->assertSessionHasNoErrors();
        $this->assertSame($this->calle->id, Documento::withoutGlobalScopes()->where('carpeta_id', $destinoPropio->id)->value('componente_id'));
    }

    public function test_doc37_ca09_copiar_en_la_raiz_desde_la_consola_conserva_el_del_original(): void
    {
        // Sin usuario parado (consola): el servicio no puede tomar el componente de otro lado que el del original.
        [$carpeta, $documento] = $this->deCalle();
        $servicio = app(AlmacenamientoDocumentos::class);

        $copiaDoc = $servicio->copiarDocumento($this->documentoAjeno->load('versionActual'), null);
        [$copiaCarpeta] = $servicio->copiarCarpeta($this->carpetaAjena, null);

        $this->assertSame($this->basica->id, $copiaDoc->componente_id);
        $this->assertSame($this->basica->id, $copiaCarpeta->componente_id);
        $this->assertSame($this->basica->id, Documento::withoutGlobalScopes()->where('carpeta_id', $copiaCarpeta->id)->value('componente_id'));
        $this->assertNotNull($carpeta);
        $this->assertNotNull($documento);
    }

    // -------------------------------------------------------------------------------------------------
    // CA-11: el coordinador líder ve el componente que eligió
    // -------------------------------------------------------------------------------------------------

    public function test_doc37_ca11_el_coordinador_lider_ve_los_documentos_del_componente_elegido(): void
    {
        [$carpeta, $documento] = $this->deCalle();
        $lider = $this->usuarioCon(RolDependencia::Administracion, $this->dependencia);

        // Eligió Calle: ve lo de Calle y no lo de Básica, ni por dirección.
        $enCalle = $this->actingAs($lider)->withSession(['componente_id' => $this->calle->id]);
        $enCalle->get(route('documentos.index'))->assertOk()->assertSee('Carpeta de Calle')->assertDontSee('Carpeta de Básica');
        $enCalle->get(route('documentos.show', $documento))->assertOk();
        $enCalle->get(route('documentos.show', $this->documentoAjeno))->assertNotFound();

        // Cambia a Básica en el menú: ahora al revés.
        $this->actingAs($lider)->put(route('componente.cambiar', $this->basica))->assertRedirect();
        $enBasica = $this->actingAs($lider)->withSession(['componente_id' => $this->basica->id]);
        $enBasica->get(route('documentos.index'))->assertOk()->assertSee('Carpeta de Básica')->assertDontSee('Carpeta de Calle');
        $enBasica->get(route('documentos.show', $this->documentoAjeno))->assertOk();
        $enBasica->get(route('documentos.descargar', $this->documentoAjeno))->assertOk();
        $enBasica->get(route('documentos.show', $documento))->assertNotFound();
        $enBasica->get(route('carpetas.descargar', $carpeta))->assertNotFound();

        // También el superadministrador, que elige igual.
        $super = User::factory()->create(['es_superadmin' => true]);
        $this->actingAs($super)->withSession(['componente_id' => $this->calle->id])->get(route('documentos.show', $this->documentoAjeno))->assertNotFound();
        $this->actingAs($super)->withSession(['componente_id' => $this->basica->id])->get(route('documentos.show', $this->documentoAjeno))->assertOk();
    }
}
