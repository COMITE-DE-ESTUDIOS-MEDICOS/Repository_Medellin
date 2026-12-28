<?php

namespace Tests\Feature\Aws;

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * DOC-39 (CA-49): la decisión sobre lo que encuentran Inspector y `composer audit`, con respuestas
 * de ejemplo. Los identificadores son inventados.
 */
class VulnerabilidadesTest extends TestCase
{
    private const ALTA = 'CVE-2000-0001';

    private const CRITICA = 'CVE-2000-0002';

    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'vulnerabilidades-'.uniqid();
        File::makeDirectory($this->carpeta);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->carpeta);

        parent::tearDown();
    }

    public function test_ca49_sin_resultado_no_se_despliega(): void
    {
        $limpio = ['advisories' => []];

        foreach ([
            'sin páginas de Inspector' => [$limpio, []],
            'revisión pendiente' => [$limpio, [['imageScanStatus' => ['status' => 'PENDING']]]],
            'revisión básica' => [$limpio, [$this->pagina([], 'COMPLETE')]],
            'sin terminar' => [$limpio, [['imageScanStatus' => ['status' => 'ACTIVE']]]],
            'respuesta vacía' => [$limpio, ['']],
            'composer sin respuesta' => ['', [$this->pagina([])]],
            'composer con otra cosa' => [['error' => 'x'], [$this->pagina([])]],
            'repositorio sin responder' => [$limpio + ['unreachable-repositories' => ['sin respuesta']], [$this->pagina([])]],
            'lista incompleta' => [$limpio, [$this->pagina([], 'ACTIVE', ['HIGH' => 1])]],
        ] as $caso => [$composer, $paginas]) {
            $this->assertSame(1, $this->revisar($composer, $paginas)->getExitCode(), $caso);
        }

        $this->assertSame(0, $this->revisar($limpio, [$this->pagina([])])->getExitCode());
    }

    public function test_ca49_una_alta_sin_aceptar_detiene_aunque_venga_en_otra_pagina_o_de_composer(): void
    {
        $inspector = $this->revisar(['advisories' => []], [
            $this->pagina([$this->hallazgo('CVE-2000-0003', 'MEDIUM')]),
            $this->pagina([$this->hallazgo(self::ALTA, 'HIGH', 'SUPPRESSED')]),
        ]);
        $this->assertSame(1, $inspector->getExitCode());
        $this->assertStringContainsString('ALTA '.self::ALTA, $inspector->getErrorOutput());
        $this->assertStringNotContainsString('CVE-2000-0003', $inspector->getErrorOutput());

        foreach (['high', 'critical', null] as $gravedad) {
            $composer = $this->revisar($this->composer($gravedad), [$this->pagina([])]);
            $this->assertSame(1, $composer->getExitCode(), (string) $gravedad);
        }

        $this->assertSame(0, $this->revisar($this->composer('medium'), [$this->pagina([])])->getExitCode());
    }

    public function test_ca49_una_critica_con_una_sola_firma_detiene(): void
    {
        $paginas = [$this->pagina([$this->hallazgo(self::CRITICA, 'CRITICAL')])];

        foreach (['José' => 'Edwar', 'Edwar' => 'José'] as $firma => $falta) {
            $revision = $this->revisar(['advisories' => []], $paginas, self::CRITICA." | Sin arreglo | {$firma} | 2026-12-28");

            $this->assertSame(1, $revision->getExitCode());
            $this->assertStringContainsString('falta la firma de '.$falta, $revision->getErrorOutput());
        }

        // Una alta la acepta José; la firma de Edwar no la reemplaza.
        $alta = $this->revisar(['advisories' => []], [$this->pagina([$this->hallazgo(self::ALTA, 'HIGH')])],
            self::ALTA.' | Sin arreglo | Edwar | 2026-12-28');
        $this->assertSame(1, $alta->getExitCode());
    }

    public function test_ca49_una_aceptacion_sin_razon_quien_o_fecha_no_vale(): void
    {
        foreach ([
            self::ALTA.' |  | José | 2026-12-28',
            self::ALTA.' | Sin arreglo | otra persona | 2026-12-28',
            self::ALTA.' | Sin arreglo | José | 28/12/2026',
            self::ALTA.' | Sin arreglo | José',
        ] as $linea) {
            $revision = $this->revisar(['advisories' => []], [$this->pagina([])], $linea);

            $this->assertSame(1, $revision->getExitCode(), $linea);
            $this->assertStringContainsString('la línea 1', $revision->getErrorOutput());
        }
    }

    public function test_ca49_lo_que_composer_ignora_tambien_necesita_la_firma(): void
    {
        $composer = ['advisories' => [], 'ignored-advisories' => ['a/b' => [['advisoryId' => 'PKSA-x', 'severity' => 'critical']]]];

        $revision = $this->revisar($composer, [$this->pagina([])]);
        $this->assertSame(1, $revision->getExitCode());
        $this->assertStringContainsString('CRÍTICA PKSA-x', $revision->getErrorOutput());

        $firmado = $this->revisar($composer, [$this->pagina([])],
            "PKSA-x | No se usa | José | 2026-12-28\nPKSA-x | De acuerdo | Edwar | 2026-12-28");
        $this->assertSame(0, $firmado->getExitCode(), $firmado->getErrorOutput());
    }

    public function test_ca49_un_paquete_en_la_lista_de_filtrados_de_composer_detiene(): void
    {
        // La forma de Composer 2.10 (Auditor y FilterListEntry). Vacía llega como [].
        $composer = ['advisories' => [], 'filter' => ['a/b' => [[
            'packageName' => 'a/b', 'listName' => 'malware', 'constraint' => '1.0.0', 'url' => null,
            'reason' => 'malware', 'id' => 'MAL-2000-1', 'source' => 'ejemplo',
        ]]]];

        $revision = $this->revisar($composer, [$this->pagina([])]);
        $this->assertSame(1, $revision->getExitCode());
        $this->assertStringContainsString('CRÍTICA MAL-2000-1 (composer, a/b, lista malware)', $revision->getErrorOutput());

        // Como una crítica: con una firma no basta.
        $jose = 'MAL-2000-1 | Falso positivo | José | 2026-12-28';
        $this->assertSame(1, $this->revisar($composer, [$this->pagina([])], $jose)->getExitCode());
        $firmado = $this->revisar($composer, [$this->pagina([])], $jose."\nMAL-2000-1 | De acuerdo | Edwar | 2026-12-28");
        $this->assertSame(0, $firmado->getExitCode(), $firmado->getErrorOutput());

        $composer['filter']['a/b'][0]['id'] = null;
        $this->assertSame(1, $this->revisar($composer, [$this->pagina([])], $jose)->getExitCode());

        $this->assertSame(1, $this->revisar(['advisories' => [], 'filter' => 'x'], [$this->pagina([])])->getExitCode());
        $this->assertSame(0, $this->revisar(['advisories' => [], 'filter' => []], [$this->pagina([])])->getExitCode());
    }

    public function test_ca49_una_de_composer_se_puede_aceptar_por_su_ghsa(): void
    {
        $composer = $this->composer('high');
        $composer['advisories']['ejemplo/paquete'][0]['sources'] = [['name' => 'GitHub', 'remoteId' => 'GHSA-aaaa-bbbb-cccc']];

        $revision = $this->revisar($composer, [$this->pagina([])], 'GHSA-aaaa-bbbb-cccc | No se usa | José | 2026-12-28');

        $this->assertSame(0, $revision->getExitCode(), $revision->getErrorOutput());
    }

    public function test_ca49_una_aceptacion_con_fecha_posterior_a_hoy_no_vale(): void
    {
        $paginas = [$this->pagina([$this->hallazgo(self::ALTA, 'HIGH')])];
        $bogota = now('America/Bogota');

        $hoy = $this->revisar(['advisories' => []], $paginas, self::ALTA.' | Sin arreglo | José | '.$bogota->format('Y-m-d'));
        $this->assertSame(0, $hoy->getExitCode(), $hoy->getErrorOutput());

        $manana = $this->revisar(['advisories' => []], $paginas,
            self::ALTA.' | Sin arreglo | José | '.$bogota->addDay()->format('Y-m-d'));
        $this->assertSame(1, $manana->getExitCode());
        $this->assertStringContainsString('la línea 1', $manana->getErrorOutput());
    }

    public function test_ca49_con_todo_aceptado_se_despliega(): void
    {
        $revision = $this->revisar(
            $this->composer('high'),
            [$this->pagina([$this->hallazgo(self::ALTA, 'HIGH'), $this->hallazgo(self::CRITICA, 'CRITICAL')], 'ACTIVE', ['HIGH' => 1, 'CRITICAL' => 1])],
            implode("\n", [
                '# comentario',
                self::ALTA.' | Sin arreglo en Debian | José | 2026-12-28',
                self::CRITICA.' | Sin arreglo en Debian | Jose | 2026-12-28',
                self::CRITICA.' | De acuerdo | Edwar | 2026-12-28',
                'PKSA-ejemplo | No se usa esa función | José | 2026-12-28',
            ]),
        );

        $this->assertSame(0, $revision->getExitCode(), $revision->getErrorOutput());
        $this->assertStringContainsString('3 aceptadas', $revision->getOutput());
    }

    public function test_ca49_la_lista_del_repositorio_se_puede_leer(): void
    {
        $revision = $this->revisar(['advisories' => []], [$this->pagina([])],
            File::get(base_path('docker/produccion/vulnerabilidades-aceptadas.txt')));

        $this->assertSame(0, $revision->getExitCode(), $revision->getErrorOutput());
    }

    private function hallazgo(string $id, string $gravedad, string $estado = 'ACTIVE'): array
    {
        return ['severity' => $gravedad, 'status' => $estado, 'packageVulnerabilityDetails' => [
            'vulnerabilityId' => $id, 'vulnerablePackages' => [['name' => 'paquete']],
        ]];
    }

    private function pagina(array $hallazgos, string $estado = 'ACTIVE', array $cuentas = []): array
    {
        return ['imageScanStatus' => ['status' => $estado], 'imageScanFindings' => [
            'imageScanCompletedAt' => '2026-12-28T10:00:00-05:00',
            'findingSeverityCounts' => $cuentas,
            'enhancedFindings' => $hallazgos,
        ]];
    }

    private function composer(?string $gravedad): array
    {
        return ['advisories' => ['ejemplo/paquete' => [
            ['advisoryId' => 'PKSA-ejemplo', 'cve' => null, 'severity' => $gravedad],
        ]]];
    }

    /** Las respuestas van como arreglo (se escriben en JSON) o como texto tal cual. */
    private function revisar(array|string $composer, array $paginas, string $aceptadas = ''): Process
    {
        $escribir = function (string $nombre, array|string $contenido): string {
            File::put($ruta = $this->carpeta.DIRECTORY_SEPARATOR.$nombre, is_array($contenido) ? json_encode($contenido) : $contenido);

            return $ruta;
        };

        $orden = [PHP_BINARY, base_path('bin/revisar-vulnerabilidades.php'),
            $escribir('aceptadas.txt', $aceptadas), $escribir('composer.json', $composer)];
        foreach ($paginas as $numero => $pagina) {
            $orden[] = $escribir("inspector-{$numero}.json", $pagina);
        }

        $proceso = new Process($orden);
        $proceso->run();

        return $proceso;
    }
}
