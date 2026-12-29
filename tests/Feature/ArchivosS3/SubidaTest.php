<?php

namespace Tests\Feature\ArchivosS3;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * La pasada `bin/subir-archivos-s3.sh`, con `aws` y `flock` falsos: no hay red.
 * En una carpeta temporal quedan la aplicación (`app/`), la copia del guion
 * (`copia/`) y la carpeta desde donde se corre (`fuera/`).
 *
 * El `flock` falso solo muestra que el guion respeta su respuesta. El candado
 * real (Git Bash no trae `flock`) y que `aws` no siga enlaces no se prueban
 * aquí: se comprueban en Linux (J-3).
 */
class SubidaTest extends TestCase
{
    private string $dir;

    private string $privado;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'subida-s3-'.bin2hex(random_bytes(6));
        $this->privado = "$this->dir/app/storage/app/private";

        foreach (['copia', 'fuera', 'falsos', 'app/storage/logs', 'app/storage/app/private/documentos/1', 'app/storage/app/private/usuarios-hc', 'app/storage/app/private/cierres'] as $carpeta) {
            File::makeDirectory("$this->dir/$carpeta", 0755, true);
        }
        foreach (['documentos/1/a.pdf', 'usuarios-hc/foto.jpg', 'cierres/mes.xlsx'] as $archivo) {
            File::put("$this->privado/$archivo", 'inventado');
        }
        File::put("$this->dir/app/artisan", 'inventado');
        File::copy(base_path('bin/subir-archivos-s3.sh'), "$this->dir/copia/subir-archivos-s3.sh");

