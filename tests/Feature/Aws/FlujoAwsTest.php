<?php

namespace Tests\Feature\Aws;

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

/**
 * DOC-39 (CA-49): lo que dice el flujo de despliegue a AWS, y sus controles corridos con `aws`, `jq`
 * y `php` falsos. Que además funcione contra AWS se ve en el ensayo (J4-7).
 */
class FlujoAwsTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->carpeta = str_replace('\\', '/', sys_get_temp_dir()).'/flujo-'.uniqid();
        File::makeDirectory($this->carpeta.'/falsos', 0755, true);

        $this->falso('aws', <<<'SH'
            echo "aws $1 $2" >> "$REGISTRO"
            [ "$1 $2" = "$FALLA" ] && exit 255
            case "$*" in
              *desiredCount*"--services web "*|*"--services web "*desiredCount*)
                if ! grep -q "aws ecs wait" "$REGISTRO"; then
                  PEDIDAS_WEB="${PEDIDAS_ANTES-$PEDIDAS_WEB}"; SALIDA_PEDIDAS="${SALIDA_ANTES-$SALIDA_PEDIDAS}"
                fi ;;
            esac
            case "$1 $2" in
              "ecr describe-repositories") echo "registro.test/documenta" ;;
              "ecr describe-images")
                [ "$IMAGEN_EN_REGISTRO" = "si" ] && exit 0
                echo "An error occurred ($IMAGEN_EN_REGISTRO)" >&2
                exit 254 ;;
              "ecr describe-image-scan-findings")
                case "$*" in
                  *"--output text"*) printf '%s\n' "$INSPECTOR" ;;
                  *) echo '{}' ;;
                esac ;;
              "ecs describe-services")
                case "$*" in
                  *desiredCount*"--services web "*|*"--services web "*desiredCount*) echo "$PEDIDAS_WEB"; exit "$SALIDA_PEDIDAS" ;;
                  *desiredCount*) echo "$PEDIDAS_PROGRAMADOR"; exit "$SALIDA_PEDIDAS" ;;
                  *"--services web "*) echo "$EN_WEB" ;;
                  *) echo "$EN_PROGRAMADOR" ;;
                esac
                exit "$SALIDA_SERVICIOS" ;;
              "ecs describe-task-definition") echo '{}' ;;
              "ecs register-task-definition") echo "$REVISION_NUEVA" ;;
              "ecs run-task") echo "tarea-suelta" ;;
              "ecs describe-tasks")
                case "$*" in
                  *exitCode*) echo "$CODIGO" ;;
                  *) echo "motivo" ;;
                esac ;;
              "elbv2 describe-target-health") echo "$SALUD" ;;
            esac
            SH);
        $this->falso('jq', <<<'SH'
            case "$*" in
              *nextToken*) ;;
              *) cat > /dev/null
                 [ "$JQ" = "falla" ] && exit 5
                 [ "$JQ" = "vacio" ] || echo '{}' ;;
            esac
            SH);
        $this->falso('php', 'echo "php $*" >> "$REGISTRO"; exit "$REVISION"');
        $this->falso('composer', <<<'SH'
            echo "composer $1" >> "$REGISTRO"
            if [ "$1" = "--version" ]; then echo "$SALIDA_COMPOSER"; fi
            SH);
        $this->falso('docker', 'echo "docker $1" >> "$REGISTRO"; cat > /dev/null');
        $this->falso('curl', 'echo "curl" >> "$REGISTRO"');
        $this->falso('uname', 'echo aarch64');
        $this->falso('sleep', 'exit 0');
        $this->falso('seq', 'echo 1; echo 2');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->carpeta);

        parent::tearDown();
    }

    public function test_ca49_entra_por_oidc_y_no_trae_llaves_ni_datos_de_la_cuenta(): void
    {
        $flujo = $this->flujo();
        $texto = $this->texto();

        $this->assertSame(['contents' => 'read', 'id-token' => 'write'], $flujo['permissions']);
        $this->assertStringContainsString('role-to-assume: ${{ vars.AWS_ROL }}', $texto);
        $this->assertStringNotContainsString('secrets.', $texto);
        $this->assertDoesNotMatchRegularExpression(
            '/aws-access-key-id|aws-secret-access-key|\b(AKIA|ASIA)[0-9A-Z]{16}\b|arn:aws|\b\d{12}\b|\b(\d{1,3}\.){3}\d{1,3}\b/i',
            $texto,
        );

        // Cada acción, fijada por commit y no por etiqueta.
        foreach (array_filter(array_column($this->pasos(), 'uses')) as $accion) {
            $this->assertMatchesRegularExpression('/@[0-9a-f]{40}$/', $accion);
        }
    }

    public function test_ca49_ningun_trabajo_amplia_los_permisos_del_flujo(): void
    {
        foreach ($this->flujo()['jobs'] as $nombre => $trabajo) {
            // Los permisos de un trabajo reemplazan a los de arriba; «write-all» o «read-all» son un texto.
            $permisos = array_key_exists('permissions', $trabajo) ? $trabajo['permissions'] : [];
            $this->assertIsArray($permisos, $nombre);

            foreach ($permisos as $permiso => $nivel) {
                $this->assertContains("{$permiso}: {$nivel}",
                    ['contents: read', 'contents: none', 'id-token: write', 'id-token: none'], $nombre);
            }
        }
    }

    public function test_ca49_no_hay_otro_trabajo_que_pueda_desplegar(): void
    {
        // Las demás pruebas solo leen «desplegar»: otro trabajo quedaría sin revisar.
        $this->assertSame(['desplegar'], array_keys($this->flujo()['jobs']));
    }

    public function test_ca49_con_un_composer_anterior_a_2_10_no_sigue(): void
    {
        $paso = 'Revisar las dependencias de PHP';

        foreach (['2.10.0', '2.10.3', '2.11.0', '3.0.0'] as $version) {
            $revision = $this->correr($paso, ['SALIDA_COMPOSER' => "Composer version {$version} 2026-08-27 13:34:23\nPHP version 8.3.0"]);

            $this->assertSame(0, $revision->getExitCode(), $version.$revision->getOutput().$revision->getErrorOutput());
            $this->assertContains('composer audit', $this->registro(), $version);
        }

        foreach (['Composer version 2.9.8 2026-01-01', 'Composer version 2.2.25 2024-12-11', 'Composer version 1.10.27', 'otra cosa', ''] as $salida) {
            $revision = $this->correr($paso, ['SALIDA_COMPOSER' => $salida]);

            $this->assertSame(1, $revision->getExitCode(), $salida);
            $this->assertStringContainsString('::error::Se necesita Composer 2.10', $revision->getOutput(), $salida);
            $this->assertNotContains('composer audit', $this->registro(), $salida);
        }
    }

    public function test_ca49_se_dispara_a_mano_o_por_la_rama_de_ensayo_y_no_por_main(): void
    {
        $flujo = $this->flujo();

        $this->assertSame(['workflow_dispatch', 'push'], array_keys($flujo['on']));
        $this->assertSame(['branches' => ['ensayo/aws-4']], $flujo['on']['push']);
        $this->assertFalse($flujo['concurrency']['cancel-in-progress']);

        // El despliegue al VPS sigue siendo el de main y develop.
        $vps = Yaml::parseFile(base_path('.github/workflows/deploy.yml'));
        $this->assertSame(['main', 'develop'], $vps['on']['push']['branches']);
    }

    public function test_ca49_revisa_dependencias_y_no_reconstruye_una_etiqueta_que_existe(): void
    {
        $this->assertStringContainsString('composer audit --locked', $this->orden('Revisar las dependencias de PHP'));
        $this->assertStringContainsString('imageTag=$GITHUB_SHA', $this->orden('Buscar la imagen de este commit'));

        foreach (['Construir la imagen ARM64', 'Subir la imagen'] as $nombre) {
            $this->assertSame("env.CONSTRUIR == 'si'", $this->paso($nombre)['if']);
        }

        $construir = $this->orden('Construir la imagen ARM64');
        $this->assertStringContainsString('--platform linux/arm64', $construir);
        $this->assertStringContainsString('--build-arg "VERSION=$VERSION"', $construir);
    }

    public function test_ca49_espera_a_inspector_y_no_despliega_sin_su_resultado_ni_sin_revisarlo(): void
    {
        $esperar = $this->orden('Esperar a Inspector');
        $this->assertStringContainsString('"ACTIVE"', $esperar);
        $this->assertStringEndsWith('exit 1', trim($esperar));
        $this->assertStringContainsString('bin/revisar-vulnerabilidades.php', $this->orden('Decidir sobre las vulnerabilidades'));

        // La revisión no se salta nunca; los pasos de despliegue, solo con AWS_SOLO_CONSTRUIR. Ninguno
        // falla sin detener el flujo.
        foreach (['Esperar a Inspector', 'Decidir sobre las vulnerabilidades'] as $nombre) {
            $this->assertArrayNotHasKey('if', $this->paso($nombre));
            $this->assertArrayNotHasKey('continue-on-error', $this->paso($nombre));
        }
        foreach ([
            'Registrar las definiciones con la imagen nueva', 'Preparar la tarea suelta', 'Migrar',
            'Actualizar los servicios', 'Esperar y comprobar la version en servicio',
        ] as $nombre) {
            $this->assertSame("vars.AWS_SOLO_CONSTRUIR != 'si'", $this->paso($nombre)['if'], $nombre);
            $this->assertArrayNotHasKey('continue-on-error', $this->paso($nombre));
        }

        $this->assertEnOrden([
            'Subir la imagen', 'Esperar a Inspector', 'Decidir sobre las vulnerabilidades',
            'Registrar las definiciones con la imagen nueva', 'Migrar', 'Actualizar los servicios',
            'Esperar y comprobar la version en servicio', 'Anunciar la version',
        ]);
    }

    public function test_ca49_migra_leyendo_el_codigo_de_salida_y_no_cambia_cuantas_tareas_hay(): void
    {
        $this->assertStringContainsString('tarea.sh" php artisan migrate --force', $this->orden('Migrar'));

        $tarea = $this->orden('Preparar la tarea suelta');
        $this->assertStringContainsString('exitCode', $tarea);
        $this->assertStringContainsString('if [ "$codigo" != "0" ]', $tarea);

        $servicios = $this->orden('Actualizar los servicios');
        $this->assertSame(2, substr_count($servicios, 'aws ecs update-service'));
        $this->assertStringNotContainsString('desired-count', $this->texto());
        $this->assertStringNotContainsString('db:seed', $this->texto());
    }

    public function test_ca49_una_etiqueta_que_ya_existe_no_se_construye_otra_vez(): void
    {
        foreach (['si' => 'CONSTRUIR=no', 'ImageNotFoundException' => 'CONSTRUIR=si'] as $hay => $esperado) {
            $paso = $this->correr('Buscar la imagen de este commit', ['IMAGEN_EN_REGISTRO' => $hay]);

            $this->assertSame(0, $paso->getExitCode(), $paso->getErrorOutput());
            $this->assertContains($esperado, $this->entorno(), $hay);
        }

        $paso = $this->correr('Buscar la imagen de este commit', ['IMAGEN_EN_REGISTRO' => 'AccessDeniedException']);
        $this->assertNotSame(0, $paso->getExitCode());
    }

    public function test_ca49_sin_una_revision_terminada_de_inspector_el_paso_falla(): void
    {
        $terminada = $this->correr('Esperar a Inspector', ['INSPECTOR' => "ACTIVE\t2026-12-28T10:00:00"]);
        $this->assertSame(0, $terminada->getExitCode(), $terminada->getErrorOutput());

        foreach (["ACTIVE\tNone", 'ACTIVE', "PENDING\tNone", "COMPLETE\t2026-12-28T10:00:00", ''] as $estado) {
            $this->assertSame(1, $this->correr('Esperar a Inspector', ['INSPECTOR' => $estado])->getExitCode(), $estado);
        }

        $sinRespuesta = $this->correr('Esperar a Inspector', ['FALLA' => 'ecr describe-image-scan-findings']);
        $this->assertSame(1, $sinRespuesta->getExitCode());
    }

    public function test_ca49_si_la_revision_de_vulnerabilidades_dice_que_no_el_paso_falla(): void
    {
        $this->assertSame(0, $this->correr('Decidir sobre las vulnerabilidades')->getExitCode());

        $this->assertNotSame(0, $this->correr('Decidir sobre las vulnerabilidades', ['REVISION' => '1'])->getExitCode());
        $this->assertStringContainsString('php bin/revisar-vulnerabilidades.php', implode("\n", $this->registro()));
    }

    public function test_ca49_una_definicion_que_no_se_pudo_armar_no_se_registra(): void
    {
        $paso = 'Registrar las definiciones con la imagen nueva';

        $bien = $this->correr($paso);
        $this->assertSame(0, $bien->getExitCode(), $bien->getErrorOutput());
        $this->assertContains('DEFINICION_WEB=nueva', $this->entorno());
        $this->assertContains('DEFINICION_PROGRAMADOR=nueva', $this->entorno());

        foreach ([
            'sin leer el servicio' => ['FALLA' => 'ecs describe-services'],
            'lectura con error y respuesta' => ['SALIDA_SERVICIOS' => '255'],
            'servicio sin definición' => ['EN_WEB' => 'None'],
            'sin leer la definición' => ['FALLA' => 'ecs describe-task-definition'],
            'jq falla' => ['JQ' => 'falla'],
            'jq no escribe nada' => ['JQ' => 'vacio'],
            'AWS la rechaza' => ['FALLA' => 'ecs register-task-definition'],
            'sin revisión nueva' => ['REVISION_NUEVA' => 'None'],
        ] as $caso => $variables) {
            $this->assertNotSame(0, $this->correr($paso, $variables)->getExitCode(), $caso);
            $this->assertSame([], $this->entorno(), $caso);

            if (! in_array($caso, ['AWS la rechaza', 'sin revisión nueva'], true)) {
                $this->assertNotContains('aws ecs register-task-definition', $this->registro(), $caso);
            }
        }
    }

    public function test_ca49_si_la_migracion_no_sale_con_cero_el_paso_falla(): void
    {
        $preparar = $this->correr('Preparar la tarea suelta');
        $this->assertSame(0, $preparar->getExitCode(), $preparar->getErrorOutput());

        $bien = $this->correr('Migrar', ['CODIGO' => '0']);
        $this->assertSame(0, $bien->getExitCode(), $bien->getErrorOutput().$bien->getOutput());

        foreach (['1', 'None'] as $codigo) {
            $this->assertNotSame(0, $this->correr('Migrar', ['CODIGO' => $codigo])->getExitCode(), $codigo);
        }

        $this->assertNotSame(0, $this->correr('Migrar', ['FALLA' => 'ecs run-task'])->getExitCode());
    }

    public function test_ca49_el_despliegue_falla_si_no_queda_la_version_nueva_y_sana(): void
    {
        $paso = 'Esperar y comprobar la version en servicio';

        $bien = $this->correr($paso);
        $this->assertSame(0, $bien->getExitCode(), $bien->getErrorOutput().$bien->getOutput());

        foreach ([
            'web revertido' => ['EN_WEB' => 'anterior'],
            'programador revertido' => ['EN_PROGRAMADOR' => 'anterior'],
            'sin quedar estable' => ['FALLA' => 'ecs wait'],
            'ninguna sana' => ['SALUD' => 'unhealthy'],
            'una mala' => ['SALUD' => "healthy\tunhealthy"],
            'arrancando' => ['SALUD' => 'initial'],
            'sin tareas' => ['SALUD' => ''],
        ] as $caso => $variables) {
            $this->assertNotSame(0, $this->correr($paso, $variables)->getExitCode(), $caso);
        }

        $this->assertNotSame(0, $this->correr('Actualizar los servicios', ['FALLA' => 'ecs update-service'])->getExitCode());
    }

    public function test_ca57_con_el_servicio_en_cero_termina_bien_y_comprueba_la_version(): void
    {
        $paso = 'Esperar y comprobar la version en servicio';
        $enCero = ['PEDIDAS_WEB' => '0', 'PEDIDAS_PROGRAMADOR' => '1', 'SALUD' => ''];

        $bien = $this->correr($paso, $enCero);
        $this->assertSame(0, $bien->getExitCode(), $bien->getErrorOutput().$bien->getOutput());
        $this->assertStringContainsString('::warning::El servicio web pide 0 tareas', $bien->getOutput());
        $this->assertContains('aws ecs wait', $this->registro());
        $this->assertNotContains('aws elbv2 describe-target-health', $this->registro());

        foreach ([
            'web revertido' => ['EN_WEB' => 'anterior'],
            'programador revertido' => ['EN_PROGRAMADOR' => 'anterior'],
            'sin quedar estable' => ['FALLA' => 'ecs wait'],
        ] as $caso => $variables) {
            $this->assertNotSame(0, $this->correr($paso, $variables + $enCero)->getExitCode(), $caso);
        }

        // El flujo entero, con la entrada pública: no pide /health y llega al aviso de versión, que
        // sigue gobernado por su variable.
        foreach (['si' => 2, '' => 1] as $anunciar => $sueltas) {
            [$fallo, $llamadas] = $this->correrFlujo($enCero + ['AWS_ANUNCIAR_VERSION' => $anunciar]);

            $this->assertNull($fallo);
            $this->assertNotContains('aws elbv2 describe-target-health', $llamadas);
            $this->assertNotContains('curl', $llamadas);
            $this->assertCount($sueltas, array_keys($llamadas, 'aws ecs run-task', true));
        }

        // La guía no puede volver a decir que sin tarea la comprobación falla.
        $guia = preg_replace('/\s+/', ' ', File::get(base_path('docs/DESPLIEGUE-AWS.md')));
        $this->assertDoesNotMatchRegularExpression('/al menos una tarea|la última comprobación falla/u', $guia);
        $this->assertStringContainsString('sin tarea el flujo termina en verde', $guia);
    }

    public function test_ca57_con_el_servicio_encendido_comprueba_como_hoy(): void
    {
        $paso = 'Esperar y comprobar la version en servicio';

        foreach (['1', '2', '10'] as $pedidas) {
            // El programador en 0 no cuenta: lo que manda es el web.
            $encendido = ['PEDIDAS_WEB' => $pedidas, 'PEDIDAS_PROGRAMADOR' => '0'];

            $this->assertSame(0, $this->correr($paso, $encendido)->getExitCode(), $pedidas);
            $this->assertContains('aws elbv2 describe-target-health', $this->registro(), $pedidas);
            $this->assertSame([], $this->entorno(), $pedidas);

            foreach (['unhealthy', "healthy\tunhealthy", 'initial', ''] as $salud) {
                $this->assertNotSame(0, $this->correr($paso, $encendido + ['SALUD' => $salud])->getExitCode(), $pedidas.' '.$salud);
            }

            [$fallo, $llamadas] = $this->correrFlujo($encendido);
            $this->assertNull($fallo, $pedidas);
            $this->assertContains('curl', $llamadas, $pedidas);
        }
    }

    public function test_ca57_si_cambia_durante_la_espera_mira_el_balanceador(): void
    {
        $paso = 'Esperar y comprobar la version en servicio';

        foreach (['de 1 a 0' => ['1', '0'], 'de 0 a 1' => ['0', '1']] as $caso => [$antes, $despues]) {
            $cambio = ['PEDIDAS_ANTES' => $antes, 'PEDIDAS_WEB' => $despues];

            $mala = $this->correr($paso, $cambio + ['SALUD' => '']);
            $this->assertSame(1, $mala->getExitCode(), $caso);
            $this->assertStringContainsString('El balanceador no ve sanas las tareas.', $mala->getOutput(), $caso);
            $this->assertContains('aws elbv2 describe-target-health', $this->registro(), $caso);

            $this->assertSame(0, $this->correr($paso, $cambio)->getExitCode(), $caso);
            $this->assertContains('aws elbv2 describe-target-health', $this->registro(), $caso);
            $this->assertSame([], $this->entorno(), $caso);
        }
    }

    public function test_ca57_sin_saber_cuantas_tareas_hay_falla(): void
    {
        $paso = 'Esperar y comprobar la version en servicio';

        foreach ([
            'vacía' => ['PEDIDAS_WEB' => ''],
            'None' => ['PEDIDAS_WEB' => 'None'],
            'no es un número' => ['PEDIDAS_WEB' => 'dos'],
            'negativo' => ['PEDIDAS_WEB' => '-1'],
            'la consulta falla' => ['PEDIDAS_WEB' => '', 'SALIDA_PEDIDAS' => '255'],
            'falla y responde 0' => ['PEDIDAS_WEB' => '0', 'SALIDA_PEDIDAS' => '255'],
            'falla y responde 1' => ['PEDIDAS_WEB' => '1', 'SALIDA_PEDIDAS' => '255'],
            'solo la de antes, vacía' => ['PEDIDAS_ANTES' => '', 'PEDIDAS_WEB' => '0'],
            'solo la de antes, falla' => ['PEDIDAS_ANTES' => '0', 'PEDIDAS_WEB' => '0', 'SALIDA_ANTES' => '255', 'SALIDA_PEDIDAS' => '0'],
            'solo la de después, vacía' => ['PEDIDAS_ANTES' => '0', 'PEDIDAS_WEB' => ''],
            'solo la de después, falla' => ['PEDIDAS_ANTES' => '0', 'PEDIDAS_WEB' => '0', 'SALIDA_ANTES' => '0', 'SALIDA_PEDIDAS' => '255'],
        ] as $caso => $variables) {
            $proceso = $this->correr($paso, $variables);

            $this->assertNotSame(0, $proceso->getExitCode(), $caso);
            $this->assertStringContainsString('::error::No se pudo saber cuántas tareas', $proceso->getOutput(), $caso);
            $this->assertNotContains('aws elbv2 describe-target-health', $this->registro(), $caso);
            $this->assertSame([], $this->entorno(), $caso);
        }
    }

    public function test_ca49_renueva_la_sesion_antes_de_migrar_y_le_alcanza_el_tiempo(): void
    {
        $this->assertEnOrden(['Decidir sobre las vulnerabilidades', 'Renovar la sesion de AWS', 'Migrar']);
        $this->assertGreaterThanOrEqual(150, $this->flujo()['jobs']['desplegar']['timeout-minutes']);
    }

    public function test_ca49_anuncia_la_version_solo_si_la_variable_lo_pide(): void
    {
        $paso = $this->paso('Anunciar la version');

        $this->assertSame("vars.AWS_ANUNCIAR_VERSION == 'si' && vars.AWS_SOLO_CONSTRUIR != 'si'", $paso['if']);
        $this->assertTrue($paso['continue-on-error']);
        $this->assertSame(1, substr_count($this->texto(), 'php artisan avisos:version'));
    }

    public function test_ca49_solo_construir_no_migra_ni_actualiza_los_servicios(): void
    {
        // GitHub compara sin distinguir mayúsculas.
        foreach (['si', 'SI'] as $valor) {
            [$fallo, $llamadas] = $this->correrFlujo(['AWS_SOLO_CONSTRUIR' => $valor]);

            $this->assertNull($fallo, $valor);
            foreach (['composer audit', 'docker buildx', 'docker push', 'aws ecr describe-image-scan-findings'] as $llamada) {
                $this->assertContains($llamada, $llamadas, $valor);
            }
            $this->assertStringContainsString('php bin/revisar-vulnerabilidades.php', implode("\n", $llamadas));
            $this->assertDoesNotMatchRegularExpression('/^(aws (ecs|elbv2) |curl|php artisan)/m', implode("\n", $llamadas), $valor);
        }
    }

    public function test_ca49_solo_construir_tambien_se_detiene_si_la_revision_dice_que_no(): void
    {
        [$fallo] = $this->correrFlujo(['AWS_SOLO_CONSTRUIR' => 'si', 'REVISION' => '1']);
        $this->assertSame('Decidir sobre las vulnerabilidades', $fallo);

        [$fallo] = $this->correrFlujo(['AWS_SOLO_CONSTRUIR' => 'si', 'INSPECTOR' => "PENDING\tNone"]);
        $this->assertSame('Esperar a Inspector', $fallo);
    }

    public function test_ca49_sin_solo_construir_el_despliegue_sigue(): void
    {
        foreach (['', 'no'] as $valor) {
            [$fallo, $llamadas] = $this->correrFlujo(['AWS_SOLO_CONSTRUIR' => $valor]);

            $this->assertNull($fallo, $valor);
            foreach (['aws ecs register-task-definition', 'aws ecs run-task', 'aws ecs update-service', 'aws elbv2 describe-target-health', 'curl'] as $llamada) {
                $this->assertContains($llamada, $llamadas, $valor);
            }
            // Migrar y anunciar: dos tareas sueltas.
            $this->assertCount(2, array_keys($llamadas, 'aws ecs run-task', true), $valor);
        }
    }

    public function test_ca49_un_valor_mal_escrito_de_solo_construir_no_despliega(): void
    {
        foreach (['true', 'sí', '1', 'yes', 's', 'si '] as $valor) {
            [$fallo, $llamadas] = $this->correrFlujo(['AWS_SOLO_CONSTRUIR' => $valor]);

            $this->assertSame('Comprobar las variables del repositorio', $fallo, $valor);
            $this->assertSame([], $llamadas, $valor);
        }
    }

    /**
     * Corre los pasos en orden, saltando los que su `if` descarta y parando en el primero que falla.
     * Queda fuera el que cuenta la versión, que lee el repositorio.
     *
     * @param  array<string, string>  $variables
     * @return array{?string, list<string>} el paso que falló y lo que se llamó
     */
    private function correrFlujo(array $variables): array
    {
        $variables += [
            'AWS_ROL' => 'rol', 'AWS_REGION' => 'region', 'AWS_URL_PUBLICA' => 'https://documenta.test',
            'AWS_ANUNCIAR_VERSION' => 'si', 'IMAGEN_EN_REGISTRO' => 'ImageNotFoundException', 'VERSION' => 'v2.0',
        ];
        $llamadas = [];

        foreach ($this->pasos() as $paso) {
            if (! isset($paso['run']) || $paso['name'] === 'Calcular la version' || ! $this->cumple($paso['if'] ?? null, $variables)) {
                continue;
            }

            $proceso = $this->correr($paso['name'], $variables);
            array_push($llamadas, ...$this->registro());

            if ($proceso->getExitCode() !== 0) {
                return [$paso['name'], $llamadas];
            }

            foreach ($this->entorno() as $linea) {
                [$nombre, $valor] = explode('=', $linea, 2);
                $variables[$nombre] = $valor;
            }
        }

        return [null, $llamadas];
    }

    /** El `if` de un paso, solo en las formas que usa el flujo. */
    private function cumple(?string $condicion, array $variables): bool
    {
        foreach ($condicion === null ? [] : explode(' && ', $condicion) as $parte) {
            $this->assertSame(1, preg_match("/^(?:env|vars)\.(\w+) (==|!=) '([^']*)'$/", $parte, $m), $parte);

            if ((strcasecmp($variables[$m[1]] ?? '', $m[3]) === 0) !== ($m[2] === '==')) {
                return false;
            }
        }

        return true;
    }

    private function falso(string $nombre, string $cuerpo): void
    {
        File::put("{$this->carpeta}/falsos/{$nombre}", "#!/bin/sh\n".str_replace("\r", '', $cuerpo)."\n");
        chmod("{$this->carpeta}/falsos/{$nombre}", 0755);
    }

    /**
     * Corre el `run` de un paso como lo hace GitHub con `shell: bash`. Sin variables propias, todo
     * sale bien.
     *
     * @param  array<string, string>  $variables
     */
    private function correr(string $nombre, array $variables = []): Process
    {
        // En Windows se usa el `bash` de Git: el primero del PATH puede ser el de WSL.
        $sh = (new ExecutableFinder)->find('sh', null, ['C:\\Program Files\\Git\\usr\\bin', 'C:\\laragon\\bin\\git\\usr\\bin']);

        if ($sh === null) {
            $this->markTestSkipped('No hay «bash» para correr el flujo.');
        }

        $bash = dirname($sh).DIRECTORY_SEPARATOR.(PHP_OS_FAMILY === 'Windows' ? 'bash.exe' : 'bash');
        $this->assertSame('bash', $this->flujo()['defaults']['run']['shell']);

        File::put($this->carpeta.'/paso.sh', $this->orden($nombre));
        File::put($this->carpeta.'/github_env', '');
        File::delete($this->carpeta.'/registro');

        $proceso = new Process(
            [$bash, '-c', 'PATH="$(cd "$1" && pwd):$(dirname "$BASH"):$PATH"; export PATH; exec "$BASH" --noprofile --norc -eo pipefail "$2"',
                'bash', $this->carpeta.'/falsos', $this->carpeta.'/paso.sh'],
            null,
            array_merge([
                'RUNNER_TEMP' => $this->carpeta, 'GITHUB_ENV' => $this->carpeta.'/github_env', 'GITHUB_SHA' => 'abc123',
                'REGISTRO' => $this->carpeta.'/registro', 'IMAGEN' => 'registro.test/documenta:abc123',
                'AWS_REGISTRO' => 'documenta', 'AWS_CLUSTER' => 'grupo', 'AWS_CONTENEDOR' => 'app',
                'AWS_SERVICIO_WEB' => 'web', 'AWS_SERVICIO_PROGRAMADOR' => 'programador', 'AWS_SUBREDES' => 'subred',
                'AWS_GRUPO_SEGURIDAD' => 'grupo-seguridad', 'AWS_GRUPO_DESTINO' => 'destino', 'AWS_IP_PUBLICA' => 'DISABLED',
                'DEFINICION_WEB' => 'nueva', 'DEFINICION_PROGRAMADOR' => 'nueva', 'EN_WEB' => 'nueva',
                'EN_PROGRAMADOR' => 'nueva', 'REVISION_NUEVA' => 'nueva', 'IMAGEN_EN_REGISTRO' => 'si',
                'INSPECTOR' => "ACTIVE\t2026-12-28T10:00:00", 'REVISION' => '0', 'CODIGO' => '0',
                'SALUD' => "healthy\thealthy", 'FALLA' => '', 'JQ' => '', 'SALIDA_SERVICIOS' => '0',
                'PEDIDAS_WEB' => '1', 'PEDIDAS_PROGRAMADOR' => '0', 'SALIDA_PEDIDAS' => '0',
                'SALIDA_COMPOSER' => 'Composer version 2.10.3 2026-08-27 13:34:23',
            ], $variables),
        );
        $proceso->run();

        return $proceso;
    }

    /** @return list<string> lo que el paso dejó para los siguientes */
    private function entorno(): array
    {
        return $this->lineas('github_env');
    }

    /** @return list<string> lo que se llamó, en orden */
    private function registro(): array
    {
        return $this->lineas('registro');
    }

    private function lineas(string $archivo): array
    {
        $ruta = "{$this->carpeta}/{$archivo}";

        return is_file($ruta) ? array_values(array_filter(explode("\n", str_replace("\r", '', File::get($ruta))))) : [];
    }

    private function texto(): string
    {
        // Sin los comentarios, que no hacen nada.
        return preg_replace('/^\s*#.*\n/m', '', str_replace("\r", '', File::get(base_path('.github/workflows/aws.yml'))));
    }

    private function flujo(): array
    {
        return Yaml::parseFile(base_path('.github/workflows/aws.yml'));
    }

    private function pasos(): array
    {
        return $this->flujo()['jobs']['desplegar']['steps'];
    }

    private function paso(string $nombre): array
    {
        $paso = collect($this->pasos())->firstWhere('name', $nombre);
        $this->assertNotNull($paso, "Falta el paso «{$nombre}».");

        return $paso;
    }

    private function orden(string $nombre): string
    {
        return str_replace("\r", '', $this->paso($nombre)['run']);
    }

    private function assertEnOrden(array $nombres): void
    {
        $todos = array_column($this->pasos(), 'name');
        $posiciones = array_map(fn (string $nombre) => array_search($nombre, $todos, true), $nombres);

        $this->assertNotContains(false, $posiciones);
        $ordenadas = $posiciones;
        sort($ordenadas);
        $this->assertSame($ordenadas, $posiciones);
    }
}
