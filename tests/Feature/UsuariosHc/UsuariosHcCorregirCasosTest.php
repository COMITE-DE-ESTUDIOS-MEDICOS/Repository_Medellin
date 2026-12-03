<?php

namespace Tests\Feature\UsuariosHc;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Models\Auditoria;
use App\Models\CambioUsuarioHc;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\IdentidadUsuarioHc;
use App\Models\User;
use App\Models\UsuarioHc;
use App\Services\Auditor;
use App\Services\ContextoDependencia;
use App\Services\FichasUsuariosHc;
use Carbon\Carbon;
use Database\Seeders\AccesoPorComponenteSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * QA de UHC-12 (casos de borde). Las pruebas que fallan hoy demuestran un hallazgo de
 * UsuariosHcCorregirCasos; no se corrige código aquí. Nombres test_doc26_uhc12_….
 */
class UsuariosHcCorregirCasosTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    private Componente $basica;

    private Componente $estabilizacion;

    private Componente $calle;

    private User $editor;

    private UsuarioHc $ficha;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dependencia = Dependencia::factory()->create();
        $this->basica = $this->componente('Básica', 'basica', ['usuarios_hc']);
        $this->estabilizacion = $this->componente('Estabilización', 'estabilizacion', ['usuarios_hc']);
        $this->calle = $this->componente('Calle', 'calle', AccesoPorComponenteSeeder::MODULOS_CALLE);
        $this->editor = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->basica);
        $this->ficha = UsuarioHc::factory()->en($this->basica)->create([
            'numero_documento' => '1001', 'numero_ficha' => 'F-120', 'primer_nombre' => 'Ana', 'primer_apellido' => 'Gómez',
        ]);
    }

    private function componente(string $nombre, string $slug, array $modulos): Componente
    {
        return Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => $nombre, 'slug' => $slug, 'modulos' => $modulos]);
    }

    /** Lo que mandaría el formulario abierto con la ficha tal como está, más lo que se cambie. */
    private function datos(UsuarioHc $ficha, array $cambios = []): array
    {
        $ficha = $ficha->fresh();

        return $cambios + [
            'tipo_documento' => $ficha->tipo_documento,
            'numero_documento' => $ficha->numero_documento,
            'numero_ficha' => $ficha->numero_ficha,
            'primer_nombre' => $ficha->primer_nombre,
            'segundo_nombre' => $ficha->segundo_nombre,
            'primer_apellido' => $ficha->primer_apellido,
            'segundo_apellido' => $ficha->segundo_apellido,
            'alias' => $ficha->alias,
            'estado_vital' => $ficha->estado_vital,
            'fecha_fallecimiento' => $ficha->fecha_fallecimiento?->format('Y-m-d'),
            'revision' => $ficha->revision,
            'motivo' => 'Corrección de prueba',
        ];
    }

    /** Lo que hace el middleware en una petición: la dependencia y el componente donde está parado. */
    private function parado(User $usuario, Componente $componente): void
    {
        $contexto = app(ContextoDependencia::class);
        $contexto->establecer($this->dependencia);
        $contexto->establecerComponente($componente);

        $this->actingAs($usuario);
    }

    /** La excepción que lanza la acción, o null si no lanza ninguna. */
    private function fallaCon(callable $accion): ?\Throwable
    {
        try {
            $accion();

            return null;
        } catch (\Throwable $e) {
            return $e;
        }
    }

    // ----------------------------------------------------------------------------------------
    // Concurrencia: el formulario que vuelve con el aviso de revisión.
    // ----------------------------------------------------------------------------------------

    /**
     * HALLAZGO (bloquea): editar.blade.php pone la revisión actual de la ficha y no la que el
     * usuario abrió. Tras el aviso de CA-15, la página que vuelve (old input) trae la revisión
     * nueva y el segundo clic pisa el cambio de la otra persona sin aviso.
     */
    public function test_doc26_uhc12_tras_el_aviso_de_revision_el_formulario_no_trae_la_revision_nueva(): void
    {
        $abierta = $this->datos($this->ficha); // revision 0: lo que abrió el editor

        $otro = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->basica);
        $this->actingAs($otro)->put(route('usuarios-hc.update', $this->ficha), $this->datos($this->ficha, ['primer_nombre' => 'Otra']))
            ->assertSessionHasNoErrors();
        $this->assertSame(1, $this->ficha->fresh()->revision);

        // El editor guarda con la revisión vieja: se rechaza y vuelve al formulario.
        $this->actingAs($this->editor)->from(route('usuarios-hc.edit', $this->ficha))
            ->put(route('usuarios-hc.update', $this->ficha), ['primer_nombre' => 'Mía'] + $abierta)
            ->assertSessionHasErrors('revision');

        // La página que vuelve debe seguir trayendo la revisión que el usuario abrió (0), no la nueva (1).
        $html = $this->actingAs($this->editor)->get(route('usuarios-hc.edit', $this->ficha))->assertOk()->getContent();
        preg_match('/name="revision" value="(\d+)"/', $html, $coincidencia);
        $this->assertSame('0', $coincidencia[1] ?? null, 'El formulario que vuelve tras el aviso trae la revisión nueva.');

        // Y reenviarla no debe pisar a la otra persona.
        $this->actingAs($this->editor)->from(route('usuarios-hc.edit', $this->ficha))
            ->put(route('usuarios-hc.update', $this->ficha), ['primer_nombre' => 'Mía', 'revision' => $coincidencia[1] ?? 0, 'motivo' => 'x'] + $this->datos($this->ficha))
            ->assertSessionHasErrors('revision');
        $this->assertSame('Otra', $this->ficha->fresh()->primer_nombre);
    }

    /** Dos personas a la vez con la misma ficha: solo gana una (revisión atómica, CA-15). Debe pasar. */
    public function test_doc26_uhc12_dos_guardados_con_la_misma_revision_gana_solo_uno(): void
    {
        $this->parado($this->editor, $this->basica);
        $dos = UsuarioHc::findOrFail($this->ficha->id);
        $uno = UsuarioHc::findOrFail($this->ficha->id);
        $servicio = app(FichasUsuariosHc::class);

        $servicio->corregir($uno, ['primer_nombre' => 'Uno'] + $this->datosDeFicha($uno), 0, 'Motivo uno');
        $error = $this->fallaCon(fn () => $servicio->corregir($dos, ['primer_nombre' => 'Dos'] + $this->datosDeFicha($dos), 0, 'Motivo dos'));

        $this->assertInstanceOf(ValidationException::class, $error);
        $this->assertSame('Uno', $this->ficha->fresh()->primer_nombre);
        $this->assertSame(1, $this->ficha->fresh()->revision);
    }

    /** Los datos de identificación de una ficha ya cargada, para llamar al servicio directo. */
    private function datosDeFicha(UsuarioHc $ficha): array
    {
        return [
            'tipo_documento' => $ficha->tipo_documento, 'numero_documento' => $ficha->numero_documento,
            'numero_ficha' => $ficha->numero_ficha, 'primer_nombre' => $ficha->primer_nombre,
            'segundo_nombre' => $ficha->segundo_nombre, 'primer_apellido' => $ficha->primer_apellido,
            'segundo_apellido' => $ficha->segundo_apellido, 'alias' => $ficha->alias,
            'estado_vital' => $ficha->estado_vital, 'fecha_fallecimiento' => $ficha->fecha_fallecimiento?->format('Y-m-d'),
        ];
    }

    // ----------------------------------------------------------------------------------------
    // Motivo.
    // ----------------------------------------------------------------------------------------

    /** El formulario no deja guardar con solo espacios (TrimStrings quita el espacio duro). Debe pasar. */
    public function test_doc26_uhc12_motivo_con_espacio_duro_no_se_guarda_por_la_pantalla(): void
    {
        $this->actingAs($this->editor)->put(route('usuarios-hc.update', $this->ficha), $this->datos($this->ficha, ['primer_nombre' => 'Bea', 'motivo' => "\u{00A0}\u{00A0}"]))
            ->assertSessionHasErrors('motivo');
        $this->assertSame('Ana', $this->ficha->fresh()->primer_nombre);
        $this->assertSame(0, CambioUsuarioHc::count());
    }

    /**
     * HALLAZGO (sugerencia): el servicio usa trim() de PHP, que no quita el espacio duro (U+00A0).
     * Hoy la pantalla lo protege con TrimStrings, pero DOC-27 y cualquier otro llamador pueden
     * pasar un motivo de solo espacio duro y se guarda sin motivo (CA-14).
     */
    public function test_doc26_uhc12_el_servicio_no_acepta_un_motivo_de_solo_espacio_duro(): void
    {
        $this->parado($this->editor, $this->basica);

        $error = $this->fallaCon(fn () => app(FichasUsuariosHc::class)->corregir($this->ficha, ['primer_nombre' => 'Bea'] + $this->datosDeFicha($this->ficha), 0, "\u{00A0}"));

        $this->assertInstanceOf(ValidationException::class, $error, 'El servicio guardó una corrección sin motivo.');
        $this->assertSame('Ana', $this->ficha->fresh()->primer_nombre);
        $this->assertSame(0, CambioUsuarioHc::count());
    }

    // ----------------------------------------------------------------------------------------
    // Estado vital: cambiarEstadoVital (contrato de DOC-27, plan D7).
    // ----------------------------------------------------------------------------------------

    /**
     * HALLAZGO (hay que corregir): cambiarEstadoVital acepta un motivo vacío y escribe el
     * historial y la auditoría sin motivo. CA-19 y CA-14 piden el motivo; DOC-27 lo pasa siempre,
     * pero el servicio no lo exige.
     */
    public function test_doc26_uhc12_cambiar_estado_vital_sin_motivo_no_escribe_nada(): void
    {
        $this->parado($this->editor, $this->basica);
        $ficha = UsuarioHc::findOrFail($this->ficha->id);

        $error = $this->fallaCon(fn () => app(FichasUsuariosHc::class)->cambiarEstadoVital($ficha, UsuarioHc::FALLECIDA, Carbon::parse('2026-11-20'), ''));

        $this->assertInstanceOf(ValidationException::class, $error, 'cambiarEstadoVital guardó sin motivo.');
        $this->assertSame('viva', $this->ficha->fresh()->estado_vital);
        $this->assertSame(0, CambioUsuarioHc::count());
        $this->assertSame(0, Auditoria::where('accion', AccionAuditoria::UsuarioHcActualizado->value)->count());
    }

    /**
     * HALLAZGO (hay que corregir): cambiarEstadoVital no valida el estado. Un valor fuera de
     * «viva»/«fallecida» se guarda en la columna y el resto de la app lo lee como no fallecida.
     */
    public function test_doc26_uhc12_cambiar_estado_vital_rechaza_un_estado_fuera_de_la_lista(): void
    {
        $this->parado($this->editor, $this->basica);
        $ficha = UsuarioHc::findOrFail($this->ficha->id);

        $error = $this->fallaCon(fn () => app(FichasUsuariosHc::class)->cambiarEstadoVital($ficha, 'muerta', null, 'Motivo'));

        $this->assertInstanceOf(ValidationException::class, $error, 'cambiarEstadoVital guardó un estado fuera de la lista.');
        $this->assertSame('viva', $this->ficha->fresh()->estado_vital);
    }

    /** Mismo hallazgo por el servicio de corrección: si lo llama otro código, no valida el estado. */
    public function test_doc26_uhc12_corregir_rechaza_un_estado_fuera_de_la_lista_en_el_servicio(): void
    {
        $this->parado($this->editor, $this->basica);

        $error = $this->fallaCon(fn () => app(FichasUsuariosHc::class)->corregir($this->ficha, ['estado_vital' => 'muerta'] + $this->datosDeFicha($this->ficha), 0, 'Motivo'));

        $this->assertInstanceOf(ValidationException::class, $error, 'corregir guardó un estado fuera de la lista.');
        $this->assertSame('viva', $this->ficha->fresh()->estado_vital);
    }

    /**
     * HALLAZGO (hay que corregir): cambiarEstadoVital calcula revision = revision en memoria + 1 sin
     * UPDATE condicionado. Con una instancia vieja, la revisión retrocede y se pierde el aviso de
     * CA-15. El plan dice que quien llama bloquea la ficha; la defensa es que el servicio también
     * suba la revisión con un UPDATE atómico.
     */
    public function test_doc26_uhc12_cambiar_estado_vital_con_ficha_vieja_no_baja_la_revision(): void
    {
        $this->parado($this->editor, $this->basica);
        $vieja = UsuarioHc::findOrFail($this->ficha->id); // revision 0 en memoria
        UsuarioHc::whereKey($vieja->id)->update(['primer_nombre' => 'Otra', 'revision' => 1]); // otra persona guardó

        app(FichasUsuariosHc::class)->cambiarEstadoVital($vieja, UsuarioHc::FALLECIDA, Carbon::parse('2026-11-20'), 'Certificado');

        $this->assertSame(2, $this->ficha->fresh()->revision, 'La revisión retrocedió: se perdió un cambio.');
    }

    /** La atomicidad del servicio de corrección: si falla la auditoría, nada queda a medias. Debe pasar. */
    public function test_doc26_uhc12_si_falla_la_auditoria_no_queda_nada_a_medias(): void
    {
        $this->app->instance(Auditor::class, new class(app(ContextoDependencia::class)) extends Auditor {
            public function registrar(AccionAuditoria $accion, ?Model $auditable = null, ?string $descripcion = null, array $datos = []): Auditoria
            {
                throw new \RuntimeException('falla simulada');
            }
        });
        $this->parado($this->editor, $this->basica);

        $error = $this->fallaCon(fn () => app(FichasUsuariosHc::class)->corregir($this->ficha,
            ['primer_nombre' => 'Bea', 'numero_ficha' => 'G-7'] + $this->datosDeFicha($this->ficha), 0, 'Motivo'));

        $this->assertInstanceOf(\RuntimeException::class, $error);
        $ficha = $this->ficha->fresh();
        $this->assertSame(['Ana', 'F-120', 0], [$ficha->primer_nombre, $ficha->numero_ficha, $ficha->revision]);
        $this->assertSame(0, CambioUsuarioHc::count());
        $this->assertSame(0, IdentidadUsuarioHc::count());
    }

    // ----------------------------------------------------------------------------------------
    // Permisos: otros roles, otros componentes, superadministrador, sin dependencia.
    // ----------------------------------------------------------------------------------------

    /** El líder parado en Calle no corrige (CA-01: Calle no tiene el módulo). Debe pasar. */
    public function test_doc26_uhc12_lider_parado_en_calle_no_corrige(): void
    {
        $lider = $this->usuarioCon(RolDependencia::Administracion, $this->dependencia);

        $this->actingAs($lider)->withSession(['componente_id' => $this->calle->id])
            ->put(route('usuarios-hc.update', $this->ficha), $this->datos($this->ficha, ['primer_nombre' => 'Calle']))
            ->assertForbidden();
        $this->actingAs($lider)->withSession(['componente_id' => $this->calle->id])
            ->get(route('usuarios-hc.edit', $this->ficha))->assertForbidden();
        $this->assertSame('Ana', $this->ficha->fresh()->primer_nombre);
    }

    /** Coordinación del componente de registro también corrige (CA-13). Debe pasar. */
    public function test_doc26_uhc12_coordinacion_del_componente_de_registro_corrige(): void
    {
        $coordinacion = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->basica);

        $this->actingAs($coordinacion)->put(route('usuarios-hc.update', $this->ficha), $this->datos($this->ficha, ['primer_nombre' => 'Coord']))
            ->assertSessionHasNoErrors()->assertRedirect(route('usuarios-hc.show', $this->ficha));
        $this->assertSame('Coord', $this->ficha->fresh()->primer_nombre);
    }

    /** El superadministrador corrige parado en el componente de registro (CA-13). Debe pasar. */
    public function test_doc26_uhc12_superadministrador_corrige_parado_en_basica(): void
    {
        $super = User::factory()->create(['es_superadmin' => true]);

        $this->actingAs($super)->withSession(['dependencia_id' => $this->dependencia->id, 'componente_id' => $this->basica->id])
            ->put(route('usuarios-hc.update', $this->ficha), $this->datos($this->ficha, ['primer_nombre' => 'Super']))
            ->assertSessionHasNoErrors()->assertRedirect(route('usuarios-hc.show', $this->ficha));

        $this->assertSame('Super', $this->ficha->fresh()->primer_nombre);
        $this->assertSame($super->id, $this->ficha->fresh()->actualizado_por);
    }

    /** Quien no pertenece a ninguna dependencia no abre ni corrige (la ficha no se ve). Debe pasar. */
    public function test_doc26_uhc12_usuario_sin_dependencia_no_abre_ni_corrige(): void
    {
        $suelto = User::factory()->create();

        $this->actingAs($suelto)->get(route('usuarios-hc.edit', $this->ficha))->assertForbidden();
        $this->actingAs($suelto)->put(route('usuarios-hc.update', $this->ficha), $this->datos($this->ficha, ['primer_nombre' => 'Suelto']))
            ->assertForbidden();
        $this->assertSame('Ana', $this->ficha->fresh()->primer_nombre);
        $this->assertSame(0, CambioUsuarioHc::count());
    }

    // ----------------------------------------------------------------------------------------
    // Identidades anteriores y búsqueda tras varias correcciones (CA-04).
    // ----------------------------------------------------------------------------------------

    /** Varias correcciones y vuelta atrás: cada dato viejo lleva a la ficha una sola vez. Debe pasar. */
    public function test_doc26_uhc12_varias_correcciones_y_vuelta_atras_no_duplican_resultados_ni_marcas(): void
    {
        $this->actingAs($this->editor)->put(route('usuarios-hc.update', $this->ficha), $this->datos($this->ficha, ['primer_nombre' => 'Bea', 'numero_ficha' => 'G-7']))
            ->assertSessionHasNoErrors();
        $this->actingAs($this->editor)->put(route('usuarios-hc.update', $this->ficha), $this->datos($this->ficha->fresh(), ['primer_nombre' => 'Ana', 'numero_ficha' => 'F-120']))
            ->assertSessionHasNoErrors();

        $this->actingAs($this->editor);
        $this->assertSame([$this->ficha->id], UsuarioHc::buscar('ana gomez')->pluck('id')->all());
        $this->assertSame(1, UsuarioHc::buscar('bea')->count());
        $this->assertSame('nombre', UsuarioHc::buscar('bea')->with('identidades')->first()->coincidenciaAnterior('bea'));
        $this->assertSame([$this->ficha->id], UsuarioHc::buscar('G7')->pluck('id')->all());
        $this->assertSame('ficha', UsuarioHc::buscar('G7')->with('identidades')->first()->coincidenciaAnterior('G7'));
        $this->assertNull(UsuarioHc::buscar('F120')->with('identidades')->first()->coincidenciaAnterior('F120'));
    }

    /**
     * Pasar a «Sin documento» borra el número y lo deja buscable como dato anterior. Debe pasar.
     * (Si el número anterior le sirve a otra persona después, es decisión de negocio: ver el informe.)
     */
    public function test_doc26_uhc12_sin_documento_borra_el_numero_y_lo_deja_buscable_como_anterior(): void
    {
        $this->actingAs($this->editor)->put(route('usuarios-hc.update', $this->ficha),
            $this->datos($this->ficha, ['tipo_documento' => 'SD', 'numero_documento' => '']))->assertSessionHasNoErrors();

        $ficha = $this->ficha->fresh();
        $this->assertNull($ficha->numero_documento);
        $this->assertNull($ficha->documento_normalizado);
        $this->assertSame(['documento' => '1001'], IdentidadUsuarioHc::where('usuario_hc_id', $ficha->id)->where('campo', IdentidadUsuarioHc::DOCUMENTO)->pluck('valor', 'campo')->all());

        // Con «Sin documento» no se acepta un número.
        $this->actingAs($this->editor)->put(route('usuarios-hc.update', $this->ficha),
            $this->datos($this->ficha->fresh(), ['numero_documento' => '555']))->assertSessionHasErrors('numero_documento');
    }

    // ----------------------------------------------------------------------------------------
    // Entradas raras por el formulario.
    // ----------------------------------------------------------------------------------------

    /** Fechas de fallecimiento que no existen o están en otro formato se rechazan. Debe pasar. */
    public function test_doc26_uhc12_fecha_de_fallecimiento_invalida_se_rechaza(): void
    {
        foreach (['2026-02-30', '20/11/2026', '2026-11-20 10:00', 'ayer'] as $fecha) {
            $this->actingAs($this->editor)->put(route('usuarios-hc.update', $this->ficha),
                $this->datos($this->ficha, ['estado_vital' => 'fallecida', 'fecha_fallecimiento' => $fecha]))
                ->assertSessionHasErrors('fecha_fallecimiento');
        }
        $this->assertSame('viva', $this->ficha->fresh()->estado_vital);
        $this->assertSame(0, CambioUsuarioHc::count());
    }

    /** Número de ficha con solo guion, con punto o con espacio interno: se rechaza. Debe pasar. */
    public function test_doc26_uhc12_numero_de_ficha_con_signos_no_validos_se_rechaza(): void
    {
        foreach (['---', 'F.120', 'F 120', 'Ñ-7'] as $ficha) {
            $this->actingAs($this->editor)->put(route('usuarios-hc.update', $this->ficha),
                $this->datos($this->ficha, ['numero_ficha' => $ficha]))->assertSessionHasErrors('numero_ficha');
        }
        $this->assertSame('F-120', $this->ficha->fresh()->numero_ficha);
    }

    /** La revisión tiene que ser un entero positivo; cualquier otra cosa se rechaza. Debe pasar. */
    public function test_doc26_uhc12_revision_que_no_es_entero_no_pasa(): void
    {
        foreach (['abc', '1e2', '-1', '1.5', ['1']] as $revision) {
            $this->actingAs($this->editor)->put(route('usuarios-hc.update', $this->ficha),
                $this->datos($this->ficha, ['revision' => $revision, 'primer_nombre' => 'X']))->assertSessionHasErrors('revision');
        }
        $this->assertSame('Ana', $this->ficha->fresh()->primer_nombre);
    }

    /**
     * Consecuencia del hallazgo de revisión, como lo haría el navegador: tras el aviso, el usuario
     * vuelve al formulario y lo reenvía tal como aparece. Debe rechazarse; hoy se guarda encima.
     */
    public function test_doc26_uhc12_reenviar_tras_el_aviso_no_pisa_el_cambio_ajeno(): void
    {
        $abierta = $this->datos($this->ficha);
        $otro = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->basica);
        $this->actingAs($otro)->put(route('usuarios-hc.update', $this->ficha), $this->datos($this->ficha, ['primer_nombre' => 'Otra']))
            ->assertSessionHasNoErrors();
        $this->actingAs($this->editor)->from(route('usuarios-hc.edit', $this->ficha))
            ->put(route('usuarios-hc.update', $this->ficha), ['primer_nombre' => 'Mía'] + $abierta)
            ->assertSessionHasErrors('revision');

        $html = $this->actingAs($this->editor)->get(route('usuarios-hc.edit', $this->ficha))->getContent();
        preg_match('/name="revision" value="(\d+)"/', $html, $coincidencia);

        $this->actingAs($this->editor)->from(route('usuarios-hc.edit', $this->ficha))
            ->put(route('usuarios-hc.update', $this->ficha), ['primer_nombre' => 'Mía', 'motivo' => 'Reenvío', 'revision' => $coincidencia[1] ?? null] + $abierta)
            ->assertSessionHasErrors('revision');
        $this->assertSame('Otra', $this->ficha->fresh()->primer_nombre, 'Reenviar el formulario pisó el cambio de otra persona.');
    }

    /** La pantalla de crear sigue abriendo con el parcial común (UHC-07 y UHC-12). Debe pasar. */
    public function test_doc26_uhc12_la_pantalla_de_crear_sigue_abriendo_con_el_parcial_comun(): void
    {
        $this->actingAs($this->editor)->get(route('usuarios-hc.create'))->assertOk()
            ->assertSee('name="tipo_documento"', false)->assertSee('name="primer_nombre"', false)
            ->assertDontSee('name="revision"', false)->assertDontSee('name="motivo"', false);
    }

    // ----------------------------------------------------------------------------------------
    // Auditoría y su pantalla.
    // ----------------------------------------------------------------------------------------

    /** La pantalla de Auditoría abre con un cambio de estado y no muestra la fecha ni el valor. Debe pasar. */
    public function test_doc26_uhc12_la_pantalla_de_auditoria_abre_tras_un_cambio_de_estado(): void
    {
        $this->parado($this->editor, $this->basica);
        app(FichasUsuariosHc::class)->cambiarEstadoVital(UsuarioHc::findOrFail($this->ficha->id), UsuarioHc::FALLECIDA, Carbon::parse('2026-11-20'), 'Certificado');

        $lider = $this->usuarioCon(RolDependencia::Administracion, $this->dependencia);
        $this->flushSession();
        $this->actingAs($lider)->withSession(['componente_id' => $this->basica->id])
            ->get(route('auditoria.index'))->assertOk()
            ->assertSee('Corrigió un Usuario HC')->assertSee('Estado vital, Fecha de fallecimiento')->assertSee('Certificado')
            ->assertDontSee('2026-11-20')->assertDontSee('Fallecida');
    }
}