        // `aws` anota lo que le piden y falla solo en la carpeta FALLA_EN. La señal de la pasada
        // se anota aparte, tarda SENAL_DEMORA segundos y sale con SENAL_SALIDA.
        $this->falso('aws', '[ "$1" = cloudwatch ] && { echo "$*" >> llamadas-senal; sleep "${SENAL_DEMORA:-0}"; exit "${SENAL_SALIDA:-0}"; }'."\n".'echo "$*" >> llamadas-aws'."\n".'[[ "$3" == */"${FALLA_EN:-ninguna}" ]] && exit 2'."\n".'exit 0');
        // `flock` anota además la segunda línea del archivo que le pasan en el descriptor 9.
        $this->falso('flock', 'echo "$*" >> llamadas-flock'."\n".'head -n 2 <&9 | tail -n 1 >> llamadas-candado'."\n".'exit "${FLOCK_SALIDA:-0}"');
    }

    protected function tearDown(): void
    {
        // Primero parent::tearDown(), que quita los enlaces; después se borra la carpeta.
        parent::tearDown();

        // Sin la fachada: la aplicación ya se cerró.
        (new Filesystem)->deleteDirectory($this->dir);
    }

    public function test_ca47_la_copia_del_guion_sube_las_tres_carpetas_con_candado_y_lo_anota(): void
    {
        $pasada = $this->pasada();

        $this->assertSame(0, $pasada->getExitCode(), $pasada->getOutput().$pasada->getErrorOutput());
        $llamadas = $this->llamadas('aws');
        $this->assertCount(3, $llamadas);
        foreach (['documentos', 'usuarios-hc', 'cierres'] as $i => $c) {
            // La ruta completa de la aplicación, aunque se corra desde otra carpeta.
            $this->assertMatchesRegularExpression(
                "#^s3 sync /.+/app/storage/app/private/$c s3://bucket-de-prueba/$c --region us-east-2 --only-show-errors --no-follow-symlinks$#",
                $llamadas[$i],
            );
        }
        $this->assertSame(['-n 9'], $this->llamadas('flock'));
        // El candado es la propia copia del guion.
        $this->assertStringContainsString('bin/subir-archivos-s3.sh', $this->llamadas('candado')[0]);

        foreach (['inicio de la pasada', 'documentos: bien', 'usuarios-hc: bien', 'cierres: bien', 'fin de la pasada: bien'] as $linea) {
            $this->assertStringContainsString($linea, $pasada->getOutput());
        }
    }

    public function test_ca47_la_pasada_no_escribe_en_la_carpeta_de_la_aplicacion(): void
    {
        $antes = $this->contenido("$this->dir/app");

        $this->assertSame(0, $this->pasada()->getExitCode());

        $this->assertSame([], File::allFiles("$this->dir/app/storage/logs", true));
        $this->assertSame($antes, $this->contenido("$this->dir/app"));
        $this->assertStringNotContainsString('storage/logs', File::get(base_path('bin/subir-archivos-s3.sh')));
    }

    public function test_ca47_la_pasada_nunca_borra_en_el_bucket(): void
    {
        $this->pasada();

        $this->assertCount(3, $this->llamadas('aws'));
        $this->assertStringNotContainsString('--delete', implode("\n", $this->llamadas('aws')));
        $this->assertStringNotContainsString('--delete', File::get(base_path('bin/subir-archivos-s3.sh')));
    }

    public function test_ca47_si_hay_otra_pasada_en_marcha_no_arranca(): void
    {
        $pasada = $this->pasada(['FLOCK_SALIDA' => '1']);

        $this->assertSame(1, $pasada->getExitCode());
        $this->assertStringContainsString('hay otra pasada en marcha', $pasada->getOutput());
        $this->assertStringNotContainsString('inicio de la pasada', $pasada->getOutput());
        $this->assertSame([], $this->llamadas('aws'));
    }

    public function test_ca47_si_aws_falla_en_una_carpeta_sigue_con_las_otras_y_sale_con_error(): void
    {
        $pasada = $this->pasada(['FALLA_EN' => 'usuarios-hc']);

        $this->assertSame(1, $pasada->getExitCode());
        $this->assertCount(3, $this->llamadas('aws'));
        $this->assertStringContainsString('usuarios-hc: ERROR (aws terminó con código 2)', $pasada->getOutput());
        $this->assertStringContainsString('cierres: bien', $pasada->getOutput());
        $this->assertStringContainsString('fin de la pasada: CON ERRORES en 1 carpeta(s)', $pasada->getOutput());
    }

    public function test_ca47_salta_la_carpeta_sin_archivos_o_que_no_existe(): void
    {
        File::delete("$this->privado/usuarios-hc/foto.jpg");
        File::deleteDirectory("$this->privado/cierres");

        $pasada = $this->pasada();

        $this->assertSame(0, $pasada->getExitCode(), $pasada->getOutput());
        $this->assertCount(1, $this->llamadas('aws'));
        $this->assertStringContainsString('usuarios-hc: sin archivos, se salta', $pasada->getOutput());
        $this->assertStringContainsString('cierres: sin archivos, se salta', $pasada->getOutput());
    }

    public function test_ca47_un_enlace_dentro_de_una_carpeta_es_un_error_y_sube_lo_demas(): void
    {
        File::moveDirectory("$this->privado/documentos/1", "$this->dir/volumen");
        $this->enlazar("$this->dir/volumen", "$this->privado/documentos/1");

        $pasada = $this->pasada();

        $this->assertSame(1, $pasada->getExitCode(), $pasada->getOutput());
        $this->assertStringContainsString('documentos: ERROR (tiene enlaces dentro', $pasada->getOutput());
        $this->assertStringContainsString('documentos: lo demás se subió', $pasada->getOutput());
        $this->assertStringNotContainsString('documentos: bien', $pasada->getOutput());
        $this->assertStringNotContainsString('documentos: sin archivos', $pasada->getOutput());
        $this->assertStringContainsString('cierres: bien', $pasada->getOutput());
        $this->assertStringContainsString('fin de la pasada: CON ERRORES en 1 carpeta(s)', $pasada->getOutput());
        $this->assertCount(3, $this->llamadas('aws'));
        foreach ($this->llamadas('aws') as $llamada) {
            $this->assertStringContainsString('--no-follow-symlinks', $llamada);
        }

        // Si además falla `aws`, la carpeta cuenta una sola vez.
        $pasada = $this->pasada(['FALLA_EN' => 'documentos']);

        $this->assertStringContainsString('documentos: ERROR (aws terminó con código 2)', $pasada->getOutput());
        $this->assertStringContainsString('fin de la pasada: CON ERRORES en 1 carpeta(s)', $pasada->getOutput());
    }

    public function test_ca47_la_carpeta_que_es_un_enlace_no_se_sigue_ni_se_da_por_vacia(): void
    {
        File::moveDirectory("$this->privado/documentos", "$this->dir/volumen");
        $this->enlazar("$this->dir/volumen", "$this->privado/documentos");

        // Con destino y, después, sin él (como un volumen sin montar).
        foreach ([true, false] as $conDestino) {
            if (! $conDestino) {
                File::deleteDirectory("$this->dir/volumen");
            }

            $pasada = $this->pasada();

            $this->assertSame(1, $pasada->getExitCode(), $pasada->getOutput());
            $this->assertStringContainsString('documentos: ERROR (es un enlace; no se sigue)', $pasada->getOutput());
            $this->assertStringNotContainsString('documentos: sin archivos', $pasada->getOutput());
            $this->assertStringContainsString('cierres: bien', $pasada->getOutput());
            $this->assertStringContainsString('fin de la pasada: CON ERRORES en 1 carpeta(s)', $pasada->getOutput());
        }

        $this->assertCount(4, $this->llamadas('aws'));
        $this->assertStringNotContainsString('/documentos ', implode("\n", $this->llamadas('aws')));
    }

    public function test_ca47_si_storage_app_o_private_es_un_enlace_no_sube_nada(): void
    {
        foreach (['storage', 'storage/app', 'storage/app/private'] as $parte) {
            $carpeta = "$this->dir/app/$parte";
            File::moveDirectory($carpeta, "$this->dir/volumen");
            $this->enlazar("$this->dir/volumen", $carpeta);

            $pasada = $this->pasada();

            $this->assertSame(1, $pasada->getExitCode(), $pasada->getOutput());
            $this->assertStringContainsString("/app/$parte es un enlace; no se sigue", $pasada->getOutput());
            $this->assertStringNotContainsString('inicio de la pasada', $pasada->getOutput());

            $this->desenlazar($carpeta);
            File::moveDirectory("$this->dir/volumen", $carpeta);
        }

        $this->assertSame([], $this->llamadas('aws'));
    }

    public function test_ca47_sin_una_carpeta_de_documenta_valida_sale_con_error_y_no_sube(): void
    {
        File::makeDirectory("$this->dir/sin-artisan/storage/app/private", 0755, true);
        File::makeDirectory("$this->dir/sin-private");
        File::put("$this->dir/sin-private/artisan", 'inventado');

        // Cada valor es texto de bash: `$raiz` es la carpeta temporal.
        foreach ([
            [null, 'falta la variable DOCUMENTA_DIR'],
            ['""', 'falta la variable DOCUMENTA_DIR'],
            ['../app', 'DOCUMENTA_DIR tiene que empezar por /'],
            ['"$raiz/no-existe"', 'DOCUMENTA_DIR no es una carpeta'],
            ['"$raiz/sin-artisan"', 'no tiene el archivo artisan'],
            ['"$raiz/sin-private"', 'no se puede leer'],
        ] as [$carpeta, $error]) {
            $pasada = $this->pasada(carpeta: $carpeta);

            $this->assertSame(1, $pasada->getExitCode(), (string) $carpeta);
            $this->assertStringContainsString($error, $pasada->getOutput(), (string) $carpeta);
        }

        $this->assertSame([], $this->llamadas('aws'));
    }

    public function test_ca47_sin_bucket_o_sin_region_sale_con_error_y_no_sube(): void
    {
        foreach (['AWS_BUCKET', 'AWS_DEFAULT_REGION'] as $variable) {
            $pasada = $this->pasada([$variable => '']);

            $this->assertSame(1, $pasada->getExitCode());
            $this->assertStringContainsString("falta la variable $variable", $pasada->getOutput());
        }

        $this->assertSame([], $this->llamadas('aws'));
    }

    public function test_ca55_la_pasada_avisa_solo_si_todo_subio(): void
    {
        $this->assertSame(0, $this->pasada()->getExitCode());
        $senal = 'cloudwatch put-metric-data --namespace Documenta --metric-name PasadaCorrecta --value 1 --region us-east-2';
        $this->assertSame([$senal], $this->llamadas('senal'));

        File::delete("$this->dir/fuera/llamadas-senal");

        // Falla la primera o la última carpeta, no arranca por el candado o falta un dato.
        foreach ([['FALLA_EN' => 'documentos'], ['FALLA_EN' => 'cierres'], ['FLOCK_SALIDA' => '1'], ['AWS_BUCKET' => '']] as $entorno) {
            $this->assertSame(1, $this->pasada($entorno)->getExitCode());
            $this->assertSame([], $this->llamadas('senal'), json_encode($entorno));
        }

        // Un enlace dentro: lo demás sube, pero la pasada no es correcta.
        File::moveDirectory("$this->privado/documentos/1", "$this->dir/volumen");
        $this->enlazar("$this->dir/volumen", "$this->privado/documentos/1");

        $this->assertSame(1, $this->pasada()->getExitCode());
        $this->assertSame([], $this->llamadas('senal'));
    }

    public function test_ca55_si_no_puede_publicar_la_senal_lo_anota_y_la_pasada_sigue_bien(): void
    {
        $pasada = $this->pasada(['SENAL_SALIDA' => '254']);

        $this->assertSame(0, $pasada->getExitCode(), $pasada->getOutput());
        $this->assertStringContainsString('señal de la pasada: ERROR (no se pudo publicar; aws terminó con código 254)', $pasada->getOutput());
        $this->assertStringContainsString('fin de la pasada: bien', $pasada->getOutput());
        $this->assertCount(1, $this->llamadas('senal'));
    }

    public function test_ca55_publicar_la_senal_tiene_limite_de_tiempo(): void
    {
        $inicio = microtime(true);
        $pasada = $this->pasada(['SENAL_DEMORA' => '30', 'SENAL_LIMITE' => '2']);

        // También mide que no quede nada colgando de la salida (ni del candado).
        $this->assertLessThan(20, microtime(true) - $inicio);
        $this->assertSame(0, $pasada->getExitCode(), $pasada->getOutput());
        $this->assertStringContainsString('señal de la pasada: ERROR (no se pudo publicar; aws terminó con código 124)', $pasada->getOutput());
        $this->assertStringContainsString('fin de la pasada: bien', $pasada->getOutput());
        $this->assertCount(1, $this->llamadas('senal'));
        // Sin la variable de las pruebas, un minuto.
        $this->assertStringContainsString(
            'timeout -k 10 "${SENAL_LIMITE:-60}" aws cloudwatch put-metric-data',
            File::get(base_path('bin/subir-archivos-s3.sh')),
        );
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
        $this->beforeApplicationDestroyed(fn () => $this->desenlazar($enlace));
    }

    /** Quita solo el enlace, nunca lo que hay detrás. */
    private function desenlazar(string $enlace): void
    {
        PHP_OS_FAMILY === 'Windows' ? @rmdir($enlace) : @unlink($enlace);
    }

    /** @return array<string, string> */
    private function contenido(string $carpeta): array
    {
        $archivos = [];
        foreach (File::allFiles($carpeta, true) as $archivo) {
            $archivos[$archivo->getRelativePathname()] = $archivo->getContents();
        }

        return $archivos;
    }

    private function falso(string $programa, string $cuerpo): void
    {
        File::put("$this->dir/falsos/$programa", "#!/usr/bin/env bash\n$cuerpo\n");
        chmod("$this->dir/falsos/$programa", 0755);
    }

    /** La copia del guion, corrida desde otra carpeta. `$carpeta` es DOCUMENTA_DIR; null, sin ella. */
    private function pasada(array $entorno = [], ?string $carpeta = '"$raiz/app"'): Process
    {
        $documenta = $carpeta === null ? 'unset DOCUMENTA_DIR' : "export DOCUMENTA_DIR=$carpeta";

        // Los falsos van de primeros dentro de bash: nunca se llama al `aws` real.
        $proceso = new Process(
            [$this->bash(), '-c', 'raiz="$(cd .. && pwd)"; PATH="$raiz/falsos:$PATH"; '.$documenta.'; exec bash "$raiz/copia/subir-archivos-s3.sh"'],
            "$this->dir/fuera",
            $entorno + ['AWS_BUCKET' => 'bucket-de-prueba', 'AWS_DEFAULT_REGION' => 'us-east-2', 'HOME' => $this->dir],
        );
        $proceso->run();

        return $proceso;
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
    private function llamadas(string $programa): array
    {
        $registro = "$this->dir/fuera/llamadas-$programa";

        return File::exists($registro) ? file($registro, FILE_IGNORE_NEW_LINES) : [];
    }
}
