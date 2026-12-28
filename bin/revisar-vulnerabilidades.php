<?php

/**
 * DOC-39 (CA-49): decide si una imagen se puede desplegar. Lo corre .github/workflows/aws.yml.
 *
 *   php bin/revisar-vulnerabilidades.php <aceptadas.txt> <composer-audit.json> <inspector.json>…
 *
 * Los de Inspector son las páginas de `aws ecr describe-image-scan-findings`. Sale con 0 solo si hay
 * resultado de las dos revisiones y toda alta o crítica está aceptada por escrito. Lo que Composer trae
 * en `filter` (programas maliciosos) cuenta como crítica. Un `config.policy` en composer.json, o un
 * repositorio con su `filter` apagado, detienen. Ante la duda, 1.
 */
function detener(string $motivo): never
{
    fwrite(STDERR, "NO SE DESPLIEGA: {$motivo}\n");
    exit(1);
}

function leerJson(string $ruta): array
{
    $datos = is_file($ruta) ? json_decode((string) file_get_contents($ruta), true) : null;

    return is_array($datos) ? $datos : detener('no hay un resultado que leer en '.basename($ruta).'.');
}

/** @return array<string, array<string, true>> quiénes firmaron cada identificador */
function leerAceptadas(string $ruta): array
{
    $lineas = is_file($ruta) ? file($ruta, FILE_IGNORE_NEW_LINES) : false;
    if ($lineas === false) {
        detener('no está el archivo de vulnerabilidades aceptadas.');
    }

    $firmas = [];
    foreach ($lineas as $numero => $linea) {
        $linea = trim($linea);
        if ($linea === '' || $linea[0] === '#') {
            continue;
        }

        $partes = array_map('trim', explode('|', $linea));
        [$id, $razon, $quien, $fecha] = array_pad($partes, 4, '');
        $quien = strtolower(strtr($quien, ['é' => 'e', 'É' => 'e']));
        $dia = DateTime::createFromFormat('Y-m-d', $fecha);
        $hoy = (new DateTime('now', new DateTimeZone('America/Bogota')))->format('Y-m-d');

        if (count($partes) !== 4 || $id === '' || $razon === '' || ! in_array($quien, ['jose', 'edwar'], true)
            || ! $dia || $dia->format('Y-m-d') !== $fecha || $fecha > $hoy) {
            detener('la línea '.($numero + 1).' de las aceptadas no es «identificador | razón | José o Edwar | AAAA-MM-DD», con fecha de hoy o anterior.');
        }

        $firmas[$id][$quien] = true;
    }

    return $firmas;
}

if ($argc < 4) {
    detener('faltan archivos: aceptadas, composer audit y al menos una página de Inspector.');
}

// config.policy puede apagar las listas de Composer o sacar paquetes de ellas sin que quede rastro en el
// resultado, y nadie firmaría nada. config.audit no hace falta mirarlo: lo que ignora sale en
// `ignored-advisories`, que se revisa abajo.
$proyecto = leerJson(dirname(__DIR__).'/composer.json');
if (array_key_exists('policy', (array) ($proyecto['config'] ?? []))) {
    detener('composer.json trae «config.policy», que puede ocultar paquetes de la revisión: hay que quitarlo.');
}

// Cada repositorio de tipo composer puede apagar sus listas: `filter: false` todas, o `{"lista": false}` una.
foreach ((array) ($proyecto['repositories'] ?? []) as $nombre => $repositorio) {
    $filtro = is_array($repositorio) ? ($repositorio['filter'] ?? null) : null;
    if ($filtro === false || (is_array($filtro) && in_array(false, $filtro, true))) {
        detener("el repositorio «{$nombre}» de composer.json apaga con «filter» la revisión de paquetes maliciosos: hay que quitarlo.");
    }
}

$firmas = leerAceptadas($argv[1]);

/** @var list<array{ids: list<string>, critica: bool, de: string}> $graves */
$graves = [];

$composer = leerJson($argv[2]);
if (! isset($composer['advisories']) || ! is_array($composer['advisories'])) {
    detener('composer audit no dio un resultado.');
}
// Sin respuesta de un repositorio, una lista vacía no dice que no haya avisos.
if (! empty($composer['unreachable-repositories'])) {
    detener('composer audit no pudo consultar todos los repositorios.');
}

