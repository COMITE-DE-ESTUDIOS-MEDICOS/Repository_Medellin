<?php

namespace App\Policies;

use App\Models\Estadia;
use App\Models\User;
use App\Policies\Concerns\ExigeRegistroDelComponente;

/**
 * DOC-27 (plan D6): la lista la ve cualquier rol; registrar, ver y corregir piden
 * Edición; pasar del mes, reabrir y anular, Coordinación en adelante.
 */
class EstadiaPolicy
{
    use ExigeRegistroDelComponente;

    protected const MODULO = 'ingresos_egresos';

    public function viewAny(User $usuario): bool
    {
        return $usuario->rolEn($this->contexto->id()) !== null;
    }

    public function view(User $usuario, Estadia $estadia): bool
    {
        return $usuario->puedeEditarEn($estadia->dependencia_id);
    }

    public function create(User $usuario): bool
    {
        return $usuario->puedeEditarEn($this->contexto->id());
    }

    public function registrarEgreso(User $usuario, Estadia $estadia): bool
    {
        return $estadia->estado === Estadia::ACTIVA && $usuario->puedeEditarEn($estadia->dependencia_id);
    }

    public function corregir(User $usuario, Estadia $estadia): bool
    {
        return $estadia->estado !== Estadia::ANULADA && $usuario->puedeEditarEn($estadia->dependencia_id);
    }

    public function pasarDelMes(User $usuario): bool
    {
        return $usuario->puedeGestionarEn($this->contexto->id());
    }

    public function reabrir(User $usuario, Estadia $estadia): bool
    {
        return $estadia->estado === Estadia::EGRESADA && $usuario->puedeGestionarEn($estadia->dependencia_id);
    }

    public function anular(User $usuario, Estadia $estadia): bool
    {
        return $estadia->estado !== Estadia::ANULADA && $usuario->puedeGestionarEn($estadia->dependencia_id);
    }
}
