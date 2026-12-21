<?php

namespace Tests\Feature;

use App\Models\Aviso;
use App\Models\User;
use App\Services\Avisos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** DOC-38 (VER-04): pruebas de QA que intentan romper el número de versión y el aviso. */
class Doc38QaTest extends TestCase
{
    use RefreshDatabase;

    private array $archivos = [];

    protected function tearDown(): void
    {
        foreach ($this->archivos as $a) {
            @unlink($a);
        }
        parent::tearDown();
    }

    private function tmp(string $contenido): string
    {
        return $this->archivos[] = tap(tempnam(sys_get_temp_dir(), 'qa38'), fn ($r) => file_put_contents($r, $contenido));
    }

    public function test_qa_v2_10_contra_produccion_v2_9_en_pruebas(): void
    {
        $a = app(Avisos::class);
        $this->assertSame('v2.10-beta.3', $a->versionDePruebas("## v2.9\n- x\n", "## v2.9\n- x\n", 3));
        $this->assertSame('v2.10-beta.1', $a->versionDePruebas("## v2.10\n- x\n## v2.9\n", "## v2.9\n- x\n", 1));
        $this->assertSame('v2.11-beta.0', $a->versionDePruebas("## v2.9\n", "## v2.10\n", 0));
    }

    public function test_qa_ultima_anunciada_compara_como_numero(): void
    {
        Aviso::create(['titulo' => 'a', 'mensaje' => 'a', 'version' => 'v2.9', 'destinatarios' => 0]);
        Aviso::create(['titulo' => 'b', 'mensaje' => 'b', 'version' => 'v2.10', 'destinatarios' => 0]);
        $this->assertSame('v2.10', app(Avisos::class)->ultimaAnunciada());

        $archivo = $this->tmp("## v2.9\n- algo\n");
        $this->assertSame(1, Artisan::call('version:calcular', ['--changelog' => $archivo]));
    }

    public function test_qa_base_sin_avisos_acepta_cualquier_numero(): void
    {
        $archivo = $this->tmp("## Sin publicar\n\n## v2.7\n- algo\n");
        $this->assertSame(0, Artisan::call('version:calcular', ['--changelog' => $archivo]));
        $this->assertSame('v2.7', trim(Artisan::output()));
    }

    public function test_qa_changelog_de_main_ausente_o_ilegible_sale_en_rojo_en_pruebas(): void
    {
        $propio = $this->tmp("## v2.7\n- x\n");
        $this->assertSame(1, Artisan::call('version:calcular', ['--changelog' => $propio, '--produccion' => '/no/existe.md', '--k' => 2]));
        $this->assertStringContainsString('No se pudo leer', Artisan::output());

        $vacio = $this->tmp('');
        $this->assertSame(1, Artisan::call('version:calcular', ['--changelog' => $propio, '--produccion' => $vacio, '--k' => 2]));

        $binario = $this->tmp(random_bytes(200));
        $this->assertSame(1, Artisan::call('version:calcular', ['--changelog' => $propio, '--produccion' => $binario, '--k' => 2]));
    }

    public function test_qa_sin_publicar_ausente_o_vacia_y_sin_seccion_de_version(): void
    {
        $a = app(Avisos::class);
        $this->assertSame(0, $a->sinPublicar("## v2.6\n- algo\n"));
        $this->assertSame(0, $a->sinPublicar("## Sin publicar\n"));
        $this->assertSame(0, $a->sinPublicar("## Sin publicar\n\nSubtítulo:\n\n## v2.6\n- a\n"));
        $this->assertSame(2, $a->sinPublicar("## Sin publicar\n\n- a\nSub:\n* b\n\n## v2.6\n- c\n"));

        // Sección de la versión vacía: no se anuncia y el comando falla (rojo).
        config(['app.version' => 'v2.7']);
        $archivo = $this->tmp("## Sin publicar\n\n## v2.7\n\n## v2.6\n- a\n");
        $this->assertSame(1, Artisan::call('avisos:version', ['--changelog' => $archivo]));
        $this->assertSame(0, Aviso::count());
    }

    public function test_qa_vinetas_con_comillas_acentos_y_negrita_se_leen_completas(): void
    {
        $texto = "## v2.7\n\n- “Árbol” **ñandú:** `código` listo.\n- **Éxito:** ¿Qué tal?\n-  “Otra” con **negrita** al final **\n";
        $s = app(Avisos::class)->seccionDe('v2.7', $texto);
        $this->assertSame('“Árbol” ñandú: código listo. · Éxito: ¿Qué tal? · “Otra” con negrita al final', $s);
        $this->assertStringNotContainsString('*', $s);
        $this->assertStringNotContainsString('`', $s);
    }

