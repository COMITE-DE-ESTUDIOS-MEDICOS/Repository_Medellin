<?php

namespace Tests\Feature;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Models\Auditoria;
use App\Models\Dependencia;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * La lista de Auditoría no se cae con datos de dos niveles: la corrección de un caso de
 * Seguridad CCTV guarda «cambios» como campo → {antes, despues} (error 500 en pruebas, 2026-12-04).
 */
class AuditoriaDatosAnidadosTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    private User $administrador;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dependencia = Dependencia::factory()->create();
        $this->administrador = $this->usuarioCon(RolDependencia::Administracion, $this->dependencia);
    }

    private function registro(AccionAuditoria $accion, array $datos): void
    {
        Auditoria::create([
            'dependencia_id' => $this->dependencia->id, 'user_id' => $this->administrador->id,
            'accion' => $accion->value, 'descripcion' => 'Registro de prueba', 'datos' => $datos,
        ]);
    }

    public function test_la_correccion_de_un_caso_cctv_se_ve_con_antes_y_despues(): void
    {
        // La forma exacta que guarda CasoController@update.
        $this->registro(AccionAuditoria::CasoCctvCorregido, [
            'cambios' => [
                'ubicacion' => ['antes' => 'Cra. 65 #97-121', 'despues' => 'Cra. 70 #10-20'],
                'comuna' => ['antes' => 5, 'despues' => 7],
                'persona_asignada' => ['antes' => null, 'despues' => 'Ana Campo'],
            ],
            'motivo' => 'Dirección mal escrita',
        ]);

        $this->actingAs($this->administrador)->get(route('auditoria.index'))
            ->assertOk()
            ->assertSee('ubicacion: Cra. 65 #97-121 → Cra. 70 #10-20')
            ->assertSee('comuna: 5 → 7')
            ->assertSee('persona_asignada: (vacío) → Ana Campo')
            ->assertSee('motivo: Dirección mal escrita');
    }

    public function test_listas_y_pares_de_un_nivel_se_siguen_viendo(): void
    {
        $this->registro(AccionAuditoria::UsuarioActualizado, [
            'cambios' => ['nombre', 'rol'],
            'componente' => ['antes' => 'Calle', 'despues' => 'Básica'],
        ]);

        $this->actingAs($this->administrador)->get(route('auditoria.index'))
            ->assertOk()
            ->assertSee('cambios: nombre, rol')
            ->assertSee('componente: Calle → Básica');
    }

    public function test_cualquier_otro_anidamiento_tampoco_tumba_la_pagina(): void
    {
        $this->registro(AccionAuditoria::DerivacionActualizada, [
            'antes' => ['estado' => 'pendiente', 'etiquetas' => ['a', 'b'], 'otro' => ['x' => ['y' => 1]]],
            'activo' => true,
        ]);

        $this->actingAs($this->administrador)->get(route('auditoria.index'))
            ->assertOk()
            ->assertSee('estado: pendiente')
            ->assertSee('etiquetas: a, b');
    }
}
