<?php

namespace Tests\Feature;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * DOC-38 (VER-02): corre de verdad bin/deploy.sh en una carpeta temporal con un
 * repositorio git propio. Los programas del servidor (php, composer, chown, chmod,
 * systemctl) son funciones simuladas que anotan cada llamada, cargadas con BASH_ENV.
 * origin/main se crea con `git update-ref`, sin red.
 */
class DespliegueTest extends TestCase
{
    private string $dir;

    private string $bash;

    private string $log;

    protected function setUp(): void
    {
        parent::setUp();

        $bash = $this->ubicarBash();
        if ($bash === null) {
            $this->markTestSkipped('No hay bash disponible para correr bin/deploy.sh.');
        }
        $this->bash = $bash;

        $this->dir = str_replace('\\', '/', sys_get_temp_dir()).'/doc38_'.uniqid();
        $this->log = $this->dir.'/llamadas.log';
        mkdir($this->dir.'/bin', 0777, true);
        mkdir($this->dir.'/storage/app', 0777, true);
        copy(dirname(__DIR__, 2).'/bin/deploy.sh', $this->dir.'/bin/deploy.sh');

        file_put_contents($this->dir.'/CHANGELOG.md', "# Cambios\n\n## v2.6\n\n- algo\n");
        file_put_contents($this->dir.'/.gitignore', "/VERSION\n/storage/\n/llamadas.log\n/simulados.sh\n");
        file_put_contents($this->dir.'/VERSION', "v2.6\n");
        file_put_contents($this->dir.'/simulados.sh', <<<'SH'
php() {
  echo "php $*" >> "$LOG"
  case "$2" in
    version:calcular)
      if [ -n "${FAKE_VER_FALLA:-}" ]; then echo "$FAKE_VER_FALLA"; return 1; fi
      echo "${FAKE_VER:-v2.7}" ;;
    avisos:version)
      [ -n "${FAKE_ADVERTENCIA:-}" ] && echo "$FAKE_ADVERTENCIA"
      if [ -n "${FAKE_AVISO_FALLA:-}" ]; then echo "El envio fallo"; return 1; fi
      echo "v2.7 se anuncio a 23 personas." ;;
  esac
  return 0
}
composer() { echo "composer $*" >> "$LOG"; }
chown() { echo "chown $*" >> "$LOG"; }
chmod() { echo "chmod $*" >> "$LOG"; }
systemctl() { echo "systemctl $*" >> "$LOG"; }
SH);

        $this->git('init -q -b main');
        $this->git('add .');
        $this->git('commit -q -m base');
        $this->git('update-ref refs/remotes/origin/main HEAD');
    }

    protected function tearDown(): void
    {
        if (isset($this->dir) && is_dir($this->dir)) {
            (new Process([$this->bash, '-c', 'rm -rf "$1"', 'x', $this->dir]))->run();
        }
        parent::tearDown();
    }

    private function ubicarBash(): ?string
    {
        if (DIRECTORY_SEPARATOR !== '\\') {
            return (new Process(['bash', '-c', 'true']))->run() === 0 ? 'bash' : null;
        }
        // En Windows, el bash de Git y no el de WSL.
        $exec = new Process(['git', '--exec-path']);
        $exec->run();
        $raiz = trim($exec->getOutput());
        for ($i = 0, $d = $raiz; $i < 4 && $d !== ''; $i++, $d = dirname($d)) {
            foreach (['/bin/bash.exe', '/usr/bin/bash.exe'] as $rel) {
                if (is_file($d.$rel)) {
                    return $d.$rel;
                }
            }
        }

        return null;
    }

    private function git(string $args): string
    {
        $p = Process::fromShellCommandline(
            'git -c user.name=t -c user.email=t@t.test '.$args, $this->dir
        );
        $p->mustRun();

        return trim($p->getOutput());
    }

    /** Un «PR»: una rama con dos commits que se une a la actual sin avance rápido. */
    private function fusionar(string $rama): void
    {
        $actual = $this->git('branch --show-current');
        $this->git("checkout -q -b $rama");
        foreach ([1, 2] as $i) {
            file_put_contents($this->dir."/$rama-$i.txt", $i);
            $this->git('add .');
            $this->git("commit -q -m $rama-$i");
        }
        $this->git("checkout -q $actual");
        $this->git("merge -q --no-ff -m PR-$rama $rama");
    }

    /** @return array{0:int,1:string,2:string} código, salida, llamadas anotadas */
    private function desplegar(array $env = []): array
    {
        is_file($this->log) && unlink($this->log);
        $p = new Process([$this->bash, 'bin/deploy.sh'], $this->dir, $env + [
            'BASH_ENV' => $this->dir.'/simulados.sh',
            'LOG' => $this->log,
        ]);
        $p->run();

        return [
            (int) $p->getExitCode(),
            $p->getOutput().$p->getErrorOutput(),
            is_file($this->log) ? file_get_contents($this->log) : '',
        ];
    }

    private function version(): string
    {
        return trim(file_get_contents($this->dir.'/VERSION'));
    }

    public function test_doc38_ca04_la_version_no_depende_de_las_fusiones_y_un_pr_sube_k_en_uno(): void
    {
        $this->git('checkout -q -b develop');

        [$codigo, , $llamadas] = $this->desplegar(['FAKE_VER' => 'v2.7-beta.0']);
        $this->assertSame(0, $codigo);
        $this->assertStringContainsString('--produccion=storage/app/changelog-main.md --k=0', $llamadas);
        $this->assertSame('v2.7-beta.0', $this->version());
        // El CHANGELOG.md de main se lee de origin/main.
        $this->assertStringContainsString('## v2.6', file_get_contents($this->dir.'/storage/app/changelog-main.md'));

        // Un PR con dos commits adentro sube K en uno, no en tres.
        $this->fusionar('pr-uno');
        [, , $llamadas] = $this->desplegar(['FAKE_VER' => 'v2.7-beta.1']);
        $this->assertStringContainsString('--k=1', $llamadas);

        $this->fusionar('pr-dos');
        [, , $llamadas] = $this->desplegar(['FAKE_VER' => 'v2.7-beta.2']);
        $this->assertStringContainsString('--k=2', $llamadas);
        $this->assertSame('v2.7-beta.2', $this->version());

        // Producción no pasa opciones: lee su propio CHANGELOG.md y no hay etiqueta que cuente.
        $this->git('checkout -q main');
        [, , $llamadas] = $this->desplegar(['FAKE_VER' => 'v2.6']);
        $this->assertMatchesRegularExpression('/^php artisan version:calcular\s*$/m', $llamadas);
        $this->assertStringNotContainsString('rev-list', $llamadas);
    }

    public function test_doc38_ca07_con_advertencia_el_despliegue_termina_en_verde(): void
    {
        [$codigo, $salida, $llamadas] = $this->desplegar([
            'FAKE_ADVERTENCIA' => '::warning::7 novedades siguen en «Sin publicar» y no se anunciaron.',
        ]);

        $this->assertSame(0, $codigo);
        $this->assertStringContainsString('::warning::7 novedades', $salida);
        $this->assertStringNotContainsString('::error::', $salida);
        $this->assertStringContainsString('php artisan avisos:version', $llamadas);
        $this->assertSame('v2.7', $this->version());
    }

    public function test_doc38_ca08_si_no_se_puede_calcular_conserva_la_version_termina_todo_y_sale_en_rojo(): void
    {
        [$codigo, $salida, $llamadas] = $this->desplegar([
            'FAKE_VER_FALLA' => 'CHANGELOG.md no tiene una sección con número de versión.',
        ]);

        $this->assertSame(1, $codigo);
        $this->assertSame('v2.6', $this->version());
        $this->assertStringContainsString('::error::El sitio quedó actualizado y funcionando.', $salida);
        $this->assertStringContainsString('CHANGELOG.md no tiene una sección', $salida);
        $this->assertStringContainsString('Se conserva v2.6', $salida);
        $this->assertStringNotContainsString('avisos:version', $llamadas);
        $this->assertSitioTerminado($llamadas, $salida);
    }

    public function test_doc38_ca08_un_numero_con_formato_invalido_no_se_escribe_en_version(): void
    {
        [$codigo, $salida, $llamadas] = $this->desplegar(['FAKE_VER' => 'basura; rm -rf']);

        $this->assertSame(1, $codigo);
        $this->assertSame('v2.6', $this->version());
        $this->assertStringContainsString('Se conserva v2.6', $salida);
        $this->assertStringNotContainsString('avisos:version', $llamadas);
    }

    public function test_doc38_ca09_si_el_aviso_falla_el_sitio_queda_arriba_y_sale_en_rojo(): void
    {
        [$codigo, $salida, $llamadas] = $this->desplegar(['FAKE_AVISO_FALLA' => '1']);

        $this->assertSame(1, $codigo);
        $this->assertSame('v2.7', $this->version());
        $this->assertStringContainsString('::error::El sitio quedó actualizado y funcionando.', $salida);
        $this->assertStringContainsString('El aviso de v2.7 no salió', $salida);
        $this->assertStringContainsString('php artisan avisos:version', $llamadas);
        $this->assertSitioTerminado($llamadas, $salida);
    }

    /** Aun en rojo corrieron cachés, colas, permisos y recarga, y el sitio sale de mantenimiento. */
    private function assertSitioTerminado(string $llamadas, string $salida): void
    {
        $this->assertStringContainsString('php artisan config:cache', $llamadas);
        $this->assertStringContainsString('php artisan queue:restart', $llamadas);
        $this->assertStringContainsString('chown -R www-data:www-data .', $llamadas);
        $this->assertStringContainsString('chmod -R ug+rwX storage bootstrap/cache', $llamadas);
        $this->assertStringContainsString('systemctl reload', $llamadas);
        $this->assertStringContainsString('==> Despliegue completado', $salida);
        $this->assertStringEndsWith("php artisan up\n", str_replace("\r\n", "\n", $llamadas));
    }
}