    public function test_qa_no_se_anuncia_dos_veces_ni_con_texto_agregado(): void
    {
        $this->seed_usuario();
        $a = app(Avisos::class);
        $this->assertNotNull($a->anunciarVersion('v2.7', "## v2.7\n- a\n"));
        $this->assertNull($a->anunciarVersion('v2.7', "## v2.7\n- a\n- b\n"));
        $this->assertSame(1, Aviso::where('version', 'v2.7')->count());
    }

    public function test_qa_envio_que_falla_a_la_mitad_no_deja_aviso_ni_notificaciones(): void
    {
        foreach (range(1, 3) as $i) {
            User::factory()->create(['activo' => true]);
        }
        Event::listen(
            NotificationSending::class,
            function () {
                static $n = 0;
                if (++$n === 2) {
                    throw new \RuntimeException('cae a la mitad');
                }
            }
        );

        try {
            app(Avisos::class)->anunciarVersion('v2.7', "## v2.7\n- a\n");
            $this->fail('debía lanzar');
        } catch (\RuntimeException) {
        }

        $this->assertSame(0, Aviso::where('version', 'v2.7')->count());
        $this->assertSame(0, DatabaseNotification::count());
    }

    public function test_qa_beta_y_dev_no_anuncian_por_comando(): void
    {
        $archivo = $this->tmp("## v2.7\n- a\n");
        foreach (['v2.7-beta.3', 'v2.x-dev'] as $v) {
            config(['app.version' => $v]);
            $this->assertSame(0, Artisan::call('avisos:version', ['--changelog' => $archivo]));
        }
        $this->assertSame(0, Aviso::count());
    }

    private function seed_usuario(): void
    {
        User::factory()->create(['activo' => true]);
    }

    /**
     * El script real con programas simulados: si UN comando intermedio falla (set -e),
     * el sitio no debe quedar sin devolver permisos a www-data.
     *
     * @dataProvider comandosQueFallan
     */
    public function test_qa_si_un_comando_falla_los_permisos_se_devuelven_y_sale_rojo(string $falla): void
    {
        $bash = $this->bash();
        if ($bash === null) {
            $this->markTestSkipped('Sin bash.');
        }
        $dir = str_replace('\\', '/', sys_get_temp_dir()).'/qa38_'.uniqid();
        mkdir($dir.'/bin', 0777, true);
        mkdir($dir.'/storage/app', 0777, true);
        copy(base_path('bin/deploy.sh'), $dir.'/bin/deploy.sh');
        file_put_contents($dir.'/VERSION', "v2.6\n");
        file_put_contents($dir.'/simulados.sh', <<<'SH'
php() { echo "php $*" >> "$LOG"; [ "$2 $3" = "$FALLA" ] || [ "$2" = "$FALLA" ] && return 1; [ "$2" = "version:calcular" ] && echo v2.7; return 0; }
composer() { echo "composer $*" >> "$LOG"; [ "composer" = "$FALLA" ] && return 1; return 0; }
chown() { echo "chown $*" >> "$LOG"; }
chmod() { echo "chmod $*" >> "$LOG"; }
systemctl() { return 1; }
SH);
        $git = fn (string $a) => Process::fromShellCommandline('git -c user.name=t -c user.email=t@t.test '.$a, $dir)->mustRun();
        $git('init -q -b main');
        $git('add -A');
        $git('commit -q -m x');
        $git('update-ref refs/remotes/origin/main HEAD');

        $p = new Process([$bash, 'bin/deploy.sh'], $dir, ['BASH_ENV' => $dir.'/simulados.sh', 'LOG' => $dir.'/l.log', 'FALLA' => $falla]);
        $p->run();
        $llamadas = is_file($dir.'/l.log') ? file_get_contents($dir.'/l.log') : '';
        (new Process([$bash, '-c', 'rm -rf "$1"', 'x', $dir]))->run();

        $this->assertNotSame(0, $p->getExitCode(), 'debe salir en rojo');
        $this->assertStringEndsWith("php artisan up\n", str_replace("\r\n", "\n", $llamadas), 'debe levantar el sitio');
        $this->assertStringContainsString('chown -R www-data:www-data .', $llamadas, "tras fallar «{$falla}» no se devolvieron los permisos a www-data");
    }

