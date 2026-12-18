<?php

namespace Tests\Feature\DocumentosPorComponente;

use App\Enums\RolDependencia;
use App\Models\Carpeta;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Documento;
use App\Models\DocumentoVersion;
use App\Models\EnlaceCarga;
use App\Models\GrupoCustodia;
use App\Models\Recepcion;
use App\Models\User;
use App\Services\ContextoDependencia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * DOC-37 (CLI-19): con la primera migración aplicada y sin llenar nada, Documentos funciona como antes (CA-24);
 * y el componente se pone y se exige en el modelo (plan D3).
 */
class SinLlenarTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    private Componente $calle;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('repositorio.disco'));

        $this->dependencia = Dependencia::factory()->create();
        $this->calle = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $this->editor = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->calle);
    }

    /** Lo de antes del llenado: sin componente. El modelo ya no lo deja nacer así, por eso se vacía en la base. */
    private function pendiente(Documento|Carpeta|null $registro = null, array $datos = []): Documento|Carpeta
    {
        $registro ??= Documento::factory()->create($datos + ['dependencia_id' => $this->dependencia->id]);
        DB::table($registro->getTable())->where('id', $registro->id)->update(['componente_id' => null]);

        return $registro->refresh();
    }

    private function parado(Componente $componente): void
    {
        $contexto = app(ContextoDependencia::class);
        $contexto->establecer($this->dependencia);
        $contexto->establecerComponente($componente);
    }

    public function test_doc37_ca24_sin_llenar_todo_funciona_como_antes(): void
    {
        $this->assertFalse(Documento::pertenenciaObligatoria());

        $carpeta = $this->pendiente(Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Carpeta de antes']));
        $documento = $this->pendiente(Documento::factory()->en($carpeta)->create(['nombre' => 'Acta de antes']));
        $this->assertNull($documento->componente_id);
        DocumentoVersion::factory()->conArchivoEnDisco('contenido de antes')->create(['documento_id' => $documento->id]);

        // Documentos se ve como hoy: lo que no tiene componente sale en la lista y en la carpeta.
        $this->actingAs($this->editor)->get(route('documentos.index'))->assertOk()->assertSee('Carpeta de antes');
        $this->actingAs($this->editor)->get(route('documentos.index', ['carpeta' => $carpeta->uuid]))->assertOk()->assertSee('Acta de antes');
        $this->actingAs($this->editor)->get(route('documentos.show', $documento))->assertOk()->assertSee('Acta de antes');
        $this->actingAs($this->editor)->get(route('documentos.descargar', $documento))->assertOk();

        // Subir: funciona, también dentro de una carpeta que aún no tiene componente, y nace con el de Calle.
        foreach ([null, $carpeta->id] as $destino) {
            $this->actingAs($this->editor)->post(route('documentos.store'), [
                'nombre' => 'Subido hoy '.($destino ?? 'raíz'), 'carpeta_id' => $destino, 'archivo' => $this->archivoPdf(),
            ])->assertSessionHasNoErrors();

            $nuevo = Documento::withoutGlobalScopes()->latest('id')->firstOrFail();
            $this->assertSame($this->calle->id, $nuevo->componente_id);
            $this->actingAs($this->editor)->get(route('documentos.descargar', $nuevo))->assertOk();
        }
    }

    public function test_doc37_ca24_quien_esta_en_otro_componente_ve_lo_mismo_que_hoy_lo_pendiente_y_lo_suyo(): void
    {
        $this->pendiente(null, ['nombre' => 'Pendiente']);
        $otro = Componente::factory()->sinModulos()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Básica', 'slug' => 'basica']);
        $deOtro = Documento::factory()->create(['dependencia_id' => $this->dependencia->id, 'componente_id' => $otro->id, 'nombre' => 'De Básica']);
        $deCalle = Documento::factory()->create(['dependencia_id' => $this->dependencia->id, 'componente_id' => $this->calle->id, 'nombre' => 'De Calle']);

        $this->parado($this->calle);
        $this->assertEqualsCanonicalizing(['Pendiente', 'De Calle'], Documento::pluck('nombre')->all());

        $this->parado($otro);
        $this->assertEqualsCanonicalizing(['Pendiente', 'De Básica'], Documento::pluck('nombre')->all());
        $this->assertNull(Documento::find($deCalle->id));
        $this->assertNotNull(Documento::find($deOtro->id));
    }

    public function test_doc37_ca24_lo_que_nace_sin_saber_su_componente_toma_el_unico_que_tiene_documentos(): void
    {
        Componente::factory()->sinModulos()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Básica', 'slug' => 'basica']);
        $carpetaPendiente = $this->pendiente(Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id]));

        // Sin contexto (vía pública, consola) y con la carpeta aún sin componente.
        $documento = Documento::create(['dependencia_id' => $this->dependencia->id, 'carpeta_id' => $carpetaPendiente->id, 'nombre' => 'Foto']);
        $enlace = EnlaceCarga::factory()->create(['dependencia_id' => $this->dependencia->id, 'componente_dueno_id' => null, 'carpeta_id' => $carpetaPendiente->id]);
        $recepcion = Recepcion::factory()->create(['dependencia_id' => $this->dependencia->id, 'componente_id' => null, 'documento_id' => $documento->id]);
        $grupo = GrupoCustodia::create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Grupo']);

        $this->assertSame($this->calle->id, $documento->componente_id);
        $this->assertSame($this->calle->id, $recepcion->componente_id);
        $this->assertSame($this->calle->id, $grupo->componente_id);
        $this->assertSame($this->calle->id, $enlace->componente_dueno_id);
        // 'enlaces_carga.componente_id' (cédula) no se toca.
        $this->assertNull($enlace->componente_id);
    }

    public function test_doc37_ca24_si_no_puede_saber_el_componente_falla_y_no_guarda(): void
    {
        // Dos con Documentos, sin carpeta ni contexto: no se adivina.
        Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Básica', 'slug' => 'basica']);

        try {
            Documento::create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Huérfano']);
            $this->fail('Debió fallar sin componente.');
        } catch (RuntimeException) {
            $this->assertSame(0, Documento::withoutGlobalScopes()->count());
        }

        // Y una dependencia sin componentes tampoco.
        $this->expectException(RuntimeException::class);
        Carpeta::create(['dependencia_id' => Dependencia::factory()->create()->id, 'nombre' => 'Sin dueño']);
    }

    public function test_doc37_ca09_el_modelo_no_guarda_algo_en_otro_componente_que_su_carpeta(): void
    {
        $basica = Componente::factory()->sinModulos()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Básica', 'slug' => 'basica']);
        $carpeta = Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id, 'componente_id' => $this->calle->id]);
        $enBasica = ['dependencia_id' => $this->dependencia->id, 'componente_id' => $basica->id, 'carpeta_id' => $carpeta->id];

        $intentos = [
            'documento' => fn () => Documento::create($enBasica + ['nombre' => 'X']),
            'subcarpeta' => fn () => Carpeta::create($enBasica + ['nombre' => 'X']),
            'enlace' => fn () => EnlaceCarga::factory()->create(['dependencia_id' => $this->dependencia->id, 'componente_dueno_id' => $basica->id, 'carpeta_id' => $carpeta->id]),
            'recepción' => fn () => Recepcion::factory()->create(['dependencia_id' => $this->dependencia->id, 'componente_id' => $basica->id, 'documento_id' => Documento::factory()->en($carpeta)->create()->id]),
        ];

        foreach ($intentos as $que => $crear) {
            try {
                $crear();
                $this->fail("{$que}: debió negarse.");
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode(), $que);
            }
        }

        // Moverlo a una carpeta de otro componente tampoco.
        $documento = Documento::factory()->en($carpeta)->create();
        $deBasica = Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id, 'componente_id' => $basica->id]);
        $this->expectException(HttpException::class);
        $documento->update(['carpeta_id' => $deBasica->id]);
    }

    public function test_doc37_ca09_una_carpeta_pendiente_movida_bajo_otro_componente_lo_hereda(): void
    {
        $basica = Componente::factory()->sinModulos()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Básica', 'slug' => 'basica']);
        $deBasica = Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id, 'componente_id' => $basica->id]);
        $pendiente = $this->pendiente(Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id]));

        $pendiente->update(['carpeta_id' => $deBasica->id]);

        $this->assertSame($basica->id, $pendiente->fresh()->componente_id);

        // Bajo una carpeta pendiente se sigue tolerando.
        $otra = $this->pendiente(Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id]));
        $suelta = $this->pendiente(Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id]));
        $suelta->update(['carpeta_id' => $otra->id]);
        $this->assertNull($suelta->fresh()->componente_id);
    }

    public function test_doc37_ca24_de_modulo_busca_por_nombre_y_componente_y_no_duplica_la_de_antes(): void
    {
        $basica = Componente::factory()->sinModulos()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Básica', 'slug' => 'basica']);
        $antes = $this->pendiente(Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Turnos · Calle']));

        // En la ventana, la de Calle sin componente es la misma: no se duplica.
        $this->assertTrue(Carpeta::deModulo($this->calle, 'Turnos')->is($antes));
        $this->assertSame(1, Carpeta::withoutGlobalScopes()->count());

        // Ya llenada con el componente de Calle (el comando de llenado).
        DB::table('carpetas')->where('id', $antes->id)->update(['componente_id' => $this->calle->id]);

        // Otro componente no la comparte, aunque se llame igual (tomó el nombre de otro que cambió).
        $basica->update(['nombre' => 'Calle']);
        $suya = Carpeta::deModulo($basica, 'Turnos', ['descripcion' => 'Fotos']);
        $this->assertFalse($suya->is($antes));
        $this->assertSame($basica->id, $suya->componente_id);
        $this->assertSame('Fotos', $suya->descripcion);
        $this->assertTrue(Carpeta::deModulo($basica, 'Turnos')->is($suya));
        $this->assertSame(2, Carpeta::withoutGlobalScopes()->count());
    }
}
