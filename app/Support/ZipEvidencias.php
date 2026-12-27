<?php

namespace App\Support;

use App\Models\DocumentoVersion;
use App\Services\AlmacenamientoDocumentos;
use RuntimeException;
use ZipArchive;

/**
 * Un ZIP con un Excel y las imágenes de un reporte (DOC-33 v1.4, §12). Pensado para
 * que un rango grande salga completo o diga por qué no:
 *
 * - antes de armarlo se suma lo que pesan los archivos (`documento_versiones.tamano`):
 *   si pasa de `config('repositorio.zip_reportes')`, excedido() da el mensaje y no se arma;
 * - las imágenes van sin volver a comprimirlas (ya vienen comprimidas: comprimirlas otra
 *   vez solo gasta tiempo) y se leen del disco al cerrar el ZIP, no todas en memoria;
 * - un archivo que ya no está en el disco se salta.
 *
 * ponytail: con un disco que no es local (S3), cada imagen se baja a un temporal (rutaLocal)
 * antes de cerrar el ZIP, así que ocupa el doble en disco, y si una no llega completa no hay
 * ZIP; con rangos grandes, armar el ZIP en una cola.
 */
class ZipEvidencias
{
    /** @var array<string, DocumentoVersion> nombre dentro del ZIP => versión */
    private array $archivos = [];

    private int $bytes = 0;

    public function __construct(private AlmacenamientoDocumentos $almacenamiento) {}

    /** $nombre sin extensión: «CCTV-007 2026-12-03/soporte» → «…/soporte.jpg». */
    public function agregar(string $nombre, ?DocumentoVersion $version): void
    {
        if ($version === null || ! $this->almacenamiento->existe($version)) {
            return;
        }

        $this->archivos["{$nombre}.{$version->extension}"] = $version;
        $this->bytes += (int) $version->tamano;
    }

    public function cantidad(): int
    {
        return count($this->archivos);
    }

    public function megas(): int
    {
        return (int) ceil($this->bytes / 1048576);
    }

    /** Null si cabe; si no, el mensaje para la persona. */
    public function excedido(): ?string
    {
        $tope = config('repositorio.zip_reportes');

        if ($this->cantidad() > $tope['archivos_maximo']) {
            return "El rango tiene {$this->cantidad()} imágenes y una descarga lleva hasta {$tope['archivos_maximo']}. Acorta las fechas o usa un filtro y descarga por partes.";
        }

        if ($this->bytes > $tope['mb_maximo'] * 1048576) {
            return "Las imágenes del rango pesan unos {$this->megas()} MB y una descarga lleva hasta {$tope['mb_maximo']} MB. Acorta las fechas o usa un filtro y descarga por partes.";
        }

        return null;
    }

    /** Arma el ZIP en $ruta con el Excel ($excel) como $nombreExcel y las imágenes agregadas. */
    public function guardar(string $ruta, string $excel, string $nombreExcel): string
    {
        $zip = new ZipArchive;

        if ($zip->open($ruta, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear el ZIP.');
        }

        $zip->addFile($excel, $nombreExcel);

        foreach ($this->archivos as $nombre => $version) {
            $local = $this->almacenamiento->rutaLocal($version);

            if (is_file($local)) {
                $zip->addFile($local, $nombre);
            } else {
                $zip->addFromString($nombre, (string) $this->almacenamiento->contenido($version));
            }

            $zip->setCompressionName($nombre, ZipArchive::CM_STORE);
        }

        if (! $zip->close()) {
            throw new RuntimeException('No se pudo terminar el ZIP: '.$zip->getStatusString());
        }

        return $ruta;
    }
}
