<?php

namespace Tests\Feature\ArchivosS3;

use App\Models\Cierre;
use App\Models\DocumentoVersion;
use App\Models\FotoUsuarioHc;
use App\Models\Recepcion;
use App\Models\UsuarioHc;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * `bin/bajar-archivos-s3.sh`, con `aws` e `id` falsos: no hay red. En una carpeta
 * temporal quedan el bucket de mentira (`bucket/` y sus listados), la copia del
 * guion (`copia del guion/`), el destino y la carpeta desde donde se corre.
 */
class BajadaTest extends TestCase
{
    use RefreshDatabase;

    private const DESDE = '2026-12-30T04:00:00Z';

    private const SECRETO = 'SECRETO-INVENTADO';

    private string $dir;

    private string $destino;

    /** @var array<string, list<string>> líneas del listado de cada carpeta */
    private array $listado = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'bajada-s3-'.bin2hex(random_bytes(6));
        $this->destino = "$this->dir/destino de prueba";

        foreach (['copia del guion', 'fuera', 'falsos', 'bucket', 'destino de prueba'] as $carpeta) {
            File::makeDirectory("$this->dir/$carpeta", 0755, true);
        }
        File::copy(base_path('bin/bajar-archivos-s3.sh'), "$this->dir/copia del guion/bajar-archivos-s3.sh");

