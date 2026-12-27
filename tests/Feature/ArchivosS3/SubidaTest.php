<?php

namespace Tests\Feature\ArchivosS3;

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * La pasada `bin/subir-archivos-s3.sh`, sobre una copia en una carpeta temporal
 * y con `aws` y `flock` falsos: no hay red.
 *
 * El `flock` falso solo muestra que el guion respeta su respuesta. El candado
 * real no se prueba aquí (Git Bash no trae `flock`): se comprueba en Linux (J-3).
 */
class SubidaTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'subida-s3-'.bin2hex(random_bytes(6));

        foreach (['bin', 'falsos', 'storage/logs', 'storage/app/private/documentos/1', 'storage/app/private/usuarios-hc', 'storage/app/private/cierres'] as $carpeta) {
            File::makeDirectory("$this->dir/$carpeta", 0755, true);
        }
        foreach (['documentos/1/a.pdf', 'usuarios-hc/foto.jpg', 'cierres/mes.xlsx'] as $archivo) {
            File::put("$this->dir/storage/app/private/$archivo", 'inventado');
        }
        File::copy(base_path('bin/subir-archivos-s3.sh'), "$this->dir/bin/subir-archivos-s3.sh");

        // `aws` anota lo que le piden y falla solo en la carpeta FALLA_EN.
        $this->falso('aws', 'echo "$*" >> llamadas-aws'."\n".'[[ "$3" == */"${FALLA_EN:-ninguna}" ]] && exit 2'."\n".'exit 0');
        $this->falso('flock', 'echo "$*" >> llamadas-flock'."\n".'exit "${FLOCK_SALIDA:-0}"');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    public function test_ca47_la_pasada_sube_las_tres_carpetas_con_candado_y_lo_anota(): void
    {
        $pasada = $this->pasada();

        $this->assertSame(0, $pasada->getExitCode(), $pasada->getOutput().$pasada->getErrorOutput());
        $this->assertSame(array_map(
            fn (string $c) => "s3 sync storage/app/private/$c s3://bucket-de-prueba/$c --region us-east-2 --only-show-errors",
            ['documentos', 'usuarios-hc', 'cierres'],
        ), $this->llamadas('aws'));
        $this->assertSame(['-n 9'], $this->llamadas('flock'));

        foreach (['inicio de la pasada', 'documentos: bien', 'usuarios-hc: bien', 'cierres: bien', 'fin de la pasada: bien'] as $linea) {
            $this->assertStringContainsString($linea, $pasada->getOutput());
        }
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
        File::delete("$this->dir/storage/app/private/usuarios-hc/foto.jpg");
        File::deleteDirectory("$this->dir/storage/app/private/cierres");

        $pasada = $this->pasada();

        $this->assertSame(0, $pasada->getExitCode(), $pasada->getOutput());
        $this->assertCount(1, $this->llamadas('aws'));
        $this->assertStringContainsString('usuarios-hc: sin archivos, se salta', $pasada->getOutput());
        $this->assertStringContainsString('cierres: sin archivos, se salta', $pasada->getOutput());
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

    private function falso(string $programa, string $cuerpo): void
    {
        File::put("$this->dir/falsos/$programa", "#!/usr/bin/env bash\n$cuerpo\n");
        chmod("$this->dir/falsos/$programa", 0755);
    }

    private function pasada(array $entorno = []): Process
    {
        // Los falsos van de primeros dentro de bash: nunca se llama al `aws` real.
        $proceso = new Process(
            [$this->bash(), '-c', 'PATH="$PWD/falsos:$PATH"; exec bash bin/subir-archivos-s3.sh'],
            $this->dir,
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
        $registro = "$this->dir/llamadas-$programa";

        return File::exists($registro) ? file($registro, FILE_IGNORE_NEW_LINES) : [];
    }
}
