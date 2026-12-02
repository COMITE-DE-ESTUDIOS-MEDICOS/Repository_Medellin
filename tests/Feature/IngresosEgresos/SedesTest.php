<?php

namespace Tests\Feature\IngresosEgresos;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Livewire\IngresosEgresos\Estadias;
use App\Livewire\IngresosEgresos\Sedes;
use App\Models\Auditoria;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Estadia;
use App\Models\Sede;
use App\Models\User;
use App\Services\ContextoDependencia;
use App\Services\SedesIngresos;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\TextInput;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** DOC-27 (IYE-07): la pieza «Sedes», solo del superadministrador. */
class SedesTest extends TestCase
{
    use PreparaEstadias, RefreshDatabase;

    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEstadias();
        $this->super = $this->como(User::factory()->superadmin()->create());
    }

    private function sedes(): SedesIngresos
    {
        return app(SedesIngresos::class);
    }

    private function activa(?Sede $sede = null): Estadia
    {
        $sede ??= $this->sede;

        return Estadia::factory()->en($this->basica)->activa()->create([
            'usuario_hc_id' => $this->persona->id, 'sede_id' => $sede->id,
            'sede_nombre' => $sede->nombre, 'ingreso_en' => '2026-12-09 10:00:00',
        ]);
    }

    private function auditorias(): int
    {
        return Auditoria::where('accion', AccionAuditoria::SedeGuardada->value)->count();
    }

    public function test_doc27_ca01_solo_el_superadministrador_gestiona_sedes_y_capacidad_con_motivo_e_historial(): void
    {
        Livewire::test(Sedes::class)
            ->assertCanSeeTableRecords([$this->sede])
            ->callAction(TestAction::make('crearSede')->table(), ['nombre' => 'Buenos Aires', 'capacidad' => 30, 'vigente_desde' => '2026-12-01'])
            ->assertNotified('Sede creada');

        $nueva = Sede::where('nombre', 'Buenos Aires')->firstOrFail();
        $this->assertSame($this->basica->id, $nueva->componente_id);
        $this->assertTrue($nueva->activa);
        $this->assertSame(30, $nueva->capacidadEn(now()));

        Livewire::test(Sedes::class)
            ->callAction(TestAction::make('renombrarSede')->table($nueva), ['nombre' => 'Buenos Aires II'])
            ->assertNotified('Sede renombrada');
        $this->assertSame('Buenos Aires II', $nueva->fresh()->nombre);

        // Sin motivo: se rechaza y no queda nada.
        Livewire::test(Sedes::class)
            ->callAction(TestAction::make('cambiarCapacidad')->table($nueva), ['capacidad' => 40, 'vigente_desde' => '2026-12-05', 'motivo' => ''])
            ->assertHasActionErrors(['motivo']);
        $this->assertSame(1, $nueva->capacidades()->count());
        $this->assertRechazo(fn () => $this->sedes()->cambiarCapacidad($nueva->id, 40, '2026-12-05', null), 'motivo', 'motivo');

        Livewire::test(Sedes::class)
            ->callAction(TestAction::make('cambiarCapacidad')->table($nueva), ['capacidad' => 40, 'vigente_desde' => '2026-12-05', 'motivo' => 'Se amplió el patio'])
            ->assertNotified('Capacidad cambiada');
        $this->assertSame([30, 40], $nueva->capacidades()->orderBy('id')->pluck('capacidad')->all());
        $this->assertSame(30, $nueva->capacidadEn(now()->setDate(2026, 12, 4)));
        $this->assertSame(40, $nueva->capacidadEn(now()));
        $this->assertSame('Se amplió el patio', $nueva->capacidades()->latest('id')->value('motivo'));
        $this->assertSame($this->super->id, $nueva->capacidades()->latest('id')->value('user_id'));

        Livewire::test(Sedes::class)
            ->callAction(TestAction::make('desactivarSede')->table($nueva))
            ->assertNotified('Sede desactivada');
        $this->assertFalse($nueva->fresh()->activa);

        Livewire::test(Sedes::class)
            ->callAction(TestAction::make('activarSede')->table($nueva))
            ->assertNotified('Sede activada');
        $this->assertTrue($nueva->fresh()->activa);
    }

    public function test_doc27_ca01_los_demas_roles_no_ven_la_pieza_ni_llaman_las_acciones(): void
    {
        $usuarios = [
            'lider' => $this->usuarioCon(RolDependencia::Administracion, $this->dependencia),
            'coordinacion' => $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->basica),
            'edicion' => $this->edicion,
            'lectura' => $this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica),
        ];

        foreach ($usuarios as $rol => $usuario) {
            // La pieza montada por el superadministrador; el clic llega con otro usuario en la sesión.
            $this->como($this->super);
            $pieza = Livewire::test(Sedes::class);

            $this->como($usuario);
            $this->actingAs($usuario)->get(route('ingresos-egresos.index'))->assertOk()->assertDontSee('Crear sede');

            // Montarla o llamar una acción (como la llama el navegador): 403.
            Livewire::test(Sedes::class)->assertForbidden();
            $pieza->call('mountAction', 'desactivarSede', [], ['table' => true, 'recordKey' => $this->sede->id])->assertForbidden();

            // El servicio, llamado directo.
            foreach ([
                fn () => $this->sedes()->crear(['nombre' => 'X', 'capacidad' => 5, 'vigente_desde' => '2026-12-01']),
                fn () => $this->sedes()->renombrar($this->sede->id, 'Otra'),
                fn () => $this->sedes()->cambiarCapacidad($this->sede->id, 9, '2026-12-01', 'Motivo'),
                fn () => $this->sedes()->cambiarActiva($this->sede->id, false),
            ] as $llamada) {
                try {
                    $llamada();
                    $this->fail("$rol no debía poder.");
                } catch (AuthorizationException) {
                    $this->assertTrue(true);
                }
            }
        }

        $this->assertSame('San Cristóbal', $this->sede->fresh()->nombre);
        $this->assertTrue($this->sede->fresh()->activa);
        $this->assertSame(0, $this->auditorias());

        $this->como($this->super);
        $this->actingAs($this->super)->get(route('ingresos-egresos.index'))->assertOk()->assertSee('Sedes');
    }

    public function test_doc27_iye07_el_nombre_es_unico_por_componente(): void
    {
        $this->assertRechazo(fn () => $this->sedes()->crear(['nombre' => 'San Cristóbal', 'capacidad' => 5, 'vigente_desde' => '2026-12-01']),
            'nombre', 'Ya hay una sede con ese nombre en el componente');

        $otra = Sede::factory()->en($this->basica)->create(['nombre' => 'Buenos Aires']);
        $this->assertRechazo(fn () => $this->sedes()->renombrar($otra->id, 'San Cristóbal'), 'nombre', 'Ya hay una sede con ese nombre');
        $this->sedes()->renombrar($this->sede->id, 'San Cristóbal'); // la propia se ignora

        Livewire::test(Sedes::class)
            ->callAction(TestAction::make('crearSede')->table(), ['nombre' => 'San Cristóbal', 'capacidad' => 5, 'vigente_desde' => '2026-12-01'])
            ->assertNotified('No se guardó');
        $this->assertSame(1, Sede::where('nombre', 'San Cristóbal')->count());

        // En otro componente, el mismo nombre se acepta.
        $this->como($this->super, $this->estabilizacion);
        $this->assertSame($this->estabilizacion->id, $this->sedes()->crear(['nombre' => 'San Cristóbal', 'capacidad' => 5, 'vigente_desde' => '2026-12-01'])->componente_id);
    }

    public function test_doc27_ca26_sede_con_personas_no_se_desactiva_e_inactiva_sigue_en_lo_anterior(): void
    {
        $this->activa();

        Livewire::test(Sedes::class)
            ->callAction(TestAction::make('desactivarSede')->table($this->sede))
            ->assertNotified('No se guardó');
        $this->assertRechazo(fn () => $this->sedes()->cambiarActiva($this->sede->id, false), 'activa', 'San Cristóbal tiene 1 persona dentro; regístrales el egreso antes de desactivarla');
        $this->assertTrue($this->sede->fresh()->activa);

        Estadia::where('sede_id', $this->sede->id)->update(['estado' => Estadia::EGRESADA]);
        $this->sedes()->cambiarActiva($this->sede->id, false);

        // Inactiva: no se ofrece en «Registrar ingreso», pero sigue en la lista y en el filtro.
        $this->como($this->edicion);
        $otra = Sede::factory()->en($this->basica)->create(['nombre' => 'Buenos Aires']);
        $estadia = Estadia::where('sede_id', $this->sede->id)->first();
        Livewire::test(Estadias::class)
            ->callAction(TestAction::make('registrarIngreso')->table(), [
                'usuario_hc_id' => $this->persona->id, 'sede_id' => $this->sede->id,
                'ingreso_en' => '2026-12-09T12:00', 'procedencia' => 'estabilizacion',
            ])
            ->assertHasActionErrors(['sede_id']);
        $this->assertSame(1, Estadia::count());
        $this->assertSame($otra->id, $this->servicio()->registrarIngreso($this->datosIngreso(['sede_id' => $otra->id, 'ingreso_en' => '2026-12-09T12:00']))[0]->sede_id);
        Livewire::test(Estadias::class)
            ->filterTable('sede_id', $this->sede->id)
            ->filterTable('estado', 'todas')
            ->assertCanSeeTableRecords([$estadia]);
    }

    public function test_doc27_ca26_renombrar_no_cambia_el_nombre_de_las_estadias_anteriores(): void
    {
        $estadia = $this->activa();

        $this->sedes()->renombrar($this->sede->id, 'San Cristóbal Norte');

        $this->assertSame('San Cristóbal Norte', $this->sede->fresh()->nombre);
        $this->assertSame('San Cristóbal', $estadia->fresh()->sede_nombre);
    }

    public function test_doc27_iye07_cada_accion_deja_auditoria_sin_datos_anidados(): void
    {
        $nueva = $this->sedes()->crear(['nombre' => 'Buenos Aires', 'capacidad' => 30, 'vigente_desde' => '2026-12-01']);
        $this->sedes()->renombrar($nueva->id, 'Buenos Aires II');
        $this->sedes()->cambiarCapacidad($nueva->id, 35, '2026-12-08', 'Más camas');
        $this->sedes()->cambiarActiva($nueva->id, false);
        $this->sedes()->cambiarActiva($nueva->id, true);

        $registros = Auditoria::where('accion', AccionAuditoria::SedeGuardada->value)->orderBy('id')->get();
        $this->assertCount(5, $registros);
        foreach ($registros as $r) {
            $this->assertSame($nueva->id, (int) $r->auditable_id);
            $this->assertSame($this->basica->id, $r->componente_id);
            $this->assertSame($this->super->id, $r->user_id);
            $this->assertNotContains(true, array_map('is_array', $r->datos ?? []));
        }
        $this->assertSame('30 desde 01/12/2026', $registros[0]->datos['capacidad']);
        $this->assertSame('35 desde 08/12/2026', $registros[2]->datos['capacidad']);
        $this->assertSame('Más camas', $registros[2]->datos['motivo']);
        $this->assertSame('desactivada', $registros[3]->datos['cambios']);

        // Rechazos y repetir lo mismo no auditan.
        $antes = $this->auditorias();
        $this->sedes()->cambiarActiva($nueva->id, true);
        $this->sedes()->renombrar($nueva->id, 'Buenos Aires II');
        $this->assertSame($antes, $this->auditorias());
    }

    public function test_doc27_iye07_otra_dependencia_u_otro_componente_no_se_ve_ni_se_toca(): void
    {
        $ajena = Sede::withoutEvents(fn () => Sede::factory()->en($this->componente2(Dependencia::factory()->create()))->create(['nombre' => 'Ajena']));
        $deEstabilizacion = Sede::withoutEvents(fn () => Sede::factory()->en($this->estabilizacion)->create(['nombre' => 'Estab']));

        Livewire::test(Sedes::class)
            ->assertCanSeeTableRecords([$this->sede])
            ->assertCanNotSeeTableRecords([$ajena, $deEstabilizacion]);

        foreach ([$ajena, $deEstabilizacion] as $sede) {
            try {
                $this->sedes()->cambiarActiva($sede->id, false);
                $this->fail('Debía ser No encontrado.');
            } catch (ModelNotFoundException) {
                $this->assertTrue($sede->fresh()->activa);
            }
        }
    }

    private function componente2(Dependencia $dependencia): Componente
    {
        return Componente::factory()->create(['dependencia_id' => $dependencia->id, 'nombre' => 'Básica', 'slug' => 'basica']);
    }

    public function test_doc27_iye07_la_tabla_muestra_capacidad_de_hoy_estado_y_personas_dentro(): void
    {
        $this->activa();
        $this->sedes()->cambiarCapacidad($this->sede->id, 25, '2026-12-05', 'Ampliación');
        $this->sedes()->cambiarCapacidad($this->sede->id, 99, '2027-01-01', 'Futura');

        Livewire::test(Sedes::class)
            ->assertTableColumnStateSet('capacidad_hoy', 25, $this->sede)
            ->assertTableColumnStateSet('dentro', 1, $this->sede)
            ->assertTableColumnStateSet('activa', true, $this->sede);
    }

    public function test_doc27_iye07_un_clic_viejo_sobre_una_sede_de_otro_componente_no_abre_nada_ni_cambia_nada(): void
    {
        $deEstabilizacion = $this->dentroDe($this->estabilizacion, fn () => Sede::factory()->en($this->estabilizacion)->create(['nombre' => 'Estab']));

        // Como la llama el navegador desde una pestaña vieja: Filament no encuentra la sede (los scopes
        // la esconden) y no abre la ventana. Los ayudantes de prueba (callAction) no pasan por ahí.
        Livewire::test(Sedes::class)
            ->call('mountAction', 'desactivarSede', [], ['table' => true, 'recordKey' => $deEstabilizacion->id])
            ->assertOk()
            ->assertSet('mountedActions', []);

        $this->assertTrue(Sede::withoutGlobalScopes()->find($deEstabilizacion->id)->activa);
        $this->assertSame(0, $this->auditorias());
    }

    public function test_doc27_iye07_espacios_repetidos_no_hacen_otro_nombre(): void
    {
        $this->assertRechazo(fn () => $this->sedes()->crear(['nombre' => '  San   Cristóbal ', 'capacidad' => 5, 'vigente_desde' => '2026-12-01']),
            'nombre', 'Ya hay una sede con ese nombre en el componente');

        $this->assertSame('Buenos Aires', $this->sedes()->crear(['nombre' => 'Buenos   Aires', 'capacidad' => 5, 'vigente_desde' => '2026-12-01'])->nombre);
    }

    public function test_doc27_iye07_si_el_indice_unico_salta_da_el_mismo_mensaje(): void
    {
        // Simula a otra persona que guarda el mismo nombre justo después de la validación.
        Sede::creating(function (Sede $sede) {
            Sede::flushEventListeners();
            \DB::table('sedes')->insert([
                'dependencia_id' => $sede->dependencia_id, 'componente_id' => $sede->componente_id,
                'nombre' => $sede->nombre, 'activa' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        $this->assertRechazo(fn () => $this->sedes()->crear(['nombre' => 'Carrera', 'capacidad' => 5, 'vigente_desde' => '2026-12-01']),
            'nombre', 'Ya hay una sede con ese nombre en el componente');
    }

    public function test_doc27_iye07_los_mensajes_dicen_que_corregir(): void
    {
        $crear = fn (array $datos) => fn () => $this->sedes()->crear($datos + ['nombre' => 'Nueva', 'capacidad' => 5, 'vigente_desde' => '2026-12-01']);

        $this->assertRechazo($crear(['nombre' => str_repeat('a', 121)]), 'nombre', 'El nombre de la sede puede tener hasta 120 caracteres.');
        $this->assertRechazo($crear(['capacidad' => 100000]), 'capacidad', 'La capacidad puede ser hasta 99.999 personas (5 dígitos).');
        $this->assertRechazo($crear(['capacidad' => 0]), 'capacidad', 'La capacidad es un número entero mayor que cero.');
        $this->assertRechazo($crear(['vigente_desde' => '2026-02-30']), 'vigente_desde', 'Elige desde qué fecha vale la capacidad.');
        $this->assertRechazo(fn () => $this->sedes()->cambiarCapacidad($this->sede->id, 40, '2026-12-05', '   '), 'motivo', 'Escribe el motivo del cambio de capacidad.');
        $this->assertRechazo(fn () => $this->sedes()->cambiarCapacidad($this->sede->id, 40, '2026-12-05', str_repeat('m', 501)), 'motivo', 'El motivo puede tener hasta 500 caracteres.');
        $this->assertSame(1, Sede::count());
        $this->assertSame(1, $this->sede->capacidades()->count());
    }

    public function test_doc27_iye07_la_capacidad_admite_hasta_cinco_digitos(): void
    {
        // La casilla no deja escribir más de 5 dígitos (máscara) y, si llegaran 6, el formulario los rechaza.
        Livewire::actingAs($this->super)->test(Sedes::class)
            ->mountAction(TestAction::make('cambiarCapacidad')->table($this->sede))
            ->assertFormFieldExists('capacidad', fn (TextInput $campo) => $campo->getMask() === '99999' && $campo->getType() === 'text');
        Livewire::actingAs($this->super)->test(Sedes::class)
            ->callAction(TestAction::make('cambiarCapacidad')->table($this->sede), ['capacidad' => 100000, 'vigente_desde' => '2026-12-05', 'motivo' => 'Prueba'])
            ->assertHasFormErrors(['capacidad']);
        $this->assertSame(1, $this->sede->capacidades()->count());

        $this->sedes()->cambiarCapacidad($this->sede->id, 99999, '2026-12-05', 'Tope');
        $this->assertSame(99999, $this->sede->capacidadEn(now()->setDate(2026, 12, 5)));
    }

    public function test_doc27_ca26_una_sede_inactiva_no_sale_entre_las_sedes_para_ingresar(): void
    {
        $otra = Sede::factory()->en($this->basica)->create(['nombre' => 'Buenos Aires']);
        $this->sedes()->cambiarActiva($this->sede->id, false);

        $this->como($this->edicion);
        $ofrecidas = (new \ReflectionMethod(Estadias::class, 'sedesActivas'))->invoke(Livewire::test(Estadias::class)->instance());

        $this->assertSame([$otra->id], $ofrecidas->keys()->all());
    }

    public function test_doc27_ca01_el_superadministrador_sin_el_modulo_o_sin_componente_no_gestiona_sedes(): void
    {
        $this->basica->forceFill(['modulos' => ['usuarios_hc']])->save();
        $this->como($this->super, $this->basica->fresh());
        Livewire::test(Sedes::class)->assertForbidden();

        app(ContextoDependencia::class)->establecerComponente(null);
        Livewire::test(Sedes::class)->assertForbidden();
        $this->assertSame(1, Sede::withoutGlobalScopes()->count());
    }
}
