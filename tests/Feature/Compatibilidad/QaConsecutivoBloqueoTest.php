<?php

namespace Tests\Feature\Compatibilidad;

use App\Models\Carpeta;
use App\Models\Componente;
use App\Models\Derivacion;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * QA DOC-39 (CA-09): registrar un caso de derivación mientras se atiende el último no puede dar
 * bloqueo mutuo. Atender (enlace público) bloquea la fila del caso y después inserta carpetas y
 * documentos, que apuntan a la dependencia.
 */
class QaConsecutivoBloqueoTest extends DosProcesosTestCase
{
    public function test_ca09_qa_atender_el_ultimo_caso_mientras_se_registra_otro_no_da_bloqueo_mutuo(): void
    {
        $componente = Componente::factory()->create();
        $dependencia = $componente->dependencia_id;
        $ultimo = Derivacion::withoutGlobalScopes()->create([
            'dependencia_id' => $dependencia, 'componente_id' => $componente->id, 'numero' => 1,
            'remitente' => 'alcaldia', 'entidad' => 'Alcaldía', 'descripcion' => 'Caso.', 'ubicacion' => 'Allí',
            'estado' => Derivacion::PENDIENTE, 'fecha_requerimiento' => '2026-11-15', 'hora_requerimiento' => '09:00',
        ]);
        $registrar = 'Illuminate\Support\Facades\DB::transaction(fn () => App\Models\Dependencia::ultimoNumero('
            .$dependencia.', App\Models\Derivacion::class));
            return "OK";';

        $seDetuvo = null;
        $errorDeAtender = null;

        try {
            DB::transaction(function () use ($dependencia, $ultimo, $registrar, &$seDetuvo) {
                Derivacion::withoutGlobalScopes()->whereKey($ultimo->id)->lockForUpdate()->firstOrFail();
                $seDetuvo = $this->lanzar($registrar);

                Carpeta::withoutGlobalScopes()->create(['dependencia_id' => $dependencia, 'nombre' => 'Derivaciones · QA']);
            });
        } catch (QueryException $e) {
            $errorDeAtender = $e->getMessage();
        }

        $this->assertNull($errorDeAtender, 'Atender falló: '.$errorDeAtender);
        $this->assertSame('OK', $this->resultado(), 'Registrar el otro caso falló.');
        // En MariaDB registrar espera a quien atiende; en PostgreSQL no.
        $this->assertSame(DB::getDriverName() !== 'pgsql', $seDetuvo);
    }
}
