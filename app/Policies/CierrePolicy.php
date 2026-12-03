<?php

namespace App\Policies;

use App\Models\Cierre;
use App\Models\User;
use App\Policies\Concerns\ExigeRegistroDelComponente;

/**
 * DOC-30 (plan D6): ver y descargar, cualquier rol (por ahora; en CIE-06 pasa a la regla
 * de DOC-29); cerrar y reabrir, Coordinación en adelante. No hay update ni delete (CA-25).
 */
class CierrePolicy
{
    use ExigeRegistroDelComponente;

    protected const MODULO = 'ingresos_egresos';

    public function viewAny(User $usuario): bool
    {
        return $usuario->rolEn($this->contexto->id()) !== null;
    }

    public function view(User $usuario, Cierre $cierre): bool
    {
        return $usuario->rolEn($cierre->dependencia_id) !== null;
    }

    public function descargar(User $usuario, Cierre $cierre): bool
    {
        return $this->view($usuario, $cierre);
    }

    public function create(User $usuario): bool
    {
        return $usuario->puedeGestionarEn($this->contexto->id());
    }

    public function reabrir(User $usuario, Cierre $cierre): bool
    {
        return $cierre->reabierto_en === null && $usuario->puedeGestionarEn($cierre->dependencia_id);
    }
}
