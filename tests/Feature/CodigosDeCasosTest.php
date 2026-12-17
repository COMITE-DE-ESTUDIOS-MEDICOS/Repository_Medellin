<?php

namespace Tests\Feature;

use App\Enums\RolDependencia;
use App\Models\CasoCctv;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Derivacion;
use App\Models\Nodo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** DOC-39 (CA-09): los códigos DC-… y CCTV-… siguen sin repetirse en cualquier motor (RN-29). */
class CodigosDeCasosTest extends TestCase
{
    use RefreshDatabase;

    public function test_ca09_los_codigos_de_los_casos_siguen_sin_repetirse(): void
    {
        Storage::fake(config('repositorio.disco'));
        Carbon::setTestNow(Carbon::today()->setTime(14, 0));

        $dependencia = Dependencia::factory()->create();
        $calle = Componente::factory()->create(['dependencia_id' => $dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $nodo = Nodo::factory()->create(['componente_id' => $calle->id]);
        $persona = Colaborador::factory()->en($calle, $nodo)->create();
        $usuario = $this->usuarioCon(RolDependencia::Edicion, $dependencia, $calle);
        $usuario->dependencias()->updateExistingPivot($dependencia->id, ['responsable_cctv' => true]);
        $usuario = $usuario->unsetRelation('dependencias');

        $derivar = fn () => $this->actingAs($usuario)->post(route('admin.turnos.derivaciones.store'), [
            'clave_formulario' => (string) Str::uuid(), 'componente_id' => $calle->id,
            'descripcion' => 'Habitante de calle requiere traslado.', 'remitente' => 'alcaldia',
            'ubicacion' => 'Cra. 65 #97-121 '.Str::random(4), 'comuna' => 5,
        ]);
        $registrar = fn () => $this->actingAs($usuario)->post(route('admin.turnos.cctv.store'), [
            'clave_formulario' => (string) Str::uuid(), 'entidad' => 'policia',
            'requerido_at' => now()->subHour()->format('Y-m-d\TH:i'), 'cedula_asignado' => $persona->documento,
            'nodo_id' => $nodo->id, 'descripcion' => 'Persona sospechosa frente al CAI.',
            'ubicacion' => 'Cra. 65 #97-121', 'comuna' => 5,
        ]);

        // Código siguiente.
        $derivar()->assertSessionHas('caso.creado.codigo', 'DC-001');
        $derivar()->assertSessionHas('caso.creado.codigo', 'DC-002');
        $registrar()->assertSessionHas('caso.creado.codigo', 'CCTV-001');
        $registrar()->assertSessionHas('caso.creado.codigo', 'CCTV-002');

        // El anterior eliminado (derivación) o anulado (CCTV) no se reutiliza.
        Derivacion::where('numero', 2)->firstOrFail()->delete();
        CasoCctv::where('numero', 2)->update(['estado' => CasoCctv::ANULADO]);
        $derivar()->assertSessionHas('caso.creado.codigo', 'DC-003');
        $registrar()->assertSessionHas('caso.creado.codigo', 'CCTV-003');

        $this->assertSame([1, 2, 3], Derivacion::withoutGlobalScopes()->orderBy('numero')->pluck('numero')->all());
        $this->assertSame([1, 2, 3], CasoCctv::withoutGlobalScopes()->orderBy('numero')->pluck('numero')->all());
    }
}