// Lo que composer.json ignore (config.audit) sale aparte y también necesita la aceptación escrita.
foreach ([$composer['advisories'], $composer['ignored-advisories'] ?? []] as $lista) {
    foreach ($lista as $paquete => $avisos) {
        foreach ($avisos as $aviso) {
            // Sin gravedad declarada no se puede asegurar que no sea alta.
            $gravedad = strtolower((string) ($aviso['severity'] ?? '')) ?: 'high';
            if (in_array($gravedad, ['high', 'critical'], true)) {
                $graves[] = [
                    // El GHSA viene en las fuentes del aviso.
                    'ids' => array_values(array_filter([
                        $aviso['cve'] ?? null, $aviso['advisoryId'] ?? null,
                        ...array_column($aviso['sources'] ?? [], 'remoteId'),
                    ])),
                    'critica' => $gravedad === 'critical',
                    'de' => "composer, {$paquete}",
                ];
            }
        }
    }
}

// Composer 2.10 pone aparte, en `filter`, los paquetes de sus listas (programas maliciosos): se tratan
// como una crítica. Sin identificador no hay cómo aceptarlos.
$filtrados = $composer['filter'] ?? [];
if (! is_array($filtrados)) {
    detener('composer audit trae una lista de paquetes filtrados que no se entiende.');
}
foreach ($filtrados as $paquete => $entradas) {
    foreach ((array) $entradas as $entrada) {
        $graves[] = [
            'ids' => array_values(array_filter([$entrada['id'] ?? null])),
            'critica' => true,
            'de' => "composer, {$paquete}, lista ".($entrada['listName'] ?? 'sin nombre'),
        ];
    }
}

$contadas = [];
$listadas = ['CRITICAL' => 0, 'HIGH' => 0];

foreach (array_slice($argv, 3) as $ruta) {
    $pagina = leerJson($ruta);
    $estado = $pagina['imageScanStatus']['status'] ?? 'sin estado';
    $hallazgos = $pagina['imageScanFindings'] ?? null;

    // ACTIVE es el estado de Inspector; la revisión básica (COMPLETE) no cuenta.
    if ($estado !== 'ACTIVE' || ! isset($hallazgos['imageScanCompletedAt'])) {
        detener("Inspector no dio un resultado (estado: {$estado}).");
    }

    foreach ($hallazgos['findingSeverityCounts'] ?? [] as $gravedad => $cuantas) {
        if (isset($listadas[$gravedad])) {
            $contadas[$gravedad] = max($contadas[$gravedad] ?? 0, $cuantas);
        }
    }

    foreach ($hallazgos['enhancedFindings'] ?? [] as $hallazgo) {
        $gravedad = $hallazgo['severity'] ?? '';
        // Una suprimida en AWS sigue contando: la aceptación es la del archivo.
        if (! isset($listadas[$gravedad]) || ($hallazgo['status'] ?? '') === 'CLOSED') {
            continue;
        }

        $listadas[$gravedad]++;
        $detalle = $hallazgo['packageVulnerabilityDetails'] ?? [];
        $graves[] = [
            'ids' => array_values(array_filter([$detalle['vulnerabilityId'] ?? null])),
            'critica' => $gravedad === 'CRITICAL',
            'de' => 'imagen, '.($detalle['vulnerablePackages'][0]['name'] ?? 'paquete sin nombre'),
        ];
    }
}

foreach ($contadas as $gravedad => $cuantas) {
    if ($cuantas > $listadas[$gravedad]) {
        detener("la lista de Inspector llegó incompleta ({$gravedad}: {$listadas[$gravedad]} de {$cuantas}).");
    }
}

$pendientes = [];
foreach ($graves as $grave) {
    $quienes = [];
    foreach ($grave['ids'] as $id) {
        $quienes += $firmas[$id] ?? [];
    }

    $faltan = array_filter([
        isset($quienes['jose']) ? null : 'José',
        ! $grave['critica'] || isset($quienes['edwar']) ? null : 'Edwar',
    ]);

    if ($faltan) {
        $pendientes[] = sprintf(
            '%s %s (%s): falta la firma de %s',
            $grave['critica'] ? 'CRÍTICA' : 'ALTA',
            $grave['ids'][0] ?? 'sin identificador',
            $grave['de'],
            implode(' y ', $faltan),
        );
    }
}

if ($pendientes) {
    detener("hay vulnerabilidades sin aceptar:\n".implode("\n", array_unique($pendientes)));
}

echo 'Sin vulnerabilidades altas ni críticas sin aceptar ('.count($graves)." aceptadas).\n";
