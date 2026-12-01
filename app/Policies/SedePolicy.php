<?php

namespace App\Policies;

use App\Models\Sede;
use App\Models\User;
use App\Policies\Concerns\ExigeRegistroDelComponente;

/** DOC-27 (plan D6, CA-01): las sedes las gestiona solo el superadministrador, parado en su componente. */
class SedePolicy
{
    use ExigeRegistroDelComponente;

    protected const MODULO = 'ingresos_egresos';

    public function viewAny(User $usuario): bool
    {
        return $usuario->es_superadmin;
    }

    public function view(User $usuario, Sede $sede): bool
    {
        return $usuario->es_superadmin;
    }

    public function create(User $usuario): bool
    {
        return $usuario->es_superadmin;
    }

    public function update(User $usuario, Sede $sede): bool
    {
        return $usuario->es_superadmin;
    }
}
