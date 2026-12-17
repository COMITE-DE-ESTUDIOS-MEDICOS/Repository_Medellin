<?php

namespace App\Http\Controllers;

use App\Enums\AccionAuditoria;
use App\Models\Cierre;
use App\Services\Auditor;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** DOC-30 (CIE-04, CA-03, CA-22, CA-23): el archivo guardado de un cierre, tal cual. La ruta lleva `can:descargar`; el aislamiento lo da el binding. */
class CierreController extends Controller
{
    public function __construct(private readonly Auditor $auditor) {}

    public function descargar(Cierre $cierre): StreamedResponse
    {
        $disco = Storage::disk(config('repositorio.disco'));
        abort_if(! $disco->exists($cierre->ruta), 404);

        $sede = $cierre->sede->nombre;
        $this->auditor->registrar(
            AccionAuditoria::CierreDescargado, $cierre,
            "Descargó el cierre de {$sede}, ".Cierre::nombrePeriodo($cierre->periodo)." (v{$cierre->version})",
            ['sede' => $sede, 'mes' => $cierre->periodo, 'version' => $cierre->version],
        );

        // P-05. Sin barras: no valen en un nombre de archivo.
        $nombre = str_replace(['/', '\\'], '-', "Cierre {$cierre->periodo} {$sede} v{$cierre->version}.xlsx");

        return $disco->download($cierre->ruta, $nombre, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store',
        ]);
    }
}
