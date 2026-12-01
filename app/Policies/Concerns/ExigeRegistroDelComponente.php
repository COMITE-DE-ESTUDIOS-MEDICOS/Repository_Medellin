<?php

namespace App\Policies\Concerns;

use App\Models\User;
use App\Services\ContextoDependencia;
use Illuminate\Database\Eloquent\Model;

/**
 * DOC-27 (plan D6): sin módulo, todo negado (también al superadministrador); un
 * registro de otra dependencia o de otro componente, negado en cada método. Los
 * ids se comparan con (int): el driver puede devolverlos como texto.
 */
trait ExigeRegistroDelComponente
{
    use ExigeModulo {
        before as exigeModulo;
    }

    public function __construct(private readonly ContextoDependencia $contexto) {}

    public function before(User $usuario, string $habilidad, mixed $registro = null): ?bool
    {
        if ($this->exigeModulo($usuario) === false) {
            return false;
        }

        return $registro instanceof Model && (
            (int) $registro->dependencia_id !== $this->contexto->id()
            || (int) $registro->componente_id !== (int) $this->contexto->componenteId()
        ) ? false : null;
    }
}
