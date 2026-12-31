<?php

namespace App\Policies;

use App\Models\Componente;
use App\Models\User;
use App\Services\ContextoDependencia;

/**
 * Cambiar las reglas de un componente cambia cómo trabaja todo un equipo: es
 * de Coordinación en adelante, cada quien en el suyo (ComponenteScope). Sus
 * nodos van con él. Crearlo también es de Coordinación; nombre, módulos, estado y
 * eliminarlo, solo del superadministrador (DOC-37, D-7).
 */
class ComponentePolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->puedeGestionarEn(app(ContextoDependencia::class)->id());
    }

    /** DOC-37 (D-1): crear es de Coordinación en adelante; el acceso al nuevo se da en «Usuarios». */
    public function create(User $usuario): bool
    {
        return $usuario->puedeGestionarEn(app(ContextoDependencia::class)->id());
    }

    /** «Reglas y nodos»: Coordinación, y solo en el componente donde está parado. */
    public function update(User $usuario, Componente $componente): bool
    {
        return $usuario->puedeGestionarEn($componente->dependencia_id)
            && $componente->id === app(ContextoDependencia::class)->componenteId();
    }

    /** «Nombre y módulos» y activar/desactivar: solo el superadministrador, en la dependencia actual. */
    public function administrar(User $usuario, Componente $componente): bool
    {
        return (bool) $usuario->es_superadmin
            && $componente->dependencia_id === app(ContextoDependencia::class)->id();
    }

    /** Eliminar: administrar y el componente ya inactivo. */
    public function delete(User $usuario, Componente $componente): bool
    {
        return $this->administrar($usuario, $componente) && ! $componente->activo;
    }
}