        // `aws` anota lo que le piden. Lista lo que la prueba dejó en listado-<carpeta> y entrega
        // lo que haya en bucket/<ruta>. Falla en la carpeta o la ruta que diga FALLA_EN.
        $this->falso('aws', <<<'BASH'
            echo "$*" >> "$RAIZ/llamadas-aws"
            if [ "$2" = list-objects-v2 ]; then
                carpeta=${6%/}
                [ "$carpeta" = "${FALLA_EN:-}" ] && exit 254
                [ -f "$RAIZ/listado-$carpeta" ] && cat "$RAIZ/listado-$carpeta" || echo None
            elif [ "$2" = get-object ]; then
                [ "$6" = "${FALLA_EN:-}" ] && { echo 'a medias' > "$9"; exit 255; }
                origen="$RAIZ/bucket/$6"
                [ -d "$origen" ] && origen="$origen@"
                cat "$origen" > "$9" && echo '{}'
            else
                exit 99
            fi
            BASH);
        $this->falso('id', 'echo "${UID_FALSO:-33}"');
        // Anota y hace lo real: en Windows los permisos no se ven, la orden sí.
        $this->falso('chmod', 'echo "$1" >> "$RAIZ/llamadas-chmod"; exec /usr/bin/chmod "$@"');
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        (new Filesystem)->deleteDirectory($this->dir);
    }

    public function test_ca53_baja_solo_lo_escrito_desde_el_instante(): void
    {
        $this->enBucket('documentos/1/antes.pdf', 'vieja', '2026-12-30T03:59:59+00:00');
        $this->enBucket('documentos/1/justo.pdf', 'en el instante', '2026-12-30T04:00:00+00:00');
        $this->enBucket('documentos/1/acta de reunion  final.pdf', 'con espacios', '2026-12-31T00:00:00.000Z');
        $this->enBucket('usuarios-hc/1/2/foto.jpg', 'foto', '2027-01-01T01:00:00+00:00');
        $this->enBucket('cierres/1/3/mes.xlsx', 'cierre', '2026-12-30T05:00:00+00:00');
        File::makeDirectory("$this->destino/documentos/1", 0755, true);
        File::put("$this->destino/documentos/1/propio.pdf", 'ya estaba');

        $lista = [
            'documentos/1/justo.pdf' => 14,
            'documentos/1/acta de reunion  final.pdf' => 12,
            'usuarios-hc/1/2/foto.jpg' => 4,
            'cierres/1/3/mes.xlsx' => 6,
        ];
        $bajada = $this->bajada($lista);

        $this->assertSame(0, $bajada->getExitCode(), $bajada->getOutput().$bajada->getErrorOutput());
        $this->assertStringContainsString('en S3: 4 archivo(s), 36 bytes; ya estaban: 0; por bajar: 4', $bajada->getOutput());
        $this->assertStringContainsString('fin: bien', $bajada->getOutput());
        $esperados = array_merge(array_keys($lista), ['documentos/1/propio.pdf']);
        sort($esperados);
        $this->assertSame($esperados, $this->archivos($this->destino));
        $this->assertSame('con espacios', File::get("$this->destino/documentos/1/acta de reunion  final.pdf"));

        $llamadas = $this->llamadas();
        $listados = array_values(preg_grep('/list-objects-v2/', $llamadas));
        $this->assertCount(3, $listados);
        foreach (['documentos/', 'usuarios-hc/', 'cierres/'] as $i => $prefijo) {
            // Sin miniaturas: solo estas tres carpetas.
            $this->assertStringStartsWith("s3api list-objects-v2 --bucket bucket-de-prueba --prefix $prefijo --region us-east-2", $listados[$i]);
        }
        $this->assertCount(4, preg_grep('/^s3api get-object /', $llamadas));
        $this->assertCount(7, $llamadas);

        // Otra vez: no vuelve a bajar lo que ya está.
        $bajada = $this->bajada($lista);
        $this->assertSame(0, $bajada->getExitCode(), $bajada->getOutput());
        $this->assertStringContainsString('ya estaban: 4; por bajar: 0', $bajada->getOutput());
        $this->assertCount(10, $this->llamadas());

        // Las credenciales no quedan escritas ni salen en el registro.
        $this->assertStringNotContainsString(self::SECRETO, $bajada->getOutput().implode('', $this->llamadas()));
        foreach (File::allFiles($this->dir, true) as $archivo) {
            $this->assertStringNotContainsString(self::SECRETO, $archivo->getContents(), $archivo->getPathname());
        }
    }

    public function test_ca53_falla_si_falta_un_archivo_o_cambia_el_tamano(): void
    {
        $this->enBucket('documentos/1/a.pdf', 'contenido');

        // La base nombra uno que no está, o con otro tamaño.
        foreach ([
            [['documentos/1/a.pdf' => 9, 'documentos/1/b.pdf' => 3], 'falta: documentos/1/b.pdf'],
            [['documentos/1/a.pdf' => 10], 'otro tamaño: documentos/1/a.pdf (la base dice 10 bytes)'],
        ] as [$lista, $error]) {
            $this->assertFalla($this->bajada($lista), $error);
        }

        // Lo que llega cortado no queda en el destino, ni con su nombre ni como temporal.
        File::deleteDirectory("$this->destino/documentos");
        File::put("$this->dir/bucket/documentos/1/a.pdf", 'cont');
        $this->assertFalla($this->bajada(['documentos/1/a.pdf' => 9]), 'documentos/1/a.pdf: llegó con otro tamaño');
        $this->assertSame([], $this->archivos($this->destino));

        // La bajada falla, aunque haya dejado algo escrito.
        File::put("$this->dir/bucket/documentos/1/a.pdf", 'contenido');
        $this->assertFalla($this->bajada(['documentos/1/a.pdf' => 9], ['FALLA_EN' => 'documentos/1/a.pdf']), 'no se pudo bajar');
        $this->assertSame([], $this->archivos($this->destino));

        $this->assertFalla($this->bajada(['documentos/1/a.pdf' => 9], ['FALLA_EN' => 'cierres']), 'no se pudo listar cierres/');

        // Sin lista no hay comprobación.
        $this->assertFalla($this->bajada([]), 'la lista de la base está vacía');

        // Un archivo del destino con otro tamaño no se reemplaza.
        File::put("$this->destino/documentos/1/a.pdf", 'otro');
        $this->assertFalla($this->bajada(['documentos/1/a.pdf' => 9]), 'ya existe en el destino y no es igual');
        $this->assertSame('otro', File::get("$this->destino/documentos/1/a.pdf"));
    }

    public function test_ca53_falla_si_no_baja_un_archivo_que_no_esta_en_la_lista(): void
    {
        $this->enBucket('documentos/1/a.pdf', 'contenido');
        $this->enBucket('documentos/1/suelto.pdf', 'suelto');

        $bajada = $this->bajada(['documentos/1/a.pdf' => 9], ['FALLA_EN' => 'documentos/1/suelto.pdf']);

        $this->assertFalla($bajada, 'hubo bajadas que no terminaron bien');
        $this->assertSame(['documentos/1/a.pdf'], $this->archivos($this->destino));
    }

    public function test_ca53_admite_fin_de_linea_de_windows_en_el_listado_y_en_la_lista(): void
    {
        $this->enBucket('documentos/1/a.pdf', 'contenido');
        $this->listado['documentos'][0] .= "\r";
        $this->listado['cierres'] = ["None\r"];

        $bajada = $this->bajada(['documentos/1/a.pdf' => 9], textoLista: "documentos/1/a.pdf\t9\r\n\r\n");

        $this->assertSame(0, $bajada->getExitCode(), $bajada->getOutput().$bajada->getErrorOutput());
        $this->assertSame(['documentos/1/a.pdf'], $this->archivos($this->destino));
        $this->assertStringContainsString('archivos en la lista de la base: 1,', $bajada->getOutput());
    }

    public function test_ca53_una_lista_de_solo_lineas_en_blanco_es_un_error(): void
    {
        $this->assertFalla($this->bajada([], textoLista: "\n\n"), 'la lista de la base no trae ningún archivo');
    }

    public function test_ca53_deja_los_archivos_bajados_legibles(): void
    {
        $this->enBucket('documentos/1/a.pdf', 'contenido');

        $this->assertSame(0, $this->bajada(['documentos/1/a.pdf' => 9])->getExitCode());

        $this->assertSame(['0644'], file("$this->dir/llamadas-chmod", FILE_IGNORE_NEW_LINES));
        if (PHP_OS_FAMILY !== 'Windows') {
            $this->assertSame(0644, fileperms("$this->destino/documentos/1/a.pdf") & 0777);
        }
    }

    public function test_ca53_un_archivo_y_una_carpeta_con_el_mismo_nombre_es_un_error(): void
    {
        // En el bucket caben «a» y «a/b»; en el disco, no. El contenido de «a» va en «a@».
        $this->listado['documentos'][] = "2026-12-30T05:00:00+00:00\t4\tdocumentos/4/a";
        $this->enBucket('documentos/4/a/b', 'hijo');
        File::put("$this->dir/bucket/documentos/4/a@", 'papa');

        $bajada = $this->bajada(['documentos/4/a/b' => 4]);

        $this->assertFalla($bajada, 'documentos/4/a: no se pudo guardar');
        $this->assertSame(['documentos/4/a/b'], $this->archivos($this->destino));
    }

    public function test_ca53_el_listado_que_no_se_entiende_detiene_la_bajada(): void
    {
        // Fecha que no viene en UTC.
        $this->enBucket('documentos/1/a.pdf', 'contenido', '2026-12-30T05:00:00-05:00');
        $this->assertFalla($this->bajada(['documentos/1/a.pdf' => 9]), 'la fecha tiene que venir en UTC');

        // Un nombre con salto de línea sale partido en dos líneas.
        $this->listado = [];
        $this->enBucket('documentos/1/a.pdf', 'contenido');
        $this->listado['documentos'][] = "2026-12-30T05:00:00+00:00\t4\tdocumentos/1/partido\nresto.pdf";
        $bajada = $this->bajada(['documentos/1/a.pdf' => 9]);
        $this->assertFalla($bajada, 'un salto de línea en el nombre');
        $this->assertStringContainsString('el objeto listado antes: documentos/1/partido', $bajada->getOutput());

        $this->assertSame([], preg_grep('/get-object/', $this->llamadas()));
        $this->assertSame([], $this->archivos($this->destino));
    }

    public function test_ca53_no_sigue_enlaces_ni_rutas_con_dos_puntos(): void
    {
        File::makeDirectory("$this->dir/ajena");
        File::put("$this->dir/ajena/secreto.pdf", 'ajeno');
        File::put("$this->dir/escape.pdf", 'ajeno');
        File::makeDirectory("$this->destino/documentos");
        $this->enlazar("$this->dir/ajena", "$this->destino/documentos/9");
        $this->enBucket('documentos/1/bien.pdf', 'bien');
        $this->enBucket('documentos/9/x.pdf', 'xxxx');

        $malas = ['documentos/../../escape2.pdf', 'documentos/1/../../../escape3.pdf', 'documentos//doble.pdf', 'otra/x.pdf'];
        foreach ($malas as $ruta) {
            $this->listado['documentos'][] = "2026-12-30T05:00:00+00:00\t4\t$ruta";
        }

        $bajada = $this->bajada([
            'documentos/1/bien.pdf' => 4,
            'documentos/9/secreto.pdf' => 5,
            'documentos/../../escape.pdf' => 5,
        ]);

        $this->assertFalla($bajada, 'documentos/9/x.pdf: hay un enlace en el camino');
        $this->assertStringContainsString('documentos/9/secreto.pdf: hay un enlace en el camino', $bajada->getOutput());
        $this->assertStringContainsString('línea de la lista rechazada: documentos/../../escape.pdf', $bajada->getOutput());
        foreach ($malas as $ruta) {
            $this->assertStringContainsString("ruta rechazada: $ruta", $bajada->getOutput());
        }
        // Lo demás sí baja, y nada de lo rechazado se pide ni se escribe.
        $this->assertSame(['secreto.pdf'], $this->archivos("$this->dir/ajena"));
        $this->assertSame('bien', File::get("$this->destino/documentos/1/bien.pdf"));
        $this->assertCount(1, preg_grep('/get-object/', $this->llamadas()));
        $this->assertFileDoesNotExist("$this->dir/escape2.pdf");
        $this->assertFileDoesNotExist("$this->dir/escape3.pdf");

        // Tampoco si el enlace es el destino, o una carpeta de su camino.
        File::makeDirectory("$this->dir/ajena/dentro");
        $this->enlazar("$this->dir/ajena", "$this->dir/enlace");
        File::delete("$this->dir/fuera/llamadas-aws");
        File::delete("$this->dir/llamadas-aws");
        foreach (['enlace', 'enlace/', 'enlace/dentro'] as $destino) {
            $this->assertFalla($this->bajada(['documentos/1/bien.pdf' => 4], destino: "\"\$raiz/$destino\""), 'es un enlace; no se sigue');
        }
        $this->assertSame([], $this->llamadas());
    }

    public function test_ca19_se_niega_como_root_y_corre_desde_cualquier_carpeta(): void
    {
        $this->enBucket('documentos/1/a.pdf', 'contenido');
        $lista = ['documentos/1/a.pdf' => 9];

        $this->assertFalla($this->bajada($lista, ['UID_FALSO' => '0']), 'no se corre como root');
        foreach (['AWS_BUCKET', 'AWS_DEFAULT_REGION', 'AWS_ACCESS_KEY_ID', 'AWS_SECRET_ACCESS_KEY'] as $variable) {
            $this->assertFalla($this->bajada($lista, [$variable => '']), "falta la variable $variable");
        }
        $this->assertFalla($this->bajada($lista, destino: 'destino'), 'tiene que empezar por /');
        $this->assertFalla($this->bajada($lista, destino: '"$raiz/fuera/../destino de prueba"'), 'no puede llevar ..');
        $this->assertFalla($this->bajada($lista, desde: '2026-12-29 23:00:00'), 'el instante va en UTC');
        $this->assertSame([], $this->llamadas());

        // Desde una carpeta sin nada de Documenta, con el guion copiado aparte.
        File::makeDirectory("$this->dir/otra carpeta");
        $bajada = $this->bajada($lista, desdeCarpeta: "$this->dir/otra carpeta");

        $this->assertSame(0, $bajada->getExitCode(), $bajada->getOutput().$bajada->getErrorOutput());
        $this->assertSame('contenido', File::get("$this->destino/documentos/1/a.pdf"));
    }

    public function test_ca53_la_consulta_de_la_lista_trae_las_cuatro_tablas(): void
    {
        $documento = File::get(base_path('docs/ARCHIVOS-S3.md'));
        $this->assertSame(1, preg_match('/<!-- consulta-de-la-lista -->\s+```sql\s+(.+?)```/s', $documento, $sql));

        // El ejemplo de conversión del documento: Bogotá es UTC menos 5.
        $this->assertStringContainsString("TZ=COT5 date -d '".self::DESDE."'", $documento);
        $this->assertStringContainsString('`2026-12-29 23:00:00`', $documento);
        $consulta = str_replace('<desde_bogota>', '2026-12-29 23:00:00', $sql[1]);

        Storage::fake(config('repositorio.disco'));
        $antes = '2026-12-29 22:59:59';
        $despues = '2026-12-29 23:00:00';
        $esperado = [];

        foreach ([$antes, $despues] as $cuando) {
            $version = DocumentoVersion::factory()->create();
            // Una versión sin recepción; otra que comparte su archivo con una, y una recepción con el suyo.
            $sola = DocumentoVersion::factory()->create();
            $compartida = Recepcion::factory()->create(['ruta' => $version->ruta, 'tamano' => $version->tamano]);
            $recepcion = Recepcion::factory()->create();
            $foto = FotoUsuarioHc::create(['usuario_hc_id' => UsuarioHc::factory()->create()->id,
                'ruta' => 'usuarios-hc/1/'.bin2hex(random_bytes(4)).'.jpg', 'tamano' => 7]);
            $cierre = Cierre::factory()->create(['periodo' => $cuando === $antes ? '2026-10' : '2026-11']);

            foreach ([$sola, $version, $compartida, $recepcion, $foto, $cierre] as $fila) {
                DB::table($fila->getTable())->where('id', $fila->id)->update(['created_at' => $cuando]);
            }
            if ($cuando === $despues) {
                foreach ([$sola, $version, $recepcion, $foto, $cierre] as $fila) {
                    $esperado[$fila->ruta] = (int) $fila->tamano;
                }
            }
        }

        $filas = DB::select($consulta);
        $obtenido = [];
        foreach ($filas as $fila) {
            $obtenido[$fila->ruta] = (int) $fila->tamano;
        }

        $this->assertCount(5, $filas);
        ksort($esperado);
        ksort($obtenido);
        $this->assertSame($esperado, $obtenido);
    }

    private function enBucket(string $ruta, string $contenido, string $fecha = '2026-12-30T05:00:00+00:00'): void
    {
        File::ensureDirectoryExists(dirname("$this->dir/bucket/$ruta"));
        File::put("$this->dir/bucket/$ruta", $contenido);
        $this->listado[explode('/', $ruta)[0]][] = "$fecha\t".strlen($contenido)."\t$ruta";
    }

    private function assertFalla(Process $bajada, string $error): void
    {
        $this->assertSame(1, $bajada->getExitCode(), $bajada->getOutput().$bajada->getErrorOutput());
        $this->assertStringContainsString($error, $bajada->getOutput());
        $this->assertStringNotContainsString('fin: bien', $bajada->getOutput());
    }

    /**
     * @param  array<string, int>  $lista  lo que sacaría la consulta: ruta y tamaño
     * @param  string  $destino  texto de bash: `$raiz` es la carpeta temporal
     */
    private function bajada(array $lista, array $entorno = [], string $destino = '"$raiz/destino de prueba"', string $desde = self::DESDE, ?string $desdeCarpeta = null, ?string $textoLista = null): Process
    {
        foreach ($this->listado as $carpeta => $lineas) {
            File::put("$this->dir/listado-$carpeta", implode("\n", $lineas)."\n");
        }
        File::put("$this->dir/lista de la base.tsv", $textoLista ?? implode('', array_map(
            fn (string $ruta, int $tamano) => "$ruta\t$tamano\n", array_keys($lista), $lista,
        )));

        // Los falsos van de primeros dentro de bash: nunca se llama al `aws` real.
        $proceso = new Process(
            [$this->bash(), '-c', 'export RAIZ="$(cd "$0" && pwd)"; raiz="$RAIZ"; PATH="$raiz/falsos:$PATH"; exec bash "$raiz/copia del guion/bajar-archivos-s3.sh" "$1" '.$destino.' "$raiz/lista de la base.tsv"', $this->dir, $desde],
            $desdeCarpeta ?? "$this->dir/fuera",
            $entorno + [
                'AWS_BUCKET' => 'bucket-de-prueba', 'AWS_DEFAULT_REGION' => 'us-east-2',
                'AWS_ACCESS_KEY_ID' => 'LLAVE-INVENTADA', 'AWS_SECRET_ACCESS_KEY' => self::SECRETO, 'HOME' => $this->dir,
            ],
        );
        $proceso->run();

        return $proceso;
    }

    /** Enlace simbólico; en Windows, una unión (no pide permisos y Git Bash la trata igual). */
    private function enlazar(string $destino, string $enlace): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            symlink($destino, $enlace);
        } else {
            (new Process(['cmd', '/c', 'mklink', '/J', str_replace('/', '\\', $enlace), str_replace('/', '\\', $destino)]))->run();
        }

        if (! is_dir($enlace)) {
            $this->markTestSkipped('Este equipo no deja crear enlaces a carpetas.');
        }

        // Se quita antes que la carpeta temporal, para que el borrado no lo recorra.
        $this->beforeApplicationDestroyed(fn () => PHP_OS_FAMILY === 'Windows' ? @rmdir($enlace) : @unlink($enlace));
    }

    /** @return list<string> */
    private function archivos(string $carpeta): array
    {
        $archivos = array_map(
            fn ($archivo) => str_replace('\\', '/', $archivo->getRelativePathname()),
            File::allFiles($carpeta, true),
        );
        sort($archivos);

        return $archivos;
    }

    private function falso(string $programa, string $cuerpo): void
    {
        File::put("$this->dir/falsos/$programa", "#!/usr/bin/env bash\n".str_replace("\r\n", "\n", $cuerpo)."\n");
        chmod("$this->dir/falsos/$programa", 0755);
    }

    /** En Windows, el bash de Git: el `bash` del PATH puede ser el de WSL. */
    private function bash(): string
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return 'bash';
        }

        $git = (string) (new ExecutableFinder)->find('git');
        foreach ([dirname($git, 2), dirname($git, 3)] as $raiz) {
            if (is_file("$raiz\\bin\\bash.exe")) {
                return "$raiz\\bin\\bash.exe";
            }
        }

        $this->fail('No se encontró el bash de Git.');
    }

    /** @return list<string> */
    private function llamadas(): array
    {
        $registro = "$this->dir/llamadas-aws";

        return File::exists($registro) ? file($registro, FILE_IGNORE_NEW_LINES) : [];
    }
}
