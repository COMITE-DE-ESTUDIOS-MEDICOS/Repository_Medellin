<?php

namespace App\Livewire\Turnos\Concerns;

use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** DOC-39 (CA-03): dos guardados a la vez desde una ventana de Filament. */
trait GuardaSinRepetir
{
    /**
     * Si otra persona guardó lo mismo entre la validación y el guardado, se
     * vuelve a validar el formulario, que ahora da el mensaje de la regla.
     */
    protected function guardarSinRepetir(Closure $guardar): mixed
    {
        try {
            // Se atrapa fuera de la transacción: en PostgreSQL, si no, todo lo que sigue falla.
            return DB::transaction($guardar);
        } catch (UniqueConstraintViolationException $e) {
            $this->getMountedActionSchema()->validate();

            throw $e;
        }
    }
}
