<?php

namespace App\Http\Controllers;

use App\Enums\AccionAuditoria;
use App\Models\UsuarioHc;
use App\Services\Auditor;

/**
 * DOC-26 (UHC-14, plan D8): la pantalla de la caracterización. La ruta lleva `can:verCaracterizacion`;
 * el aislamiento por dependencia lo da el binding. Cada apertura queda en la auditoría, sin valores.
 */
class UsuarioHcCaracterizacionController extends Controller
{
    public function __construct(private readonly Auditor $auditor) {}

    public function ver(UsuarioHc $usuarioHc)
    {
        $this->auditor->registrar(AccionAuditoria::UsuarioHcConsultado, $usuarioHc,
            "Abrió la caracterización de la ficha n.º {$usuarioHc->getKey()}", ['parte' => 'caracterizacion']);

        return view('usuarios-hc.caracterizacion', ['ficha' => $usuarioHc]);
    }
}