    public static function comandosQueFallan(): array
    {
        return [
            'composer' => ['composer'],
            'migrate' => ['migrate'],
            'optimize:clear' => ['optimize:clear'],
            'config:cache' => ['config:cache'],
            'route:cache' => ['route:cache'],
            'view:cache' => ['view:cache'],
        ];
    }

    /**
     * CA-04 con rigor: un PR que trae dentro una fusion de main suma UNO, no dos
     * (con `--merges` en vez de `--first-parent` sumaria dos).
     */
    public function test_qa_ca04_fusion_interna_de_main_suma_uno(): void
    {
        $bash = $this->bash();
        if ($bash === null) {
            $this->markTestSkipped('Sin bash.');
        }
        $dir = str_replace('\\', '/', sys_get_temp_dir()).'/qa38k_'.uniqid();
        mkdir($dir.'/bin', 0777, true);
        mkdir($dir.'/storage/app', 0777, true);
        copy(base_path('bin/deploy.sh'), $dir.'/bin/deploy.sh');
        file_put_contents($dir.'/VERSION', "v2.6\n");
        file_put_contents($dir.'/.gitignore', "/VERSION\n/storage/\n/l.log\n/simulados.sh\n");
        file_put_contents($dir.'/CHANGELOG.md', "## v2.6\n- a\n");
        file_put_contents($dir.'/simulados.sh', <<<'SH'
php() { echo "php $*" >> "$LOG"; [ "$2" = "version:calcular" ] && echo v2.7-beta.0; return 0; }
composer() { return 0; }
chown() { return 0; }
chmod() { return 0; }
systemctl() { return 1; }
SH);
        $git = fn (string $a) => Process::fromShellCommandline('git -c user.name=t -c user.email=t@t.test '.$a, $dir)->mustRun();
        $git('init -q -b main');
        $git('add -A');
        $git('commit -q -m base');
        $git('update-ref refs/remotes/origin/main HEAD');
        $git('checkout -q -b develop');

        // main avanza (otro PR llega a main) y se sube a origin/main.
        $git('checkout -q main');
        file_put_contents($dir.'/otro.txt', 'x');
        $git('add -A');
        $git('commit -q -m otro-en-main');
        $git('update-ref refs/remotes/origin/main HEAD');

        // Un PR sobre develop que trae main adentro (fusion interna), y se fusiona a develop.
        $git('checkout -q develop');
        $git('checkout -q -b pr');
        file_put_contents($dir.'/pr.txt', 'x');
        $git('add -A');
        $git('commit -q -m pr-1');
        $git('merge -q --no-ff -m interna origin/main');
        $git('checkout -q develop');
        $git('merge -q --no-ff -m PR-pr pr');

        $p = new Process([$bash, 'bin/deploy.sh'], $dir, ['BASH_ENV' => $dir.'/simulados.sh', 'LOG' => $dir.'/l.log']);
        $p->run();
        $llamadas = is_file($dir.'/l.log') ? file_get_contents($dir.'/l.log') : '';
        (new Process([$bash, '-c', 'rm -rf "$1"', 'x', $dir]))->run();

        $this->assertStringContainsString('--k=1', $llamadas, 'un PR con una fusion de main adentro suma uno');
    }

    /** Sin esta linea, un despliegue rojo ya no revisa si el sitio responde. */
    public function test_qa_el_flujo_verifica_el_sitio_aunque_el_despliegue_falle(): void
    {
        $yml = file_get_contents(base_path('.github/workflows/deploy.yml'));
        $this->assertMatchesRegularExpression('/name: Verificar que el sitio responde\R\s+if: \$\{\{ !cancelled\(\) \}\}/', $yml);
    }

    private function bash(): ?string
    {
        if (DIRECTORY_SEPARATOR !== '\\') {
            return 'bash';
        }
        $e = new Process(['git', '--exec-path']);
        $e->run();
        for ($i = 0, $d = trim($e->getOutput()); $i < 4 && $d !== ''; $i++, $d = dirname($d)) {
            foreach (['/bin/bash.exe', '/usr/bin/bash.exe'] as $r) {
                if (is_file($d.$r)) {
                    return $d.$r;
                }
            }
        }

        return null;
    }
}
