<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * DOC-39 (CA-47): comprueba que cada archivo que la base nombra está en el bucket
 * con el mismo tamaño. Solo lee: no deja auditoría porque no cambia datos.
 *
 * Mira siempre el disco `s3`, aunque la aplicación siga en `local`: se corre en el
 * VPS después de la última pasada de subida, antes de cambiar de disco.
 */
class VerificarArchivos extends Command
{
    protected $signature = 'archivos:verificar';

    protected $description = 'Comprueba que los archivos que nombra la base están en S3 con el mismo tamaño (solo lectura)';

    /** Las tablas que guardan la ruta y el tamaño de un archivo. */
    private const TABLAS = ['documento_versiones', 'recepciones', 'usuario_hc_fotos', 'cierres'];

    public function handle(): int
    {
        // DB::table, sin modelos: entran todas las dependencias y los documentos inactivos.
        // Una recepción apunta al mismo archivo que su versión: se cuenta una vez.
        $esperados = [];
        $sinRuta = 0;
        foreach (self::TABLAS as $tabla) {
            foreach (DB::table($tabla)->select('id', 'ruta', 'tamano')->cursor() as $fila) {
                // Sin carpeta principal habría que listar el bucket entero: se informa aparte.
                if (in_array(explode('/', (string) $fila->ruta)[0], ['', '.'], true)) {
                    $sinRuta++;
                    $this->line("Sin ruta válida: tabla {$tabla}, id {$fila->id}");

                    continue;
                }

                $esperados[$fila->ruta] = (int) $fila->tamano;
            }
        }

        // Cada carpeta principal se lista una sola vez: el listado ya trae los tamaños.
        $carpetas = array_unique(array_map(fn (string $ruta) => explode('/', $ruta)[0], array_keys($esperados)));

        $enBucket = [];
        foreach ($carpetas as $carpeta) {
            try {
                foreach (Storage::disk('s3')->getDriver()->listContents($carpeta, true) as $objeto) {
                    if ($objeto->isFile()) {
                        $enBucket[$objeto->path()] = $objeto->fileSize();
                    }
                }
            } catch (Throwable $e) {
                report($e);
                $this->error("No se pudo revisar la carpeta «{$carpeta}» en S3. La verificación no se completó. El detalle del motivo quedó en storage/logs.");

                return self::FAILURE;
            }
        }

        $faltan = 0;
        $distintos = 0;
        foreach ($esperados as $ruta => $tamano) {
            if (! isset($enBucket[$ruta])) {
                $faltan++;
                $this->line("Falta: {$ruta}");
            } elseif ($enBucket[$ruta] !== $tamano) {
                $distintos++;
                $this->line("Otro tamaño: {$ruta} (la base dice {$tamano} bytes; en S3 hay {$enBucket[$ruta]})");
            }
        }

        $resumen = 'Archivos revisados: '.count($esperados).". Faltan: {$faltan}. Con otro tamaño: {$distintos}.";

        if ($sinRuta) {
            $resumen .= " Filas sin ruta válida: {$sinRuta}.";
        }

        if ($faltan || $distintos || $sinRuta) {
            $this->error($resumen);

            return self::FAILURE;
        }

        $this->info($resumen);

        return self::SUCCESS;
    }
}
