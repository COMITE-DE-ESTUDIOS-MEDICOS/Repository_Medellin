<?php

namespace Tests\Feature\SeguridadCctv;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Models\Auditoria;
use App\Models\CasoCctv;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\EnlaceTurno;
use App\Models\Marcacion;
use App\Models\Nodo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** DOC-33 v1.2 (CCTV-14): cerrar sin enlace un caso Abierto. */
class CerrarSinEnlaceTest extends TestCase
{
    use RefreshDatabase;

    private const MOTIVO = 'Se resolvió por radio desde la central.';

    private Dependencia $dependencia;

    private Componente $calle;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('repositorio.disco'));
        Carbon::setTestNow(Carbon::today()->setTime(11, 0));
        $this->dependencia = Dependencia::factory()->create();
        $this->calle = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle']);
    }

    private function usuario(RolDependencia $rol, bool $casilla = false): User
    {
        $usuario = $this->usuarioCon($rol, $this->dependencia, $this->calle);
        $usuario->dependencias()->updateExistingPivot($this->dependencia->id, ['responsable_cctv' => $casilla]);

        return $usuario->unsetRelation('dependencias');
    }

    private function caso(array $datos = []): CasoCctv
    {
        return CasoCctv::factory()->de($this->calle)->create($datos + ['requerido_at' => now()->subMinutes(90)]);
    }

    private function nodo(): Nodo
    {
        return Nodo::factory()->create(['componente_id' => $this->calle->id]);
    }

    private function cerrar(User $usuario, CasoCctv $caso, array $datos = [])
    {
        return $this->actingAs($usuario)->patch(route('admin.turnos.cctv.cerrar-sin-enlace', $caso), $datos + [
            'atendido_at' => now()->subMinutes(5)->format('Y-m-d\TH:i'),
            'motivo_cierre_sin_enlace' => self::MOTIVO,
            'derivacion_realizada' => 'si',
        ]);
    }

    public function test_ca26_quien_puede_cerrar_sin_enlace_y_en_que_estados(): void
    {
        foreach ([$this->usuario(RolDependencia::Edicion, true), $this->usuario(RolDependencia::Coordinacion), $this->usuario(RolDependencia::Administracion)] as $usuario) {
            $this->cerrar($usuario, $caso = $this->caso())->assertSessionHasNoErrors();
            $this->assertSame(CasoCctv::CERRADO, $caso->fresh()->estado);
        }

        $abierto = $this->caso();
        $this->cerrar($this->usuario(RolDependencia::Edicion), $abierto)->assertForbidden();
        $this->cerrar($this->usuario(RolDependencia::Lectura, true), $abierto)->assertForbidden();
        $this->assertSame(CasoCctv::ABIERTO, $abierto->fresh()->estado);

        $responsable = $this->usuario(RolDependencia::Edicion, true);
        foreach ([CasoCctv::ATENDIDO, CasoCctv::CERRADO, CasoCctv::ANULADO] as $estado) {
            $this->cerrar($responsable, $this->caso(['estado' => $estado]))->assertForbidden();
        }
    }

    public function test_ca26_la_hora_no_puede_ser_futura_ni_anterior_al_requerimiento_y_el_motivo_es_obligatorio(): void
    {
        $caso = $this->caso();
        $responsable = $this->usuario(RolDependencia::Edicion, true);

        $this->cerrar($responsable, $caso, ['atendido_at' => now()->addHour()->format('Y-m-d\TH:i')])
            ->assertSessionHasErrors('atendido_at', errorBag: 'cierreSinEnlace');
        $this->cerrar($responsable, $caso, ['atendido_at' => now()->subHours(3)->format('Y-m-d\TH:i')])
            ->assertSessionHasErrors('atendido_at', errorBag: 'cierreSinEnlace');
        $this->cerrar($responsable, $caso, ['motivo_cierre_sin_enlace' => ''])->assertSessionHasErrors('motivo_cierre_sin_enlace', errorBag: 'cierreSinEnlace');

        $this->assertSame(CasoCctv::ABIERTO, $caso->fresh()->estado);
    }

    public function test_ca27_cierra_con_tiempo_persona_nodo_motivo_y_auditoria(): void
    {
        $nodo = $this->nodo();
        $persona = Colaborador::factory()->en($this->calle, $nodo)->create(['documento' => '1017000111', 'cargo' => 'Operador']);
        $caso = $this->caso();
        $responsable = $this->usuario(RolDependencia::Edicion, true);

        $this->cerrar($responsable, $caso, ['cedula' => '1.017.000.111', 'justificacion' => 'Tráfico'])->assertSessionHasNoErrors();

        $caso->refresh();
        $this->assertSame(CasoCctv::CERRADO, $caso->estado);
        $this->assertSame(85, $caso->tiempo_respuesta_min);
        $this->assertSame($persona->id, $caso->colaborador_id);
        $this->assertSame(['1017000111', $persona->nombre, 'Operador'], [$caso->cedula, $caso->nombre, $caso->cargo]);
        $this->assertSame($nodo->id, $caso->nodo_id);
        $this->assertSame('Tráfico', $caso->justificacion);
        $this->assertSame(self::MOTIVO, $caso->motivo_cierre_sin_enlace);
        $this->assertSame([$responsable->id, now()->toDateTimeString()], [$caso->cerrado_por, $caso->cerrado_at->toDateTimeString()]);
        $this->assertSame(1, Auditoria::where('accion', AccionAuditoria::CasoCctvCerradoSinEnlace->value)->count());

        $this->actingAs($responsable)->get(route('admin.turnos.cctv.show', $caso))
            ->assertSee('Cerrado sin enlace')->assertSee(self::MOTIVO)->assertSee($persona->nombre);

        $tiempos = $this->actingAs($responsable)->get(route('admin.turnos.cctv.reporte'))->viewData('resumen')['tiempos'];
        $this->assertSame(1, $tiempos['Casos con tiempo']);
        $this->assertSame('1 h 25 min', $tiempos['Promedio']);
    }

    public function test_ca27_sin_cedula_es_atendido_desde_la_oficina_y_conserva_el_nodo_del_caso(): void
    {
        $nodoCaso = $this->nodo();
        $caso = $this->caso(['nodo_id' => $nodoCaso->id]);
        $responsable = $this->usuario(RolDependencia::Edicion, true);

        $this->cerrar($responsable, $caso)->assertSessionHasNoErrors();

        $caso->refresh();
        $this->assertNull($caso->colaborador_id);
        $this->assertSame($nodoCaso->id, $caso->nodo_id);
        $this->actingAs($responsable)->get(route('admin.turnos.cctv.show', $caso))->assertSee('Atendido desde la oficina');
    }

    public function test_ca27_la_cedula_debe_ser_de_una_persona_activa_del_componente_aunque_no_este_en_turno(): void
    {
        $otro = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Otro', 'slug' => 'otro']);
        Colaborador::factory()->en($otro)->create(['documento' => '2000']);
        Colaborador::factory()->en($this->calle)->inactivo()->create(['documento' => '3000']);
        $sinTurno = Colaborador::factory()->en($this->calle)->create(['documento' => '4000']);
        $caso = $this->caso();
        $responsable = $this->usuario(RolDependencia::Edicion, true);

        foreach (['2000', '3000', '9999'] as $cedula) {
            $this->cerrar($responsable, $caso, ['cedula' => $cedula])->assertSessionHasErrors('cedula', errorBag: 'cierreSinEnlace');
        }
        $this->assertSame(CasoCctv::ABIERTO, $caso->fresh()->estado);

        $this->cerrar($responsable, $caso, ['cedula' => '4000'])->assertSessionHasNoErrors();
        $this->assertSame($sinTurno->id, $caso->fresh()->colaborador_id);
    }

    public function test_ca28_gana_el_primero_entre_cerrar_sin_enlace_y_atender_por_el_enlace(): void
    {
        $persona = Colaborador::factory()->en($this->calle)->create(['documento' => '1017000111']);
        Marcacion::factory()->de($persona)->create(['marcada_at' => now()->subHours(3)]);
        $token = EnlaceTurno::generarToken();
        EnlaceTurno::factory()->de($this->calle)->conToken($token)->create(['tipo' => 'seguridad_cctv']);
        $responsable = $this->usuario(RolDependencia::Edicion, true);

        $caso = $this->caso(['numero' => 7]);
        $this->cerrar($responsable, $caso)->assertSessionHasNoErrors();
        $this->post(route('cctv.atender', ['token' => $token]), [
            'cedula' => '1017000111', 'numero' => '7', 'evidencia1' => $this->archivoJpg('uno.jpg'), 'derivacion_realizada' => 'si',
        ])->assertSessionHasErrors('numero');
        $this->assertNull($caso->fresh()->enlace_turno_id);

        $atendido = $this->caso(['numero' => 8, 'estado' => CasoCctv::ATENDIDO]);
        $this->cerrar($responsable, $atendido)->assertForbidden();
        $this->assertNull($atendido->fresh()->motivo_cierre_sin_enlace);
    }
}
