<?php

namespace Tests\Feature\ArchivosS3;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Http\Controllers\Admin\Turnos\CargaMasivaCasosController as Carga;
use App\Models\CasoCctv;
use App\Models\Cierre;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Derivacion;
use App\Models\Documento;
use App\Models\EnlaceTurno;
use App\Models\Marcacion;
use App\Models\Nodo;
use App\Models\PuntoCritico;
use App\Models\Sede;
use App\Models\Supervision;
use App\Models\TipoTurno;
use App\Models\User;
use App\Models\UsuarioHc;
use App\Support\Xlsx;
use Database\Factories\CierreFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

/**
 * DOC-39 (ARC-08, CA-41): fotos, casos y fichas con los archivos en un disco como S3.
 * Cada archivo se abre por donde lo abre una persona y se compara su contenido.
 */
class FotosYCasosTest extends TestCase
{
    use DiscoComoS3, RefreshDatabase;

    private const CEDULA = '1017000111';

    private Dependencia $dependencia;

    private Componente $calle;

    private Nodo $nodo;

    private Colaborador $persona;

    private User $coordinador;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usarDiscoComoS3();
        Storage::fake('local');
        Notification::fake();
        Carbon::setTestNow(Carbon::today()->setTime(11, 0));

        $this->dependencia = Dependencia::factory()->create();
        $this->calle = Componente::factory()->create([
            'dependencia_id' => $this->dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle',
            'config' => ['cargos' => ['Educador', 'Apoyo al control territorial'], 'cargos_supervision' => ['Apoyo al control territorial']],
        ]);
        $this->nodo = Nodo::factory()->conZona()->create(['componente_id' => $this->calle->id, 'nombre' => 'Nodo 2']);
        $this->persona = Colaborador::factory()->en($this->calle, $this->nodo)->create([
            'documento' => self::CEDULA, 'nombre' => 'José Amaya Pérez', 'cargo' => 'Apoyo al control territorial',
        ]);
        $this->coordinador = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->calle);
    }

    public function test_ca41_la_foto_de_turno_marcada_por_el_enlace_se_abre_identica(): void
    {
        $token = $this->enlace('turno');
        $foto = $this->imagen(1);

        $this->post(route('turno.marcar', ['token' => $token]), [
            'cedula' => self::CEDULA, 'lat' => 6.2476, 'lng' => -75.5658, 'precision_m' => 15,
            'municipio' => 'Medellín, Antioquia', 'epp' => 'si', 'foto' => $this->archivo('selfie.jpg', $foto, 'image/jpeg'),
        ])->assertSessionHasNoErrors()->assertSessionHas('turno.marcado.tipo', 'Entrada');

        $documento = Marcacion::withoutGlobalScopes()->sole()->foto;

        $this->assertSeAbreDelRepositorio($this->coordinador, $documento, $foto);
        $this->assertNadaEnElDiscoLocal();
    }

    public function test_ca41_derivaciones_soporte_de_la_oficina_y_evidencias_del_enlace_se_abren_y_los_del_excel_tambien(): void
    {
        $this->enTurno();
        $token = $this->enlace('derivacion');
        $pdf = "%PDF-1.4\n% oficio de la derivacion\n%%EOF\n";
        $fotos = [1 => $this->imagen(1), 2 => $this->imagen(2), 3 => $this->imagen(3)];

        $this->actingAs($this->coordinador)->post(route('admin.turnos.derivaciones.store'), [
            'clave_formulario' => (string) Str::uuid(), 'componente_id' => $this->calle->id,
            'descripcion' => 'Habitante de calle requiere traslado.', 'remitente' => 'alcaldia',
            'ubicacion' => 'Parque de Castilla', 'comuna' => 5,
            'soporte' => $this->archivo('oficio.pdf', $pdf, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $caso = Derivacion::withoutGlobalScopes()->sole();

        // El soporte, como lo ve la persona de campo: URL firmada de Documenta.
        $url = $this->postJson(route('derivacion.caso', ['token' => $token]), ['cedula' => self::CEDULA, 'numero' => (string) $caso->numero])
            ->assertOk()->json('soporte.url');
        $this->assertSame($pdf, $this->get($url)->assertOk()->streamedContent());

        $this->post(route('derivacion.atender', ['token' => $token]), [
            'cedula' => self::CEDULA, 'numero' => (string) $caso->numero, 'nodo_id' => $this->nodo->id,
            'gestion_realizada' => 'Se trasladó a la persona al centro día.', 'cumplio_requerimiento' => '1',
            'evidencia1' => $this->archivo('1.jpg', $fotos[1], 'image/jpeg'),
            'evidencia2' => $this->archivo('2.jpg', $fotos[2], 'image/jpeg'),
            'evidencia3' => $this->archivo('3.jpg', $fotos[3], 'image/jpeg'),
        ])->assertSessionHasNoErrors();

        $caso->refresh();
        $this->assertFichaDeDerivacionAbre($caso, [$pdf, ...$fotos]);

        // Los enlaces que van dentro del Excel.
        $hoja = $this->hojaDelExcelDeDerivaciones();

        foreach ([1, 2, 3] as $n) {
            $enlace = route('admin.turnos.derivaciones.foto', [$caso, $n]);
            $this->assertStringContainsString($enlace, $hoja);
            $this->assertSame($fotos[$n], $this->actingAs($this->coordinador)->get($enlace)->assertOk()->getContent());
        }

        $this->assertSame(1, preg_match('#https?://[^"<\s]*derivaciones/archivo/[^"<\s]+#', $hoja, $firmado));
        $this->app['auth']->forgetGuards();
        $this->assertSame($pdf, $this->get($firmado[0])->assertOk()->streamedContent());
        $this->assertNadaEnElDiscoLocal();
    }

    public function test_ca41_derivaciones_las_evidencias_cargadas_desde_la_ficha_se_abren(): void
    {
        $caso = Derivacion::create([
            'dependencia_id' => $this->dependencia->id, 'componente_id' => $this->calle->id, 'numero' => 1,
            'remitente' => 'alcaldia', 'entidad' => 'Alcaldía', 'descripcion' => 'Requiere traslado.',
            'ubicacion' => 'Parque de Castilla', 'estado' => Derivacion::SOLUCIONADA,
            'fecha_requerimiento' => now()->toDateString(), 'hora_requerimiento' => '10:00',
            'atendida_at' => now(), 'tiempo_respuesta_min' => 60, 'cumplio_requerimiento' => true,
            'nombre' => 'José Amaya Pérez', 'cedula' => self::CEDULA,
        ]);
        $fotos = [1 => $this->imagen(1), 2 => $this->imagen(2), 3 => $this->imagen(3)];

        foreach ($fotos as $n => $foto) {
            $this->actingAs($this->coordinador)->post(route('admin.turnos.derivaciones.evidencia', [$caso, $n]), [
                "evidencia{$n}" => $this->archivo("{$n}.jpg", $foto, 'image/jpeg'),
            ])->assertSessionHasNoErrors()->assertSessionHas('exito');
        }

        $this->assertFichaDeDerivacionAbre($caso->refresh(), [null, ...$fotos]);
        $this->assertNadaEnElDiscoLocal();
    }

    public function test_ca41_derivaciones_las_imagenes_de_la_carga_masiva_se_abren(): void
    {
        Carbon::setTestNow('2026-11-17 10:00:00');
        $pngs = [$this->imagen(1, 'png'), $this->imagen(2, 'png'), $this->imagen(3, 'png'), $this->imagen(4, 'png')];

        // Las 14 columnas de texto y, en las 4 siguientes, las imágenes flotantes: soporte y evidencias.
        $fila = [
            'calle', 'Habitante de calle requiere traslado.', 'alcaldia', null, 5, 'Parque de Castilla',
            '13/11/2026 14:30', '13/11/2026 16:00', 'nodo 2', (int) self::CEDULA, 'Se trasladó a la persona al centro día.', 'Sí', null, null,
        ];
        foreach ($pngs as $png) {
            $fila[] = ['imagen' => $png, 'ancho' => 40, 'alto' => 40];
        }
        $ruta = Xlsx::guardar(tempnam(sys_get_temp_dir(), 'casos'), 'Casos', Carga::ENCABEZADOS, [$fila]);

        $this->actingAs($this->coordinador)->post(route('admin.turnos.derivaciones.carga.importar'), [
            'archivo' => new UploadedFile($ruta, 'casos.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
        ])->assertSessionHasNoErrors()->assertSessionMissing('carga_errores')->assertSessionHas('exito');
        @unlink($ruta);

        $caso = Derivacion::withoutGlobalScopes()->sole();
        $this->assertFichaDeDerivacionAbre($caso, $pngs);
        $this->assertNadaEnElDiscoLocal();
    }

    public function test_ca41_cctv_soporte_de_la_oficina_y_evidencias_del_enlace_y_de_la_ficha_se_abren_desde_la_ficha(): void
    {
        $this->enTurno();
        $token = $this->enlace('seguridad_cctv');
        [$soporte, $delEnlace, $deLaFicha2, $deLaFicha3] = [$this->imagen(1), $this->imagen(2), $this->imagen(3), $this->imagen(4)];

        $this->actingAs($this->coordinador)->post(route('admin.turnos.cctv.store'), [
            'clave_formulario' => (string) Str::uuid(), 'entidad' => 'policia',
            'requerido_at' => now()->subHour()->format('Y-m-d\TH:i'), 'cedula_asignado' => self::CEDULA,
            'nodo_id' => $this->nodo->id, 'descripcion' => 'Persona sospechosa frente al CAI.',
            'ubicacion' => 'Cra. 65 #97-121', 'comuna' => 5,
            'soporte' => $this->archivo('oficio.jpg', $soporte, 'image/jpeg'),
        ])->assertSessionHasNoErrors();

        $caso = CasoCctv::withoutGlobalScopes()->sole();

        $url = $this->postJson(route('cctv.caso', ['token' => $token]), ['cedula' => self::CEDULA, 'numero' => (string) $caso->numero])
            ->assertOk()->json('soporte.url');
        $this->assertSame($soporte, $this->get($url)->assertOk()->streamedContent());

        $this->post(route('cctv.atender', ['token' => $token]), [
            'cedula' => self::CEDULA, 'numero' => (string) $caso->numero, 'derivacion_realizada' => 'si',
            'evidencia1' => $this->archivo('1.jpg', $delEnlace, 'image/jpeg'),
        ])->assertSessionHasNoErrors();

        foreach ([2 => $deLaFicha2, 3 => $deLaFicha3] as $n => $foto) {
            $this->actingAs($this->coordinador)->post(route('admin.turnos.cctv.evidencia', [$caso, $n]), [
                "evidencia{$n}" => $this->archivo("{$n}.jpg", $foto, 'image/jpeg'),
            ])->assertSessionHasNoErrors()->assertSessionHas('exito');
        }

        $caso->refresh();
        $ficha = $this->actingAs($this->coordinador)->get(route('admin.turnos.cctv.show', $caso))->assertOk();
        $esperado = ['soporte' => $soporte, 'evidencia1' => $delEnlace, 'evidencia2' => $deLaFicha2, 'evidencia3' => $deLaFicha3];

        foreach ($esperado as $campo => $contenido) {
            $enlace = route('admin.turnos.cctv.archivo', [$caso, $campo]);
            $ficha->assertSee($enlace);
            $this->assertSame($contenido, $this->actingAs($this->coordinador)->get($enlace)->assertOk()->streamedContent(), $campo);
        }

        $this->assertNadaEnElDiscoLocal();
    }

    public function test_ca41_la_foto_de_supervision_se_abre_desde_la_ficha(): void
    {
        $this->enTurno();
        $token = $this->enlace('supervision');
        $dinamizador = Colaborador::factory()->en($this->calle, $this->nodo)->create(['documento' => '2001', 'cargo' => 'Educador']);
        Marcacion::factory()->de($dinamizador)->create(['marcada_at' => now()->subHours(2)]);
        $punto = PuntoCritico::create(['componente_id' => $this->calle->id, 'nombre' => 'Parque Bolívar', 'activo' => true]);
        $turno = TipoTurno::create([
            'componente_id' => $this->calle->id, 'codigo' => 'N1', 'nombre' => 'Mañana', 'es_turno' => true,
            'hora_inicio' => '05:00', 'hora_fin' => '12:30', 'horas_nomina' => 7, 'activo' => true,
        ]);
        $fotos = [1 => $this->imagen(1), 2 => $this->imagen(2)];

        $this->post(route('supervision.registrar', ['token' => $token]), [
            'cedula' => self::CEDULA, 'punto_critico_id' => $punto->id, 'nodo_id' => $this->nodo->id,
            'fecha_visita' => now()->toDateString(), 'hora_visita' => '10:15', 'dinamizador1' => '2001',
            'tipo_turno_id' => $turno->id, 'descripcion_punto' => 'Punto con 12 personas, consumo activo.',
            ...array_fill_keys(array_keys(Supervision::CRITERIOS), 5),
            'calificacion_global' => 4, 'incidencia' => 'leve', 'casos_escalados' => 'no',
            'recomendaciones' => 'Reforzar la ruta de la tarde.',
            'evidencia1' => $this->archivo('1.jpg', $fotos[1], 'image/jpeg'),
            'evidencia2' => $this->archivo('2.jpg', $fotos[2], 'image/jpeg'),
            'lat' => 6.2547, 'lng' => -75.5655, 'precision_m' => 12, 'municipio' => 'Medellín',
        ])->assertSessionHasNoErrors()->assertSessionHas('supervision.registrada');

        $supervision = Supervision::withoutGlobalScopes()->sole();
        $ficha = $this->actingAs($this->coordinador)->get(route('admin.turnos.supervisiones.show', $supervision))->assertOk();

        foreach ([1 => $supervision->evidencia1, 2 => $supervision->evidencia2] as $n => $documento) {
            $ficha->assertSee(route('documentos.show', $documento));
            $this->assertSeAbreDelRepositorio($this->coordinador, $documento, $fotos[$n]);
        }

        $this->assertNadaEnElDiscoLocal();
    }

    public function test_ca41_la_foto_de_la_ficha_de_usuarios_hc_se_guarda_se_ve_y_queda_auditada(): void
    {
        $basica = Componente::factory()->create([
            'dependencia_id' => $this->dependencia->id, 'nombre' => 'Básica', 'slug' => 'basica', 'modulos' => ['usuarios_hc'],
        ]);
        $editor = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $basica);
        $enviada = $this->imagen(1);

        $this->actingAs($editor)->post(route('usuarios-hc.store'), [
            'tipo_documento' => 'CC', 'numero_documento' => '5005', 'primer_nombre' => 'Luz', 'primer_apellido' => 'Pérez',
            'foto' => $this->archivo('foto.jpg', $enviada, 'image/jpeg'),
        ])->assertSessionHasNoErrors();

        $ficha = UsuarioHc::withoutGlobalScopes()->where('numero_documento', '5005')->sole();
        $guardada = Storage::disk('s3')->get($ficha->foto->ruta);

        $this->actingAs($editor)->get(route('usuarios-hc.show', $ficha))->assertOk()->assertSee(route('usuarios-hc.foto', $ficha));
        $vista = $this->actingAs($editor)->get(route('usuarios-hc.foto', $ficha))->assertOk()->getContent();

        // La aplicación rehace el JPEG para quitarle el EXIF: se compara con lo guardado y con la imagen enviada.
        $this->assertSame($guardada, $vista);
        $this->assertMismaImagen($enviada, $vista);
        $this->assertDatabaseHas('auditorias', [
            'accion' => AccionAuditoria::UsuarioHcFotoVista->value, 'user_id' => $editor->id, 'auditable_id' => $ficha->id,
        ]);
        $this->assertNadaEnElDiscoLocal();
    }

    public function test_ca41_el_archivo_guardado_de_un_cierre_se_descarga(): void
    {
        $sede = Sede::factory()->en($this->calle)->create();
        $cierre = Cierre::factory()->en($sede)->create();

        $respuesta = $this->actingAs($this->coordinador)->get(route('ingresos-egresos.cierres.descargar', $cierre->id))->assertOk();

        $this->assertSame(CierreFactory::BYTES, $respuesta->streamedContent());
        $this->assertDatabaseHas('auditorias', ['accion' => AccionAuditoria::CierreDescargado->value, 'auditable_id' => $cierre->id]);
        $this->assertNadaEnElDiscoLocal();
    }

    private function enlace(string $tipo): string
    {
        $token = EnlaceTurno::generarToken();
        EnlaceTurno::factory()->de($this->calle)->conToken($token)->create(['tipo' => $tipo]);

        return $token;
    }

    private function enTurno(): void
    {
        Marcacion::factory()->de($this->persona)->create(['marcada_at' => now()->subHours(3)]);
    }

    /** Una imagen real con una franja abajo, como el sello; cada número da un contenido distinto. */
    private function imagen(int $n, string $formato = 'jpeg'): string
    {
        $gd = imagecreatetruecolor(40, 40);
        imagefill($gd, 0, 0, imagecolorallocate($gd, $n * 50, 100, 200));
        imagefilledrectangle($gd, 0, 30, 39, 39, imagecolorallocate($gd, 0, 0, 0));
        imagestring($gd, 2, 2, 30, (string) $n, imagecolorallocate($gd, 255, 255, 255));
        ob_start();
        $formato === 'png' ? imagepng($gd) : imagejpeg($gd);

        return (string) ob_get_clean();
    }

    /** Mismo tamaño y mismo color (con la tolerancia de volver a comprimir un JPEG). */
    private function assertMismaImagen(string $enviada, string $vista): void
    {
        $a = imagecreatefromstring($enviada);
        $b = imagecreatefromstring($vista);
        $this->assertSame([imagesx($a), imagesy($a)], [imagesx($b), imagesy($b)]);

        foreach ([[5, 5], [30, 34]] as [$x, $y]) {
            $original = imagecolorsforindex($a, imagecolorat($a, $x, $y));
            $servida = imagecolorsforindex($b, imagecolorat($b, $x, $y));

            foreach (['red', 'green', 'blue'] as $canal) {
                $this->assertEqualsWithDelta($original[$canal], $servida[$canal], 12, "{$canal} en {$x},{$y}");
            }
        }
    }

    /** «Abrir en el repositorio»: la vista previa y la descarga del documento, con el archivo en S3. */
    private function assertSeAbreDelRepositorio(User $usuario, Documento $documento, string $contenido): void
    {
        $this->assertSame($contenido, Storage::disk('s3')->get($documento->versionActual->ruta));
        $this->assertSame($contenido, $this->actingAs($usuario)->get(route('documentos.previsualizar', $documento))->assertOk()->getContent());
        $this->assertSame($contenido, $this->actingAs($usuario)->get(route('documentos.descargar', $documento))->assertOk()->streamedContent());
    }

    /**
     * La ficha enlaza cada documento y lo que se abre es lo subido.
     *
     * @param  list<string|null>  $esperado  soporte y evidencias 1 a 3; null si no hay
     */
    private function assertFichaDeDerivacionAbre(Derivacion $caso, array $esperado): void
    {
        $ficha = $this->actingAs($this->coordinador)->get(route('admin.turnos.derivaciones.show', $caso))->assertOk();

        foreach (array_values($caso->archivos()) as $i => $documento) {
            if ($esperado[$i] === null) {
                $this->assertNull($documento);

                continue;
            }

            $this->assertNotNull($documento);
            $ficha->assertSee(route('documentos.show', $documento));
            $this->assertSeAbreDelRepositorio($this->coordinador, $documento, $esperado[$i]);
        }
    }

    private function hojaDelExcelDeDerivaciones(): string
    {
        $excel = $this->actingAs($this->coordinador)->get(route('admin.turnos.derivaciones.exportar'))->assertOk();
        $zip = new ZipArchive;
        $zip->open($excel->getFile()->getPathname());
        $hoja = $zip->getFromName('xl/worksheets/sheet1.xml').$zip->getFromName('xl/worksheets/_rels/sheet1.xml.rels');
        $zip->close();

        return html_entity_decode($hoja, ENT_QUOTES | ENT_XML1);
    }

    private function assertNadaEnElDiscoLocal(): void
    {
        $this->assertSame([], Storage::disk('local')->allFiles());
    }
}
