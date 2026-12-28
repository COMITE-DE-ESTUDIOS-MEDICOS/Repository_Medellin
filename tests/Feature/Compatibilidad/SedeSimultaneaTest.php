<?php

namespace Tests\Feature\Compatibilidad;

use App\Models\Estadia;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\IngresosEgresos\PreparaEstadias;

/** DOC-39 (CA-09): desactivar una sede mientras otra persona ingresa o egresa a alguien en ella. */
class SedeSimultaneaTest extends DosProcesosTestCase
{
    use PreparaEstadias;

    private User $super;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararEstadias();
        $this->super = User::factory()->superadmin()->create();
    }

    public function test_ca09_no_se_desactiva_una_sede_si_alguien_ingresa_a_la_vez(): void
    {
        $seDetuvo = false;

        DB::transaction(function () use (&$seDetuvo) {
            $this->ingresar();
            $seDetuvo = $this->lanzar($this->desactivar());
        });

        $this->assertStringStartsWith('RECHAZADA', $this->resultado());
        $this->assertTrue($this->sede->fresh()->activa);
        $this->assertTrue($seDetuvo, 'La desactivación no esperó al ingreso.');
        $this->assertSame(1, Estadia::where('sede_id', $this->sede->id)->where('estado', Estadia::ACTIVA)->count());
    }

    public function test_ca09_desactivar_una_sede_durante_un_egreso_no_da_bloqueo_mutuo(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('En MariaDB el cruce con un egreso puede dar 1213 ya hoy en producción (plan §8): la entrega no lo cambia.');
        }

        $estadia = Estadia::factory()->en($this->basica)->activa()->create([
            'usuario_hc_id' => $this->persona->id, 'sede_id' => $this->sede->id,
            'sede_nombre' => $this->sede->nombre, 'ingreso_en' => '2026-12-09 10:00:00',
        ]);

        // La desactivación entra cuando el egreso ya tomó la estadía (subió su revisión) y aún no la ha
        // guardado: al guardarla, PostgreSQL revisa las llaves foráneas y toma la sede.
        $seDetuvo = null;
        Estadia::updating(function () use (&$seDetuvo) {
            $seDetuvo = $this->lanzar($this->desactivar());
        });
        $this->servicio()->registrarEgreso($estadia->id, (int) $estadia->fresh()->revision, [
            'egreso_en' => '2026-12-10T12:00', 'motivo_egreso' => 'egreso_voluntario',
        ]);

        $this->assertStringStartsWith('RECHAZADA', $this->resultado());
        $this->assertTrue($this->sede->fresh()->activa);
        $this->assertSame(Estadia::EGRESADA, $estadia->fresh()->estado);
        $this->assertFalse($seDetuvo, 'La desactivación quedó esperando al egreso.');
    }

    /** Lo que hace el otro proceso: el superadministrador desactiva la sede. */
    private function desactivar(): string
    {
        return '$contexto = app(App\Services\ContextoDependencia::class);
            $contexto->establecer(App\Models\Dependencia::findOrFail('.$this->dependencia->id.'));
            $contexto->establecerComponente(App\Models\Componente::findOrFail('.$this->basica->id.'));
            Illuminate\Support\Facades\Auth::setUser(App\Models\User::findOrFail('.$this->super->id.'));
            try {
                app(App\Services\SedesIngresos::class)->cambiarActiva('.$this->sede->id.', false);

                return "DESACTIVADA";
            } catch (Illuminate\Validation\ValidationException $e) {
                return "RECHAZADA ".$e->getMessage();
            }';
    }
}
