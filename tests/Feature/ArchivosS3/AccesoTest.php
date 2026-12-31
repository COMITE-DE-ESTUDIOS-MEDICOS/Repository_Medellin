<?php

namespace Tests\Feature\ArchivosS3;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Models\Auditoria;
use App\Models\Carpeta;
use App\Models\CasoCctv;
use App\Models\Cierre;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Derivacion;
use App\Models\Documento;
use App\Models\EnlaceCarga;
use App\Models\EnlaceTurno;
use App\Models\Marcacion;
use App\Models\Nodo;
use App\Models\PuntoCritico;
use App\Models\Sede;
use App\Models\Supervision;
use App\Models\TipoTurno;
use App\Models\User;
use App\Models\UsuarioHc;
use App\Services\AlmacenamientoDocumentos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;
use ZipArchive;

/** DOC-39, CA-43: acceso, auditoría y direcciones con los archivos en un disco como S3. */
class AccesoTest extends TestCase
{
    use DiscoComoS3, RefreshDatabase;

    private const CEDULA = '1017000111';

    private const BUCKET = 'documenta-bucket-de-pruebas';

    /** Lo que delataría una dirección del bucket. */
    private const HUELLAS = [self::BUCKET, 'amazonaws.com', 'X-Amz-', 's3://'];

    private Dependencia $dependencia;

    private Componente $calle;

    private Nodo $nodo;

    private Colaborador $persona;

    private User $coordinador;

