<?php

namespace App\Http\Controllers;

use App\Enums\AccionAuditoria;
use App\Models\Cierre;
use App\Services\AlmacenamientoDocumentos;
use App\Services\Auditor;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** DOC-30 (CIE-04, CA-03, CA-22, CA-23): el archivo guardado de un cierre, tal cual. La ruta lleva `can:descargar`; el aislamiento lo da el binding. */
class CierreController extends Controller
{
    public function __construct(
        private readonly Auditor $auditor,
        private readonly AlmacenamientoDocumentos $almacenamiento,
    ) {}

    public function descargar(Cierre $cierre): StreamedResponse
    {
        abort_if(! $this->almacenamiento->existeRuta($cierre->ruta), 404);

        $sede = $cierre->sede->nombre;

        // P-05. Sin barras: no valen en un nombre de archivo.
        $nombre = str_replace(['/', '\\'], '-', "Cierre {$cierre->periodo} {$sede} v{$cierre->version}.xlsx");

        // Primero se abre el archivo: lo que no se entrega no queda auditado (CA-44).
        $respuesta = $this->almacenamiento->respuesta($cierre->ruta, $nombre, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store',
        ], 'attachment');

        $this->auditor->registrar(
            AccionAuditoria::CierreDescargado, $cierre,
            "Descargó el cierre de {$sede}, ".Cierre::nombrePeriodo($cierre->periodo)." (v{$cierre->version})",
            ['sede' => $sede, 'mes' => $cierre->periodo, 'version' => $cierre->version],
        );

        return $respuesta;
    }
}
