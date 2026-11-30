<?php

namespace App\Http\Controllers;

use App\Enums\AccionAuditoria;
use App\Models\UsuarioHc;
use App\Services\Auditor;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/** DOC-26 (UHC-09, plan D10): la foto vigente de una ficha. La ruta lleva `can:view`; el aislamiento lo da el binding. */
class UsuarioHcFotoController extends Controller
{
    public function __construct(private readonly Auditor $auditor) {}

    public function ver(UsuarioHc $usuarioHc): Response
    {
        // La relación solo devuelve una foto de esta misma ficha y a la que apunta foto_id.
        $foto = $usuarioHc->foto;
        $disco = Storage::disk(config('repositorio.disco'));
        abort_if($foto === null || ! $disco->exists($foto->ruta), 404);

        // Cada vez (PA-17): la foto no se ve en la lista y tampoco se guarda en la caché.
        $this->auditor->registrar(AccionAuditoria::UsuarioHcFotoVista, $usuarioHc, "Vio la foto de la ficha n.º {$usuarioHc->getKey()}");

        return response($disco->get($foto->ruta), 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; object-src 'self'; img-src 'self'",
            'Cache-Control' => 'no-store',
        ]);
    }
}