    /** @var array<string, string> token de cada tipo de enlace de turno */
    private array $tokens = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['filesystems.disks.s3.bucket' => self::BUCKET, 'filesystems.disks.s3.region' => 'us-east-2']);
        $this->usarDiscoComoS3();
        Notification::fake();
        Carbon::setTestNow(Carbon::today()->setTime(11, 0));

        $this->dependencia = Dependencia::factory()->create();
        $this->calle = Componente::factory()->create([
            'dependencia_id' => $this->dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle',
            'modulos' => array_keys(Componente::MODULOS),
            'config' => ['cargos' => ['Educador', 'Apoyo al control territorial'], 'cargos_supervision' => ['Apoyo al control territorial']],
        ]);
        $this->nodo = Nodo::factory()->conZona()->create(['componente_id' => $this->calle->id, 'nombre' => 'Nodo 2']);
        $this->persona = Colaborador::factory()->en($this->calle, $this->nodo)->create([
            'documento' => self::CEDULA, 'cargo' => 'Apoyo al control territorial',
        ]);
        $this->coordinador = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->calle);

        foreach (['turno', 'derivacion', 'supervision', 'seguridad_cctv'] as $tipo) {
            $this->tokens[$tipo] = EnlaceTurno::generarToken();
            EnlaceTurno::factory()->de($this->calle)->conToken($this->tokens[$tipo])->create(['tipo' => $tipo]);
        }
    }

    public function test_ca43_ninguna_pantalla_redireccion_excel_ni_zip_lleva_una_direccion_del_bucket(): void
    {
        $d = $this->datos();
        $this->assertRespuestasLimpias($d['redirecciones']);

        $pantallas = [
            route('documentos.index'),
            route('documentos.index', ['carpeta' => $d['carpeta']->uuid]),
            route('documentos.show', $d['documento']),
            route('documentos.edit', $d['documento']),
            route('documentos.previsualizar', $d['documento']),
            route('admin.enlaces.index'),
            route('admin.turnos.derivaciones.index'),
            route('admin.turnos.derivaciones.show', $d['derivacion']),
            route('admin.turnos.cctv.index'),
            route('admin.turnos.cctv.reporte'),
            route('admin.turnos.cctv.show', $d['caso']),
            route('admin.turnos.supervisiones.index'),
            route('admin.turnos.supervisiones.show', $d['supervision']),
            route('usuarios-hc.index'),
            route('usuarios-hc.show', $d['ficha']),
            route('ingresos-egresos.index'),
            route('auditoria.index'),
        ];

        foreach ($pantallas as $url) {
            $respuesta = $this->como($this->coordinador)->get($url);
            $this->assertSame(200, $respuesta->getStatusCode(), $url);
            $this->assertSinBucket($respuesta, $url);
        }

        foreach ($this->descargas($d) as $que => [$actor, $url]) {
            $this->assertSinBucket($this->como($actor)->get($url)->assertOk(), $que);
        }

        // El Excel solo (sin ZIP) de cada reporte.
        $exportaciones = [
            'admin.turnos.derivaciones.exportar', 'admin.turnos.supervisiones.exportar',
            'admin.turnos.cctv.exportar', 'admin.turnos.marcaciones.exportar',
        ];

        foreach ($exportaciones as $ruta) {
            $this->assertSinBucket($this->como($this->coordinador)->get(route($ruta))->assertOk(), $ruta);
        }

        // Vía pública: las pantallas y el JSON que da la dirección del soporte.
        $this->como(null);
        $this->assertSinBucket($this->get(route('envio.formulario', ['token' => $d['tokenCarga']]))->assertOk(), 'enviar');
        $this->assertSinBucket($this->get(route('turno.enlace', ['token' => $this->tokens['turno']]))->assertOk(), 't');
        $this->assertSinBucket($this->get(route('derivacion.enlace', ['token' => $this->tokens['derivacion']]))->assertOk(), 'd');
        $this->assertSinBucket($this->get(route('supervision.enlace', ['token' => $this->tokens['supervision']]))->assertOk(), 's');
        $this->assertSinBucket($this->get(route('cctv.enlace', ['token' => $this->tokens['seguridad_cctv']]))->assertOk(), 'c');

        foreach (['derivacion' => $d['derivacion'], 'cctv' => $d['caso']] as $via => $caso) {
            $respuesta = $this->consultarCaso($via, $caso->numero);
            $this->assertStringStartsWith(url('/'), $respuesta->json('soporte.url'));
            $this->assertSinBucket($respuesta, "{$via}.caso");
        }
    }

    public function test_ca43_el_aviso_de_que_no_se_pudo_abrir_no_lleva_una_direccion_del_bucket(): void
    {
        $d = $this->datos();
        $descargas = array_map(fn (array $x): array => [$x[0], $x[1]], $this->descargas($d));
        // Los ZIP se arman con varios archivos: su aviso se prueba en CA-42 y CA-44.
        $descargas = array_filter($descargas, fn (string $que): bool => ! str_starts_with($que, 'ZIP'), ARRAY_FILTER_USE_KEY);
        $this->fallaAlLeerEnS3();

        foreach ($descargas as $que => [$actor, $url]) {
            $respuesta = $this->como($actor)->get($url);
            $this->assertSame(503, $respuesta->getStatusCode(), $que);
            $this->assertSinBucket($respuesta, $que);
        }
    }

    public function test_ca43_con_permiso_se_recibe_el_archivo_y_queda_la_misma_auditoria_que_en_local(): void
    {
        $d = $this->datos();
        // Las que hoy dejan auditoría. Las demás solo se comparan con lo que pasa en local.
        $auditadas = [
            'descargar documento' => AccionAuditoria::DocumentoDescargado,
            'descargar versión' => AccionAuditoria::DocumentoDescargado,
            'ZIP de carpeta' => AccionAuditoria::CarpetaDescargada,
            'foto de derivación' => AccionAuditoria::DerivacionFotoAbierta,
            'archivo de CCTV' => AccionAuditoria::CasoCctvArchivoAbierto,
            'ZIP de CCTV' => AccionAuditoria::CasoCctvImagenesDescargadas,
            'foto de Usuarios HC' => AccionAuditoria::UsuarioHcFotoVista,
            'archivo de cierre' => AccionAuditoria::CierreDescargado,
        ];
        $pedir = function () use ($d): array {
            $resultado = [];

            foreach ($this->descargas($d) as $que => [$actor, $url]) {
                $antes = Auditoria::max('id') ?? 0;
                $respuesta = $this->como($actor)->get($url);
                $resultado[$que] = [
                    'estado' => $respuesta->getStatusCode(),
                    'contenido' => $this->partes($this->cuerpo($respuesta)),
                    'auditoria' => Auditoria::where('id', '>', $antes)->orderBy('id')->get()->map(fn (Auditoria $a): array => [
                        $a->getRawOriginal('accion'), $a->user_id, $a->auditable_id,
                    ])->all(),
                ];
            }

            return $resultado;
        };

        $conS3 = $pedir();
        $this->pasarALocal();
        $conLocal = $pedir();

        foreach ($conS3 as $que => $r) {
            $this->assertSame(200, $r['estado'], $que);
            $this->assertNotSame([''], array_values($r['contenido']), $que);
            $this->assertEquals($conLocal[$que], $r, $que);
        }

        foreach ($auditadas as $que => $accion) {
            $this->assertContains($accion->value, array_column($conS3[$que]['auditoria'], 0), $que);
        }
    }

    public function test_ca43_sin_permiso_no_hay_archivo_ni_auditoria_igual_que_en_local(): void
    {
        $d = $this->datos();

        $otra = Dependencia::factory()->create();
        $ajeno = $this->usuarioCon(RolDependencia::Coordinacion, $otra, Componente::factory()->create([
            'dependencia_id' => $otra->id, 'modulos' => array_keys(Componente::MODULOS),
        ]));
        $lectura = $this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->calle);
        $editor = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->calle);

        $descargas = $this->descargas($d);
        $conSesion = array_filter($descargas, fn (array $x): bool => $x[0] !== null);
        // Los dos ZIP de reporte no son de un registro: quien es de otra dependencia baja el suyo, vacío.
        $reportes = ['ZIP de derivaciones', 'ZIP de CCTV'];
        $intentos = [];

        foreach ($conSesion as $que => [, $url]) {
            $intentos["sin sesión: {$que}"] = [null, $url];

            if (! in_array($que, $reportes, true)) {
                $intentos["otra dependencia: {$que}"] = [$ajeno, $url];
            }
        }

        $soloGestion = ['descargar versión', 'archivo de CCTV', 'ZIP de CCTV'];
        foreach ([...$soloGestion, 'foto de derivación', 'ZIP de derivaciones'] as $que) {
            $intentos["lectura: {$que}"] = [$lectura, $conSesion[$que][1]];
        }
        foreach (['supervisiones.exportar', 'derivaciones.exportar', 'cctv.exportar'] as $ruta) {
            $intentos["lectura: {$ruta}"] = [$lectura, route("admin.turnos.{$ruta}")];
        }
        foreach ($soloGestion as $que) {
            $intentos["edición: {$que}"] = [$editor, $conSesion[$que][1]];
        }

        // Los enlaces firmados: sin firma, con la firma cambiada o vencida.
        foreach (array_diff_key($descargas, $conSesion) as $que => [, $url]) {
            $intentos["sin firma: {$que}"] = [null, Str::before($url, '?')];
            $intentos["firma cambiada: {$que}"] = [null, $url.'0'];
        }
        $intentos['vencido: PDF del Excel'] = [null, URL::temporarySignedRoute('derivaciones.archivo', now()->subMinute(), ['documento' => $d['pdfDelExcel']])];

        $pedir = function () use ($intentos, $ajeno, $conSesion, $reportes): array {
            $estados = [];

            foreach ($reportes as $que) {
                $respuesta = $this->como($ajeno)->get($conSesion[$que][1]);
                $estados[$que] = $respuesta->getStatusCode();
                $this->assertSame(200, $estados[$que], $que);
                $archivos = array_filter(array_keys($this->partes($this->cuerpo($respuesta))), fn (string $n): bool => preg_match('/\.(pdf|jpe?g)$/i', $n) === 1);
                $this->assertSame([], $archivos, "otra dependencia: {$que}");
            }

            foreach ($intentos as $que => [$actor, $url]) {
                $antes = Auditoria::count();
                $respuesta = $this->como($actor)->get($url);
                $estados[$que] = $respuesta->getStatusCode();

                $this->assertContains($estados[$que], $actor === null && str_starts_with($que, 'sin sesión') ? [302] : [403, 404], $que);
                $this->assertNotInstanceOf(BinaryFileResponse::class, $respuesta->baseResponse, $que);
                $this->assertNotInstanceOf(StreamedResponse::class, $respuesta->baseResponse, $que);
                $this->assertStringNotContainsString('%PDF', (string) $respuesta->getContent(), $que);
                $this->assertSame($antes, Auditoria::count(), $que);
                $this->assertSinBucket($respuesta, $que);
            }

            return $estados;
        };

        $conS3 = $pedir();
        $this->pasarALocal();

        $this->assertSame($pedir(), $conS3);
    }

    public function test_ca43_las_direcciones_de_los_qr_y_de_la_via_publica_son_las_mismas_con_local_y_con_s3(): void
    {
        $d = $this->datos();

        $direcciones = function () use ($d): array {
            $qr = [];

            foreach (EnlaceTurno::withoutGlobalScopes()->orderBy('id')->get() as $enlace) {
                foreach (['admin.turnos.enlaces.show', 'admin.turnos.enlaces.imprimir'] as $ruta) {
                    $html = $this->como($this->coordinador)->get(route($ruta, $enlace))->assertOk()->getContent();
                    $this->assertSame(1, preg_match('/data-qr="([^"]+)"/', $html, $m), "{$ruta} {$enlace->tipo}");
                    $qr["{$enlace->tipo} {$ruta}"] = $m[1];
                }

                $qr[$enlace->tipo] = $enlace->url();
            }

            $this->como(null);
            $paginas = [];

            foreach (['t' => 'turno', 'd' => 'derivacion'] as $prefijo => $tipo) {
                $html = $this->get("/{$prefijo}/{$this->tokens[$tipo]}")->assertOk()->getContent();
                preg_match_all('#https?://[^"\'\s<>]*/'.$prefijo.'/[A-Za-z0-9/]+#', $html, $m);
                $this->assertNotEmpty($m[0], $prefijo);
                $paginas[$prefijo] = $m[0];
            }

            return [
                'qr' => $qr,
                'paginas' => $paginas,
                'carga' => EnlaceCarga::withoutGlobalScopes()->sole()->url(),
                'soporte' => $this->consultarCaso('derivacion', $d['derivacion']->numero)->json('soporte.url'),
            ];
        };

        $conS3 = $direcciones();
        $this->pasarALocal();

        $this->assertSame($direcciones(), $conS3);
        $this->assertSame(url('t/'.$this->tokens['turno']), $conS3['qr']['turno']);
        $this->assertSame(url('d/'.$this->tokens['derivacion']), $conS3['qr']['derivacion']);
        $this->assertStringStartsWith(url("d/{$this->tokens['derivacion']}/soporte/"), $conS3['soporte']);
    }

    /*
    |--------------------------------------------------------------------------
    | Ayudas
    |--------------------------------------------------------------------------
    */

    /** Un archivo de cada clase, subido por donde se sube de verdad. */
    private function datos(): array
    {
        $redirecciones = [];
        $enviar = function (User $actor, string $url, array $datos) use (&$redirecciones): TestResponse {
            return $redirecciones[] = $this->como($actor)->post($url, $datos)->assertRedirect()->assertSessionHasNoErrors();
        };

        $carpeta = Carpeta::create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Evidencias']);
        $enviar($this->coordinador, route('documentos.store'), [
            'nombre' => 'Acta', 'carpeta_id' => $carpeta->id, 'archivo' => $this->archivoPdf('acta.pdf', 'PRIMERA'),
        ]);
        $documento = Documento::latest('id')->firstOrFail();
        $enviar($this->coordinador, route('documentos.versiones.store', $documento), [
            'archivo' => $this->archivoPdf('acta.pdf', 'SEGUNDA'),
        ]);

        $enviar($this->coordinador, route('admin.enlaces.store'), [
            'carpeta_id' => $carpeta->id, 'proposito' => 'Recibir actas', 'remitente_nombre' => 'Remitente de prueba',
            'expira_at' => now()->addWeek()->toDateString(), 'max_usos' => 5,
        ]);
        $tokenCarga = EnlaceCarga::withoutGlobalScopes()->sole()->token();

        $enviar($this->coordinador, route('admin.turnos.derivaciones.store'), [
            'clave_formulario' => (string) Str::uuid(), 'componente_id' => $this->calle->id,
            'descripcion' => 'Requiere traslado.', 'remitente' => 'alcaldia', 'ubicacion' => 'Parque de Castilla', 'comuna' => 5,
            'soporte' => $this->archivoPdf('oficio.pdf', 'OFICIO'),
        ]);
        $derivacion = Derivacion::withoutGlobalScopes()->sole();
        $foto = Documento::factory()->create(['dependencia_id' => $this->dependencia->id]);
        app(AlmacenamientoDocumentos::class)->guardarVersion($foto, $this->jpg());
        $derivacion->update(['evidencia1_documento_id' => $foto->id]);
        $pdfDelExcel = Documento::withoutGlobalScopes()->findOrFail($derivacion->soporte_documento_id)->uuid;

        $enviar($this->coordinador, route('admin.turnos.cctv.store'), [
            'clave_formulario' => (string) Str::uuid(), 'entidad' => 'policia',
            'requerido_at' => now()->subHour()->format('Y-m-d\TH:i'), 'cedula_asignado' => self::CEDULA,
            'nodo_id' => $this->nodo->id, 'descripcion' => 'Persona sospechosa.', 'ubicacion' => 'Cra. 65', 'comuna' => 5,
            'soporte' => $this->jpg(),
        ]);
        $caso = CasoCctv::withoutGlobalScopes()->sole();

        $enviar($this->coordinador, route('usuarios-hc.store'), [
            'tipo_documento' => 'CC', 'numero_documento' => '5005', 'primer_nombre' => 'Luz', 'primer_apellido' => 'Pérez',
            'foto' => $this->jpg(),
        ]);
        $ficha = UsuarioHc::withoutGlobalScopes()->sole();

        $cierre = Cierre::factory()->en(Sede::factory()->en($this->calle)->create())->create();

        // Turno abierto para consultar casos por el enlace, y una supervisión con fotos.
        Marcacion::factory()->de($this->persona)->create(['marcada_at' => now()->subHours(3)]);
        $dinamizador = Colaborador::factory()->en($this->calle, $this->nodo)->create(['documento' => '2001', 'cargo' => 'Educador']);
        Marcacion::factory()->de($dinamizador)->create(['marcada_at' => now()->subHours(2)]);
        $punto = PuntoCritico::create(['componente_id' => $this->calle->id, 'nombre' => 'Parque Bolívar', 'activo' => true]);
        $turno = TipoTurno::create([
            'componente_id' => $this->calle->id, 'codigo' => 'N1', 'nombre' => 'Mañana', 'es_turno' => true,
            'hora_inicio' => '05:00', 'hora_fin' => '12:30', 'horas_nomina' => 7, 'activo' => true,
        ]);
        $this->como(null);
        $redirecciones[] = $this->post(route('supervision.registrar', ['token' => $this->tokens['supervision']]), [
            'cedula' => self::CEDULA, 'punto_critico_id' => $punto->id, 'nodo_id' => $this->nodo->id,
            'fecha_visita' => now()->toDateString(), 'hora_visita' => '10:15', 'dinamizador1' => '2001',
            'tipo_turno_id' => $turno->id, 'descripcion_punto' => 'Consumo activo.',
            ...array_fill_keys(array_keys(Supervision::CRITERIOS), 5),
            'calificacion_global' => 4, 'incidencia' => 'leve', 'casos_escalados' => 'no', 'recomendaciones' => 'Ninguna.',
            'evidencia1' => $this->jpg(), 'evidencia2' => $this->jpg(),
            'lat' => 6.2547, 'lng' => -75.5655, 'precision_m' => 12, 'municipio' => 'Medellín',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $supervision = Supervision::withoutGlobalScopes()->sole();

        return compact('carpeta', 'documento', 'derivacion', 'caso', 'ficha', 'cierre', 'supervision', 'tokenCarga', 'pdfDelExcel', 'redirecciones');
    }

    /**
     * Todo lo que entrega un archivo, con quién lo puede pedir (null: enlace firmado, sin sesión).
     *
     * @return array<string, array{?User, string}>
     */
    private function descargas(array $d): array
    {
        $c = $this->coordinador;
        $version = $d['documento']->versiones()->where('numero', 1)->firstOrFail();

        return [
            'descargar documento' => [$c, route('documentos.descargar', $d['documento'])],
            'descargar versión' => [$c, route('documentos.versiones.descargar', [$d['documento'], $version])],
            'vista previa' => [$c, route('documentos.previsualizar', $d['documento'])],
            'ZIP de carpeta' => [$c, route('carpetas.descargar', $d['carpeta'])],
            'foto de derivación' => [$c, route('admin.turnos.derivaciones.foto', [$d['derivacion'], 1])],
            'ZIP de derivaciones' => [$c, route('admin.turnos.derivaciones.fotos')],
            'archivo de CCTV' => [$c, route('admin.turnos.cctv.archivo', [$d['caso'], 'soporte'])],
            'ZIP de CCTV' => [$c, route('admin.turnos.cctv.imagenes')],
            'foto de Usuarios HC' => [$c, route('usuarios-hc.foto', $d['ficha'])],
            'archivo de cierre' => [$c, route('ingresos-egresos.cierres.descargar', $d['cierre']->id)],
            'PDF del Excel' => [null, URL::temporarySignedRoute('derivaciones.archivo', now()->addDay(), ['documento' => $d['pdfDelExcel']])],
            'soporte de derivación por el enlace' => [null, $this->consultarCaso('derivacion', $d['derivacion']->numero)->json('soporte.url')],
            'soporte de CCTV por el enlace' => [null, $this->consultarCaso('cctv', $d['caso']->numero)->json('soporte.url')],
        ];
    }

    private function consultarCaso(string $via, int $numero): TestResponse
    {
        $token = $this->tokens[$via === 'cctv' ? 'seguridad_cctv' : 'derivacion'];

        return $this->como(null)->postJson(route("{$via}.caso", ['token' => $token]), ['cedula' => self::CEDULA, 'numero' => (string) $numero])->assertOk();
    }

    /** Cada petición, con su propia sesión: nada se hereda de la persona anterior. */
    private function como(?User $usuario): static
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        return $usuario ? $this->actingAs($usuario) : $this;
    }

    /** Los mismos archivos en el disco `local`, para pedir lo mismo como hoy. */
    private function pasarALocal(): void
    {
        Storage::fake('local');

        foreach (Storage::disk('s3')->allFiles() as $ruta) {
            Storage::disk('local')->put($ruta, Storage::disk('s3')->get($ruta));
        }

        config(['repositorio.disco' => 'local']);
    }

    private function cuerpo(TestResponse $respuesta): string
    {
        return match (true) {
            $respuesta->baseResponse instanceof BinaryFileResponse => (string) file_get_contents($respuesta->baseResponse->getFile()->getPathname()),
            $respuesta->baseResponse instanceof StreamedResponse => $respuesta->streamedContent(),
            default => (string) $respuesta->getContent(),
        };
    }

    /**
     * El cuerpo; si es un ZIP o un Excel, cada entrada (y las del Excel de dentro).
     *
     * @return array<string, string>
     */
    private function partes(string $cuerpo, string $prefijo = ''): array
    {
        if (! str_starts_with($cuerpo, 'PK')) {
            return [$prefijo => $cuerpo];
        }

        $ruta = tempnam(sys_get_temp_dir(), 'acceso');
        file_put_contents($ruta, $cuerpo);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($ruta));
        $partes = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $nombre = $zip->getNameIndex($i);
            $partes += $this->partes((string) $zip->getFromIndex($i), "{$prefijo}/{$nombre}");
        }

        $zip->close();
        @unlink($ruta);

        return $partes;
    }

    private function assertSinBucket(TestResponse $respuesta, string $que): void
    {
        $partes = $this->partes($this->cuerpo($respuesta)) + ['cabeceras' => (string) $respuesta->baseResponse->headers];

        foreach ($partes as $nombre => $texto) {
            foreach (self::HUELLAS as $huella) {
                // Sin assertStringNotContainsString: al fallar volcaría la página o los bytes enteros.
                $this->assertFalse(stripos($texto, $huella) !== false, "{$que} {$nombre} lleva «{$huella}».");
            }
        }
    }

    private function assertRespuestasLimpias(array $respuestas): void
    {
        foreach ($respuestas as $i => $respuesta) {
            $this->assertSinBucket($respuesta, "redirección {$i}");
        }
    }

    private function jpg(): UploadedFile
    {
        $imagen = imagecreatetruecolor(40, 40);
        imagefill($imagen, 0, 0, imagecolorallocate($imagen, 200, 30, 30));
        ob_start();
        imagejpeg($imagen);

        return $this->archivo('foto.jpg', (string) ob_get_clean(), 'image/jpeg');
    }
}
