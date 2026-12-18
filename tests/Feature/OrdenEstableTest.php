<?php

namespace Tests\Feature;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Models\Auditoria;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Marcacion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * DOC-39: MySQL y PostgreSQL desempatan distinto cuando la columna de orden se
 * repite. Los listados ordenan por fecha y, al final, por id: mismo orden en
 * cualquier motor y en cada lectura.
 */
class OrdenEstableTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_auditoria_con_la_misma_fecha_sale_por_id_descendente_y_estable(): void
    {
        $dependencia = Dependencia::factory()->create();
        $usuario = $this->usuarioCon(RolDependencia::Coordinacion, $dependencia);
        $fecha = now()->startOfMinute();

        $ids = collect(range(1, 8))->map(fn ($i) => Auditoria::create([
            'dependencia_id' => $dependencia->id, 'user_id' => $usuario->id,
            'accion' => AccionAuditoria::DocumentoCreado->value, 'descripcion' => "Registro {$i}",
            'created_at' => $fecha, 'updated_at' => $fecha,
        ])->id)->sortDesc()->values()->all();

        $leer = fn () => $this->actingAs($usuario)->get(route('auditoria.index'))
            ->assertOk()->viewData('registros')->pluck('id')->all();

        $this->assertSame($ids, $leer());
        $this->assertSame($ids, $leer());
    }

    public function test_las_marcaciones_con_la_misma_hora_salen_por_id_descendente_y_estables(): void
    {
        $dependencia = Dependencia::factory()->create();
        $calle = Componente::factory()->create(['dependencia_id' => $dependencia->id, 'nombre' => 'Calle']);
        $persona = Colaborador::factory()->en($calle)->create();
        $usuario = $this->usuarioCon(RolDependencia::Coordinacion, $dependencia);
        $hora = now()->startOfMonth();

        $ids = Marcacion::factory()->de($persona)->count(8)->create(['marcada_at' => $hora])
            ->pluck('id')->sortDesc()->values()->all();

        $leer = fn () => $this->actingAs($usuario)->get(route('admin.turnos.marcaciones.index'))
            ->assertOk()->viewData('marcaciones')->pluck('id')->all();

        $this->assertSame($ids, $leer());
        $this->assertSame($ids, $leer());
    }
}
