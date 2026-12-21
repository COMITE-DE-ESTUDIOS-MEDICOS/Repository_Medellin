<?php

namespace Tests\Feature\DocumentosPorComponente;

use App\Enums\RolDependencia;
use App\Http\Controllers\Admin\EvidenciaFichaController;
use App\Http\Controllers\Admin\SeguridadCctv\CasoController as CasoCctvController;
use App\Http\Controllers\Admin\Turnos\CargaMasivaCasosController;
use App\Http\Controllers\Admin\Turnos\CasoDerivacionController;
use App\Http\Controllers\Publico\DerivacionController as DerivacionPublicaController;
use App\Http\Controllers\Publico\SeguridadCctvController as CctvPublicoController;
use App\Http\Controllers\Publico\SupervisionController;
use App\Models\Carpeta;
use App\Models\CasoCctv;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Derivacion;
use App\Models\Documento;
use App\Models\EnlaceTurno;
use App\Models\GrupoCustodia;
use App\Models\Marcacion;
use App\Models\Nodo;
use App\Models\Supervision;
use App\Services\ContextoDependencia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ReflectionMethod;
use Tests\TestCase;

/**
 * DOC-37 (CLI-22, CA-13 y CA-10): las evidencias de los módulos (fotos de turno, soportes de
 * derivación y de CCTV) quedan en el componente DEL REGISTRO, no en «el único con Documentos» (R8).
 * Hay DOS componentes con Documentos: ninguna prueba depende de que Calle sea el único.
 *
 * CLI-23 agrega aquí una prueba por cada punto restante del inventario, con un componente que no es Calle.
 */
class EvidenciasDeModulosTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    private Componente $calle;

    private Componente $basica;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('repositorio.disco'));

        $this->dependencia = Dependencia::factory()->create();
        $this->calle = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $this->basica = Componente::factory()->create([
            'dependencia_id' => $this->dependencia->id, 'nombre' => 'Básica', 'slug' => 'basica',
            'config' => ['jornada_horas' => 8, 'tolerancia_min' => 15, 'horas_max_turno' => 14, 'foto_obligatoria' => false, 'descanso_min' => 0, 'descanso_parcial_min' => 0],
        ]);
    }

    /** Lo que ve quien está parado en ese componente (el filtro del modelo, el mismo de su ficha). */
    private function desde(Componente $componente): void
    {
        $contexto = app(ContextoDependencia::class);
        $contexto->establecer($this->dependencia);
        $contexto->establecerComponente($componente);
    }

    /** Lo de antes del llenado: la carpeta existe sin componente. */
    private function pendiente(string $nombre, array $extra = []): Carpeta
    {
        $carpeta = Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id, 'componente_id' => $this->calle->id, 'nombre' => $nombre] + $extra);
        DB::table('carpetas')->where('id', $carpeta->id)->update(['componente_id' => null]);

        return $carpeta->refresh();
    }

    private function marcarComoPublico(Componente $componente, string $nombre = 'Ana Pérez')
    {
        $token = EnlaceTurno::generarToken();
        EnlaceTurno::factory()->de($componente)->conToken($token)->create();
        $nodo = Nodo::factory()->conZona()->create(['componente_id' => $componente->id]);

        return $this->post(route('turno.marcar', ['token' => $token]), [
            'cedula' => '1.017.000.111',
            'lat' => $nodo->lat, 'lng' => $nodo->lng, 'precision_m' => 15,
            'municipio' => 'Medellín, Antioquia', 'epp' => 'si',
            'foto' => $this->archivoJpg('selfie.jpg'),
            'colaborador' => ['nombre' => $nombre, 'nodo_id' => $nodo->id, 'cargo' => 'Monitor'],
        ]);
    }

    private function crearCaso(Componente $componente)
    {
        $usuario = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $componente);

        return $this->actingAs($usuario)->post(route('admin.turnos.derivaciones.store'), [
            'clave_formulario' => (string) Str::uuid(),
            'componente_id' => $componente->id,
            'descripcion' => 'Requiere traslado.',
            'remitente' => 'alcaldia',
            'ubicacion' => 'Cra. 65 #97-121',
            'comuna' => 5,
            'soporte' => $this->archivoPdf('oficio.pdf'),
        ]);
    }

    public function test_doc37_ca13_la_foto_de_turno_publica_de_basica_queda_en_basica_y_basica_la_ve(): void
    {
        // F1 / R8: sin contexto (vía pública), en la ventana y con DOS componentes con Documentos.
        $this->assertFalse(Documento::pertenenciaObligatoria());

        $this->marcarComoPublico($this->basica)->assertSessionHasNoErrors();

        $foto = Marcacion::withoutGlobalScopes()->sole()->foto()->withoutGlobalScopes()->sole();
        $this->assertSame($this->basica->id, $foto->componente_id);
        $this->assertSame('Turnos · Básica', $foto->carpeta->nombre);
        $this->assertSame($this->basica->id, $foto->carpeta->componente_id);

        $this->desde($this->basica);
        $this->assertNotNull(Documento::find($foto->id));
        $this->desde($this->calle);
        $this->assertNull(Documento::find($foto->id));
    }

    public function test_doc37_ca13_la_foto_publica_de_basica_en_una_carpeta_pendiente_no_pasa_a_calle(): void
    {
        $this->pendiente('Turnos · Básica');

        $this->marcarComoPublico($this->basica)->assertSessionHasNoErrors();

        $foto = Marcacion::withoutGlobalScopes()->sole()->foto()->withoutGlobalScopes()->sole();
        $this->assertSame($this->basica->id, $foto->componente_id);
    }

    public function test_doc37_ca13_la_foto_de_turno_no_duplica_la_carpeta_de_calle_de_antes_del_llenado(): void
    {
        $antes = $this->pendiente('Turnos · Calle');

        $this->marcarComoPublico($this->calle)->assertSessionHasNoErrors();

        $this->assertSame(1, Carpeta::withoutGlobalScopes()->where('nombre', 'Turnos · Calle')->count());
        $foto = Marcacion::withoutGlobalScopes()->sole()->foto()->withoutGlobalScopes()->sole();
        $this->assertSame($antes->id, $foto->carpeta_id);
        $this->assertSame($this->calle->id, $foto->componente_id);
    }

    public function test_doc37_ca13_el_soporte_de_derivacion_de_basica_queda_en_basica_y_basica_lo_ve(): void
    {
        // Con el contexto de OTRO componente: solo el componente explícito del caso lo deja en Básica.
        $this->desde($this->calle);
        $caso = new Derivacion(['dependencia_id' => $this->dependencia->id, 'componente_id' => $this->basica->id, 'numero' => 1, 'fecha_requerimiento' => now()->toDateString()]);
        $caso->setRelation('componente', $this->basica);

        $guardar = new ReflectionMethod(CasoDerivacionController::class, 'guardarSoporte');
        $soporte = $guardar->invoke(app(CasoDerivacionController::class), $caso, $this->archivoPdf('oficio.pdf'));
        $soporte = Documento::withoutGlobalScopes()->findOrFail($soporte->id);

        $this->assertSame($this->basica->id, $soporte->componente_id);
        $carpeta = Carpeta::withoutGlobalScopes()->findOrFail($soporte->carpeta_id);
        $this->assertSame('Derivaciones · Básica', $carpeta->nombre);
        $this->assertSame($this->basica->id, $carpeta->componente_id);

        $this->desde($this->basica);
        $this->assertNotNull(Documento::find($soporte->id));
        $this->desde($this->calle);
        $this->assertNull(Documento::find($soporte->id));
    }

    public function test_doc37_ca13_el_soporte_de_derivacion_no_duplica_la_carpeta_de_calle_de_antes_del_llenado(): void
    {
        $antes = $this->pendiente('Derivaciones · Calle');

        $this->crearCaso($this->calle)->assertSessionHasNoErrors();

        $this->assertSame(1, Carpeta::withoutGlobalScopes()->where('nombre', 'Derivaciones · Calle')->count());
        $soporte = Documento::withoutGlobalScopes()->where('nombre', 'like', 'Caso DC-%')->sole();
        $this->assertSame($antes->id, $soporte->carpeta_id);
        $this->assertSame($this->calle->id, $soporte->componente_id);
    }

    public function test_doc37_ca10_la_carpeta_cctv_de_basica_es_de_basica_con_el_grupo_de_su_componente(): void
    {
        $deCalle = CasoCctv::carpetaPara($this->calle);
        $deBasica = CasoCctv::carpetaPara($this->basica);

        $this->assertSame('Seguridad CCTV · Básica', $deBasica->nombre);
        $this->assertSame($this->basica->id, $deBasica->componente_id);
        $this->assertSame($this->basica->id, GrupoCustodia::withoutGlobalScopes()->find($deBasica->grupo_custodia_id)->componente_id);
        $this->assertNotSame($deCalle->grupo_custodia_id, $deBasica->grupo_custodia_id);
        $this->assertSame(2, GrupoCustodia::withoutGlobalScopes()->where('nombre', CasoCctv::GRUPO_CUSTODIA)->count());

        // Sin contexto, con dos componentes con Documentos: el soporte hereda el de la carpeta.
        $soporte = Documento::create(['dependencia_id' => $this->dependencia->id, 'carpeta_id' => $deBasica->id, 'nombre' => 'Soporte']);
        $this->assertSame($this->basica->id, $soporte->componente_id);
        $this->assertSame($deBasica->id, CasoCctv::carpetaPara($this->basica)->id);
    }

    public function test_doc37_ca10_la_carpeta_cctv_no_duplica_la_de_calle_ni_su_grupo_de_antes_del_llenado(): void
    {
        $grupo = GrupoCustodia::withoutGlobalScopes()->create(['dependencia_id' => $this->dependencia->id, 'componente_id' => $this->calle->id, 'nombre' => CasoCctv::GRUPO_CUSTODIA]);
        DB::table('grupos_custodia')->where('id', $grupo->id)->update(['componente_id' => null]);
        $antes = $this->pendiente('Seguridad CCTV · Calle', ['grupo_custodia_id' => $grupo->id]);

        $this->assertTrue(CasoCctv::carpetaPara($this->calle)->is($antes));
        $this->assertSame(1, Carpeta::withoutGlobalScopes()->where('nombre', 'Seguridad CCTV · Calle')->count());
        $this->assertSame(1, GrupoCustodia::withoutGlobalScopes()->count());
    }

    // ---- CLI-23: el resto del inventario (filas 4 a 11) y los tres puntos extra ----

    /** Ejecuta un método protegido de un controlador (la prueba no depende de la ruta ni del contexto). */
    private function ejecutar(string $controlador, string $metodo, mixed ...$args): mixed
    {
        return (new ReflectionMethod($controlador, $metodo))->invoke(app($controlador), ...$args);
    }

    private function casoDerivacion(Componente $componente): Derivacion
    {
        $caso = new Derivacion(['dependencia_id' => $this->dependencia->id, 'componente_id' => $componente->id, 'numero' => 7, 'fecha_requerimiento' => now()->toDateString(), 'nombre' => 'Ana']);

        return $caso->setRelation('componente', $componente);
    }

    private function casoDerivacionGuardado(): Derivacion
    {
        return Derivacion::create([
            'dependencia_id' => $this->dependencia->id, 'componente_id' => $this->basica->id, 'numero' => 8,
            'remitente' => 'alcaldia', 'entidad' => 'Alcaldía', 'descripcion' => 'Requiere traslado.',
            'ubicacion' => 'Parque', 'comuna' => 3, 'estado' => Derivacion::SOLUCIONADA,
            'fecha_requerimiento' => now()->toDateString(), 'hora_requerimiento' => '10:00',
            'atendida_at' => now(), 'tiempo_respuesta_min' => 85, 'cumplio_requerimiento' => true, 'nombre' => 'Ana', 'cedula' => '123',
        ]);
    }

    private function casoCctv(): CasoCctv
    {
        return CasoCctv::factory()->de($this->basica)->atendido()->create(['nombre' => 'Ana', 'cedula' => '123'])->setRelation('componente', $this->basica);
    }

    /** El documento y su carpeta son de Básica; Básica lo ve y Calle no. */
    private function afirmarEnBasica(Documento $creado, string $carpetaEsperada): void
    {
        $documento = Documento::withoutGlobalScopes()->findOrFail($creado->id);
        $this->assertSame($this->basica->id, $documento->componente_id);
        $carpeta = Carpeta::withoutGlobalScopes()->findOrFail($documento->carpeta_id);
        $this->assertSame($carpetaEsperada.' · Básica', $carpeta->nombre);
        $this->assertSame($this->basica->id, $carpeta->componente_id);

        $this->desde($this->basica);
        $this->assertNotNull(Documento::find($documento->id));
        $this->desde($this->calle);
        $this->assertNull(Documento::find($documento->id));
    }

    public function test_doc37_ca13_la_carpeta_de_derivaciones_de_basica_es_de_basica(): void
    {
        $this->desde($this->calle);

        $carpeta = Derivacion::carpetaPara($this->basica);

        $this->assertSame('Derivaciones · Básica', $carpeta->nombre);
        $this->assertSame($this->basica->id, $carpeta->componente_id);
        $this->assertTrue(Derivacion::carpetaPara($this->basica)->is($carpeta));
    }

    public function test_doc37_ca13_la_evidencia_publica_de_derivacion_de_basica_queda_en_basica_y_basica_la_ve(): void
    {
        $this->desde($this->calle);

        $evidencia = $this->ejecutar(DerivacionPublicaController::class, 'guardarEvidencia', $this->casoDerivacion($this->basica), 1, $this->archivoJpg());

        $this->afirmarEnBasica($evidencia, 'Derivaciones');
    }

    public function test_doc37_ca13_la_foto_publica_de_supervision_de_basica_queda_en_basica_y_basica_la_ve(): void
    {
        $this->desde($this->calle);
        $supervision = (new Supervision(['dependencia_id' => $this->dependencia->id, 'componente_id' => $this->basica->id, 'visita_at' => now(), 'supervisor_nombre' => 'Luis']))
            ->setRelation('componente', $this->basica);

        $foto = $this->ejecutar(SupervisionController::class, 'guardar', $supervision, 'foto_1', $this->archivoJpg());

        $this->afirmarEnBasica($foto, 'Supervisiones');
    }

    public function test_doc37_ca13_la_imagen_de_la_carga_masiva_de_basica_queda_en_basica_y_basica_la_ve(): void
    {
        $this->desde($this->calle);

        $imagen = $this->ejecutar(CargaMasivaCasosController::class, 'documento', $this->casoDerivacion($this->basica), $this->archivoJpg(), ['Caso DB-007 · Soporte', now(), 'Soporte']);

        $this->afirmarEnBasica($imagen, 'Derivaciones');
    }

    public function test_doc37_ca13_el_soporte_de_cctv_de_basica_queda_en_basica_y_basica_lo_ve(): void
    {
        $caso = $this->casoCctv();
        $this->desde($this->calle);

        $soporte = $this->ejecutar(CasoCctvController::class, 'guardarSoporte', $caso, $this->archivoPdf('soporte.pdf'));

        $this->afirmarEnBasica($soporte, 'Seguridad CCTV');
    }

    public function test_doc37_ca13_la_evidencia_publica_de_cctv_de_basica_queda_en_basica_y_basica_la_ve(): void
    {
        $caso = $this->casoCctv();
        $this->desde($this->calle);

        $evidencia = $this->ejecutar(CctvPublicoController::class, 'guardarEvidencia', $caso, 1, $this->archivoJpg());

        $this->afirmarEnBasica($evidencia, 'Seguridad CCTV');
    }

    public function test_doc37_ca13_la_evidencia_cargada_desde_la_ficha_queda_en_el_componente_del_caso(): void
    {
        $usuario = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->basica);
        $this->actingAs($usuario);
        $peticion = fn (int $n) => Request::create('/', 'POST', [], [], ["evidencia{$n}" => $this->archivoJpg()]);

        // Carpetas de antes del llenado (sin componente) y sin contexto: solo el componente del caso lo resuelve.
        $this->pendiente('Derivaciones · Básica');
        CasoCctv::carpetaPara($this->basica);
        DB::table('carpetas')->where('nombre', 'Seguridad CCTV · Básica')->update(['componente_id' => null]);

        $derivacion = $this->casoDerivacionGuardado();
        app(EvidenciaFichaController::class)->derivacion($peticion(2), $derivacion, 2);
        $cctv = $this->casoCctv();
        app(EvidenciaFichaController::class)->cctv($peticion(3), $cctv, 3);

        foreach ([$derivacion->fresh()->evidencia2_documento_id, $cctv->fresh()->evidencia3_documento_id] as $id) {
            $this->assertSame($this->basica->id, Documento::withoutGlobalScopes()->findOrFail($id)->componente_id);
            $this->desde($this->basica);
            $this->assertNotNull(Documento::find($id));
            $this->desde($this->calle);
            $this->assertNull(Documento::find($id));
        }
    }

    public function test_doc37_ca13_con_dos_componentes_con_documentos_y_sin_contexto_no_se_lanza_excepcion(): void
    {
        // Vía pública / consola / cola: carpetas de antes del llenado (sin componente) y nada «de dónde heredar».
        $this->pendiente('Derivaciones · Básica');
        $this->pendiente('Supervisiones · Básica');
        $this->pendiente('Seguridad CCTV · Básica');

        $supervision = (new Supervision(['dependencia_id' => $this->dependencia->id, 'componente_id' => $this->basica->id, 'visita_at' => now(), 'supervisor_nombre' => 'Luis']))
            ->setRelation('componente', $this->basica);

        $documentos = [
            $this->ejecutar(DerivacionPublicaController::class, 'guardarEvidencia', $this->casoDerivacion($this->basica), 1, $this->archivoJpg()),
            $this->ejecutar(SupervisionController::class, 'guardar', $supervision, 'foto_1', $this->archivoJpg()),
            $this->ejecutar(CargaMasivaCasosController::class, 'documento', $this->casoDerivacion($this->basica), $this->archivoJpg(), ['Soporte', now(), 'Soporte']),
            $this->ejecutar(CasoCctvController::class, 'guardarSoporte', $this->casoCctv(), $this->archivoPdf('s.pdf')),
            $this->ejecutar(CctvPublicoController::class, 'guardarEvidencia', $this->casoCctv(), 1, $this->archivoJpg()),
        ];

        foreach ($documentos as $documento) {
            $this->assertSame($this->basica->id, Documento::withoutGlobalScopes()->findOrFail($documento->id)->componente_id);
        }
    }

    public function test_doc37_ca13_la_foto_de_supervision_no_duplica_la_carpeta_de_calle_de_antes_del_llenado(): void
    {
        $antes = $this->pendiente('Supervisiones · Calle');
        $supervision = (new Supervision(['dependencia_id' => $this->dependencia->id, 'componente_id' => $this->calle->id, 'visita_at' => now(), 'supervisor_nombre' => 'Luis']))
            ->setRelation('componente', $this->calle);

        $foto = $this->ejecutar(SupervisionController::class, 'guardar', $supervision, 'foto_1', $this->archivoJpg());

        $this->assertSame(1, Carpeta::withoutGlobalScopes()->where('nombre', 'Supervisiones · Calle')->count());
        $this->assertSame($antes->id, $foto->carpeta_id);
        $this->assertSame($this->calle->id, Documento::withoutGlobalScopes()->findOrFail($foto->id)->componente_id);
    }

    public function test_doc37_ca13_la_evidencia_publica_de_derivacion_no_duplica_la_carpeta_de_calle_de_antes_del_llenado(): void
    {
        $antes = $this->pendiente('Derivaciones · Calle');

        $evidencia = $this->ejecutar(DerivacionPublicaController::class, 'guardarEvidencia', $this->casoDerivacion($this->calle), 1, $this->archivoJpg());

        $this->assertSame(1, Carpeta::withoutGlobalScopes()->where('nombre', 'Derivaciones · Calle')->count());
        $this->assertSame($antes->id, $evidencia->carpeta_id);
        $this->assertSame($this->calle->id, Documento::withoutGlobalScopes()->findOrFail($evidencia->id)->componente_id);
    }
}
