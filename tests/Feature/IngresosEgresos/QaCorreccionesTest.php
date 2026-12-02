<?php

namespace Tests\Feature\IngresosEgresos;

use App\Enums\RolDependencia;
use App\Models\Estadia;
use App\Models\UsuarioHc;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Casos límite de corregir, reabrir y anular que encontró la revisión de QA (2026-12-02):
 * reabrir con la ficha fallecida, doble reabrir, fecha de fallecimiento futura, corregir un
 * dato de un egreso por fallecimiento sin tocar la ficha, el borde del mes y la hora exacta de salida.
 */
class QaCorreccionesTest extends TestCase
{
    use PreparaEstadias, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEstadias();
        $this->como($this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->basica));
    }

    private function egresada(array $cambios = []): Estadia
    {
        return Estadia::factory()->en($this->basica)->egresada()->create($cambios + [
            'usuario_hc_id' => $this->persona->id, 'sede_id' => $this->sede->id, 'sede_nombre' => $this->sede->nombre,
            'ingreso_en' => '2026-12-09 08:00', 'egreso_en' => '2026-12-09 12:00',
            'motivo_egreso' => 'evasion', 'motivo_egreso_texto' => 'Evasión',
        ]);
    }

    /** GRAVE: la persona está Fallecida en su ficha (egreso anterior por otro motivo). Reabrir la dejaría Activa dentro de una sede. Spec §7 (regla 9: estado vital al reabrir), §6 y RN-61. */
    public function test_doc27_reabrir_no_deja_activa_a_una_persona_fallecida_en_la_ficha(): void
    {
        $estadia = $this->egresada();
        $this->persona->forceFill(['estado_vital' => UsuarioHc::FALLECIDA])->save();

        $rechazada = false;
        try {
            $this->servicio()->reabrir($estadia->id, 0, 'Se registró la salida por error');
        } catch (ValidationException) {
            $rechazada = true;
        }

        $this->assertTrue($rechazada, 'Reabrir aceptó a una persona Fallecida y la dejó Activa.');
    }

    /** MEDIO: dos envíos de «Reabrir» (dos pestañas). El segundo lanza AuthorizationException, que la acción no captura (intentar solo atrapa ValidationException). Debería dar un aviso. Spec CA-08 (no duplicar) y CA-20. */
    public function test_doc27_reabrir_dos_veces_da_aviso_y_no_403(): void
    {
        $estadia = $this->egresada();
        $this->servicio()->reabrir($estadia->id, 0, 'Primera');

        $rechazada = false;
        try {
            $this->servicio()->reabrir($estadia->id, 0, 'Segunda');
        } catch (ValidationException) {
            $rechazada = true;
        }

        $this->assertTrue($rechazada, 'El segundo reabrir no dio un aviso de validación.');
    }

    /** DUDA DE SPEC: la fecha de fallecimiento no pasa por la regla «no futuras» (§7.4). Decidir si aplica a la fecha de fallecimiento. */
    public function test_doc27_fecha_de_fallecimiento_futura_se_rechaza(): void
    {
        $estadia = $this->egresada();

        $rechazada = false;
        try {
            $this->servicio()->corregirEgreso($estadia->id, 0, 'Error', [
                'motivo_egreso' => 'fallecimiento', 'fecha_fallecimiento' => '2026-12-20',
            ]);
        } catch (ValidationException) {
            $rechazada = true;
        }

        $this->assertTrue($rechazada, 'Se aceptó una fecha de fallecimiento futura.');
    }

    /** MEDIO: el egreso sigue en «Fallecimiento» (motivo sin cambio) y la ficha quedó Viva a mano. Corregir solo la observación no debería volver a marcarla Fallecida: spec §6 pide eso al corregir el motivo «a» Fallecimiento. RegistroEstadias::corregirEgreso, $aFallecida. */
    public function test_doc27_corregir_la_observacion_no_vuelve_a_fallecida_la_ficha(): void
    {
        $estadia = $this->egresada(['motivo_egreso' => 'fallecimiento', 'motivo_egreso_texto' => 'Fallecimiento']);
        $this->persona->forceFill(['estado_vital' => UsuarioHc::VIVA])->save();

        $this->servicio()->corregirEgreso($estadia->id, 0, 'Falta una nota', ['observacion_egreso' => 'Nota']);

        $this->assertSame(UsuarioHc::VIVA, UsuarioHc::withoutGlobalScopes()->find($this->persona->id)->estado_vital);
    }

    /** Pasa hoy: Edición corrige a la primera hora del límite (10/11 a las 12:00 a. m.). CA-06 y CA-28. */
    public function test_doc27_edicion_corrige_una_fecha_en_el_primer_instante_del_limite(): void
    {
        $this->como($this->edicion);
        $estadia = $this->egresada(['ingreso_en' => '2026-11-11 08:00', 'egreso_en' => '2026-11-11 12:00']);

        $this->servicio()->corregirIngreso($estadia->id, 0, 'Límite', ['ingreso_en' => '2026-11-10T00:00']);

        $this->assertSame('2026-11-10 00:00', Estadia::withoutGlobalScopes()->find($estadia->id)->ingreso_en->format('Y-m-d H:i'));
    }

    /** Pasa hoy: corregir la llegada a la hora exacta de la salida anterior se acepta. CA-04 y CA-25. */
    public function test_doc27_corregir_ingreso_a_la_hora_exacta_de_la_salida_anterior_se_acepta(): void
    {
        $this->egresada(['ingreso_en' => '2026-12-09 08:00', 'egreso_en' => '2026-12-09 12:00']);
        $estadia = $this->egresada(['ingreso_en' => '2026-12-09 13:00', 'egreso_en' => '2026-12-09 15:00']);

        $this->servicio()->corregirIngreso($estadia->id, 0, 'Hora exacta', ['ingreso_en' => '2026-12-09T12:00']);

        $this->assertSame('2026-12-09 12:00', Estadia::withoutGlobalScopes()->find($estadia->id)->ingreso_en->format('Y-m-d H:i'));
    }
}
