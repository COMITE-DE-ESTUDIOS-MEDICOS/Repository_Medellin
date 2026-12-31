<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * DOC-39 (CA-48): `/health` dice si la aplicación llega a la base y a los archivos. Es público y lo
 * vigila una alarma: responde sin ningún detalle y el motivo queda en el registro. El balanceador usa
 * `/up`, que no depende de ninguno de los dos.
 */
class SaludController extends Controller
{
    public function __invoke(): Response
    {
        try {
            DB::select('select 1');

            // exists() y no fileExists(): además lista, y así un bucket que falta también da error.
            Storage::disk(config('repositorio.disco'))->exists('salud/no-existe');
        } catch (Throwable $e) {
            report($e);

            return response('error', 503);
        }

        return response('ok');
    }
}
