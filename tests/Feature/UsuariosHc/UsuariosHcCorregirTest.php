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
use App\Services\ContextoDependencia;
use App\Services\FichasUsuariosHc;
use Carbon\Carbon;
use Database\Seeders\AccesoPorComponenteSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** DOC-26 (UHC-12, plan D7): corregir la identificación y el estado vital, con historial y auditoría. */
class UsuariosHcCorregirTest extends TestCase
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

    private function corregir(array $cambios = [], ?User $usuario = null, ?UsuarioHc $ficha = null)
    {
        $ficha ??= $this->ficha;

        return $this->actingAs($usuario ?? $this->editor)->put(route('usuarios-hc.update', $ficha), $this->datos($ficha, $cambios));
    }

    /** Lo que hace el middleware en una petición: la dependencia y el componente donde está parado. */
    private function parado(User $usuario, Componente $componente): void
    {
        $contexto = app(ContextoDependencia::class);
        $contexto->establecer($this->dependencia);
        $contexto->establecerComponente($componente);

        $this->actingAs($usuario);
    }

    private function conAuditoria(): Auditoria
    {
        return Auditoria::where('accion', AccionAuditoria::UsuarioHcActualizado->value)->latest('id')->firstOrFail();
    }

    public function test_doc26_ca04_corregir_el_nombre_deja_buscable_el_anterior(): void
    {
        $this->corregir(['primer_nombre' => 'Beatriz', 'numero_documento' => '2002', 'numero_ficha' => 'G-7'])
            ->assertSessionHasNoErrors()->assertRedirect(route('usuarios-hc.show', $this->ficha));

        $viejos = IdentidadUsuarioHc::where('usuario_hc_id', $this->ficha->id)->pluck('valor', 'campo')->all();
        $this->assertSame(['nombre' => 'Ana Gómez', 'documento' => '1001', 'ficha' => 'F-120'], $viejos);

        $this->actingAs($this->editor);
        foreach (['ana gomez' => 'nombre', '1001' => 'documento', 'f120' => 'ficha'] as $texto => $campo) {
            $encontrada = UsuarioHc::buscar($texto)->with('identidades')->get();
            $this->assertSame([$this->ficha->id], $encontrada->modelKeys(), $texto);
            $this->assertSame($campo, $encontrada->first()->coincidenciaAnterior($texto), $texto);
        }
        // Lo vigente no lleva la marca.
        $vigente = UsuarioHc::buscar('beatriz')->with('identidades')->firstOrFail();
        $this->assertNull($vigente->coincidenciaAnterior('beatriz'));
    }

    public function test_doc26_ca04_el_numero_de_ficha_viejo_queda_libre_para_otra_persona(): void
    {
        $this->corregir(['numero_ficha' => 'G-7'])->assertSessionHasNoErrors();

        $otra = UsuarioHc::factory()->en($this->basica)->create(['numero_ficha' => 'F120', 'primer_nombre' => 'Rosa']);

        // Buscarlo da solo a quien lo tiene vigente.
        $this->actingAs($this->editor);
        $this->assertSame([$otra->id], UsuarioHc::buscar('F-120')->pluck('id')->all());
    }

    public function test_doc26_ca13_otro_componente_y_lectura_rechazados_al_abrir_y_al_guardar(): void
    {
        $otroComponente = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->estabilizacion);
        $lectura = $this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica);
        $deCalle = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->calle);

        foreach ([$otroComponente, $lectura, $deCalle] as $usuario) {
            $this->actingAs($usuario)->get(route('usuarios-hc.edit', $this->ficha))->assertForbidden();
            $this->corregir(['primer_nombre' => 'Intruso'], $usuario)->assertForbidden();
        }
        $this->assertSame('Ana', $this->ficha->fresh()->primer_nombre);
        $this->assertSame(0, CambioUsuarioHc::count());

        // Quien sí puede: abre y guarda.
        $this->actingAs($this->editor)->get(route('usuarios-hc.edit', $this->ficha))->assertOk()->assertSee('Ana');
        $this->corregir(['primer_nombre' => 'Bea'])->assertSessionHasNoErrors();
        $this->assertSame('Bea', $this->ficha->fresh()->primer_nombre);
    }

    public function test_doc26_ca13_el_servicio_vuelve_a_autorizar_al_guardar(): void
    {
        $lectura = $this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica);
        $this->actingAs($lectura);

        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        app(FichasUsuariosHc::class)->corregir($this->ficha, ['primer_nombre' => 'X'], 0, 'motivo');
    }

    public function test_doc26_ca14_cada_correccion_deja_historial_y_sin_motivo_no_se_guarda(): void
    {
        // Sin motivo: no se guarda nada.
        $this->corregir(['primer_nombre' => 'Bea', 'motivo' => ' '])->assertSessionHasErrors('motivo');
        $this->assertSame('Ana', $this->ficha->fresh()->primer_nombre);
        $this->assertSame(0, CambioUsuarioHc::count());
        $this->assertSame(0, $this->ficha->fresh()->revision);
        $this->assertSame(0, Auditoria::where('accion', AccionAuditoria::UsuarioHcActualizado->value)->count());

        $this->corregir(['primer_nombre' => 'Bea', 'tipo_documento' => 'TI', 'motivo' => 'Error de digitación'])->assertSessionHasNoErrors();

        $filas = CambioUsuarioHc::orderBy('id')->get()->keyBy('campo');
        $this->assertEqualsCanonicalizing(['tipo_documento', 'primer_nombre'], $filas->keys()->all());
        $this->assertCount(2, $filas);

        $nombre = $filas['primer_nombre'];
        $this->assertSame([$this->ficha->id, $this->editor->id, $this->basica->id, 'identificacion', 'Ana', 'Bea', 'Error de digitación'],
            [$nombre->usuario_hc_id, $nombre->user_id, $nombre->componente_id, $nombre->seccion, $nombre->antes, $nombre->despues, $nombre->motivo]);
        $this->assertNotNull($nombre->created_at);

        $tipo = $filas['tipo_documento'];
        $this->assertSame(['CC', 'TI', 'Cédula de ciudadanía', 'Tarjeta de identidad'], [$tipo->codigo_antes, $tipo->codigo_despues, $tipo->antes, $tipo->despues]);

        $ficha = $this->ficha->fresh();
        $this->assertSame('Tarjeta de identidad', $ficha->tipo_documento_texto);
        $this->assertSame(1, $ficha->revision);
        $this->assertSame($this->editor->id, $ficha->actualizado_por);
        $this->assertSame('Bea Gómez', $ficha->nombre_completo);
    }

    /**
     * CA-37, parte de la identificación: aquí el motivo se pide siempre, también al llenar un dato
     * que estaba vacío (en la caracterización, llenar uno vacío no lo pide; eso es UHC-14).
     */
    public function test_doc26_ca37_corregir_la_identificacion_siempre_pide_motivo(): void
    {
        $this->assertNull($this->ficha->segundo_nombre);

        $this->corregir(['segundo_nombre' => 'Luisa', 'motivo' => ''])->assertSessionHasErrors('motivo');
        $this->corregir(['alias' => 'La Flaca', 'motivo' => ''])->assertSessionHasErrors('motivo');
        $this->assertNull($this->ficha->fresh()->segundo_nombre);
        $this->assertSame(0, CambioUsuarioHc::count());

        $this->corregir(['segundo_nombre' => 'Luisa', 'motivo' => 'Dato que faltaba'])->assertSessionHasNoErrors();
        $this->assertSame('Luisa', $this->ficha->fresh()->segundo_nombre);
        $this->assertSame('Dato que faltaba', CambioUsuarioHc::where('campo', 'segundo_nombre')->value('motivo'));
    }

    public function test_doc26_ca14_sin_cambios_no_escribe_nada_y_lo_dice(): void
    {
        $this->corregir(['motivo' => ''])->assertSessionHasNoErrors()
            ->assertRedirect(route('usuarios-hc.edit', $this->ficha))->assertSessionHas('error');

        $this->assertSame(0, CambioUsuarioHc::count());
        $this->assertSame(0, $this->ficha->fresh()->revision);
        $this->assertSame(0, Auditoria::where('accion', AccionAuditoria::UsuarioHcActualizado->value)->count());
    }

    public function test_doc26_ca15_el_segundo_guardado_se_rechaza_con_aviso(): void
    {
        // Dos personas abren con la misma revisión.
        $abierta = $this->datos($this->ficha);

        $this->actingAs($this->editor)->put(route('usuarios-hc.update', $this->ficha), ['primer_nombre' => 'Primera', 'motivo' => 'a'] + $abierta)
            ->assertSessionHasNoErrors();

        $this->actingAs($this->editor)->put(route('usuarios-hc.update', $this->ficha), ['primer_nombre' => 'Segunda', 'motivo' => 'b'] + $abierta)
            ->assertSessionHasErrors(['revision' => 'Otra persona cambió esta ficha mientras la editabas. Recarga la página para ver sus cambios.']);

        $this->assertSame('Primera', $this->ficha->fresh()->primer_nombre);
        $this->assertSame(1, $this->ficha->fresh()->revision);
        $this->assertSame(1, CambioUsuarioHc::count());
        $this->assertSame(1, Auditoria::where('accion', AccionAuditoria::UsuarioHcActualizado->value)->count());
    }

    public function test_doc26_ca15_la_revision_se_comprueba_de_forma_atomica(): void
    {
        // La ficha en memoria quedó vieja (otra persona la guardó): el servicio, con la revisión
        // que ya estaba en la base, no puede ganar.
        $this->parado($this->editor, $this->basica);
        $vieja = UsuarioHc::find($this->ficha->id);
        UsuarioHc::whereKey($vieja->id)->increment('revision');
        // El objeto sigue con la revisión 0 y la base ya va por la 1: el formulario traía la 0.

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(FichasUsuariosHc::class)->corregir($vieja, ['primer_nombre' => 'X'], 0, 'motivo');
    }

    public function test_doc26_ca18_tipo_de_documento_retirado_se_conserva_al_corregir(): void
    {
        config(['repositorio.usuarios_hc.tipos_documento.retiradas' => ['PEP', 'PAS']]);
        $this->ficha->update(['tipo_documento' => 'PEP', 'tipo_documento_texto' => 'Permiso Especial de Permanencia (como se vio)']);

        // Se ofrece en la pantalla, con su texto guardado, y se conserva al corregir otro dato.
        $this->actingAs($this->editor)->get(route('usuarios-hc.edit', $this->ficha))->assertOk()->assertSee('PEP', false);
        $this->corregir(['primer_nombre' => 'Bea'])->assertSessionHasNoErrors();
        $ficha = $this->ficha->fresh();
        $this->assertSame('PEP', $ficha->tipo_documento);
        $this->assertSame('Permiso Especial de Permanencia (como se vio)', $ficha->tipo_documento_texto);

        // Otro retirado que la ficha no tenía no se acepta.
        $this->corregir(['tipo_documento' => 'PAS'])->assertSessionHasErrors('tipo_documento');
        $this->assertSame('PEP', $this->ficha->fresh()->tipo_documento);

        // Uno vigente sí.
        $this->corregir(['tipo_documento' => 'CC'])->assertSessionHasNoErrors();
        $this->assertSame('Cédula de ciudadanía', $this->ficha->fresh()->tipo_documento_texto);
    }

    public function test_doc26_ca19_fallecida_sin_estadias_pide_motivo_y_no_avisa(): void
    {
        Notification::fake();

        $this->corregir(['estado_vital' => 'fallecida', 'fecha_fallecimiento' => '2026-11-20', 'causa_fallecimiento' => 'No se conoce', 'motivo' => ''])->assertSessionHasErrors('motivo');
        $this->assertSame('viva', $this->ficha->fresh()->estado_vital);

        $this->corregir(['estado_vital' => 'fallecida', 'fecha_fallecimiento' => '2026-11-20', 'causa_fallecimiento' => 'No se conoce', 'motivo' => 'Certificado de defunción'])
            ->assertSessionHasNoErrors();

        $ficha = $this->ficha->fresh();
        $this->assertSame('fallecida', $ficha->estado_vital);
        $this->assertSame('2026-11-20', $ficha->fecha_fallecimiento->format('Y-m-d'));
        $filas = CambioUsuarioHc::pluck('despues', 'campo')->all();
        $this->assertSame(['estado_vital' => 'Fallecida', 'fecha_fallecimiento' => '2026-11-20', 'causa_fallecimiento' => 'No se conoce'], $filas);
        Notification::assertNothingSent();
        $this->assertSame(0, \DB::table('notifications')->count());

        // Fecha desconocida: se puede dejar vacía. Volver a «Viva» deja la fecha en nulo.
        $this->corregir(['estado_vital' => 'viva', 'fecha_fallecimiento' => '2026-11-21', 'motivo' => 'Fue un error'])->assertSessionHasNoErrors();
        $this->assertNull($this->ficha->fresh()->fecha_fallecimiento);
        $this->corregir(['estado_vital' => 'fallecida', 'fecha_fallecimiento' => null, 'causa_fallecimiento' => 'No se conoce'])->assertSessionHasNoErrors();
        $this->assertNull($this->ficha->fresh()->fecha_fallecimiento);
        $this->assertSame('fallecida', $this->ficha->fresh()->estado_vital);
    }

    public function test_doc26_ca19_cambiar_estado_vital_escribe_historial_revision_y_auditoria_sin_autorizar_adentro(): void
    {
        // Quien llama ya autorizó: aquí ni siquiera tiene permiso de edición, y el servicio no lo pregunta.
        $lectura = $this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica);
        $this->parado($lectura, $this->basica);
        $servicio = app(FichasUsuariosHc::class);
        $ficha = UsuarioHc::findOrFail($this->ficha->id);

        $servicio->cambiarEstadoVital($ficha, UsuarioHc::FALLECIDA, Carbon::parse('2026-11-20'), 'Falleció en el hospital');

        $ficha = $this->ficha->fresh();
        $this->assertSame(['fallecida', '2026-11-20', 1, $lectura->id], [$ficha->estado_vital, $ficha->fecha_fallecimiento->format('Y-m-d'), $ficha->revision, $ficha->actualizado_por]);

        $filas = CambioUsuarioHc::orderBy('id')->get()->keyBy('campo');
        $this->assertSame(['estado_vital', 'fecha_fallecimiento'], $filas->keys()->all());
        $this->assertSame(['Viva', 'Fallecida', 'identificacion', 'Falleció en el hospital', $this->basica->id, $lectura->id],
            [$filas['estado_vital']->antes, $filas['estado_vital']->despues, $filas['estado_vital']->seccion, $filas['estado_vital']->motivo,
                $filas['estado_vital']->componente_id, $filas['estado_vital']->user_id]);
        $this->assertSame([null, '2026-11-20'], [$filas['fecha_fallecimiento']->antes, $filas['fecha_fallecimiento']->despues]);

        $auditoria = $this->conAuditoria();
        $this->assertMismosDatos(['cambios' => ['Estado vital', 'Fecha de fallecimiento'], 'motivo' => 'Falleció en el hospital'], $auditoria->datos);
        $this->assertSame($ficha->id, (int) $auditoria->auditable_id);

        // Lo mismo otra vez: no escribe nada.
        $servicio->cambiarEstadoVital($ficha, UsuarioHc::FALLECIDA, Carbon::parse('2026-11-20'), 'Otra vez');
        $this->assertSame(2, CambioUsuarioHc::count());
        $this->assertSame(1, $this->ficha->fresh()->revision);
        $this->assertSame(1, Auditoria::where('accion', AccionAuditoria::UsuarioHcActualizado->value)->count());

        // «Viva» deja la fecha en nulo aunque se pase una.
        $servicio->cambiarEstadoVital($ficha, UsuarioHc::VIVA, Carbon::parse('2026-11-22'), 'Era otra persona');
        $ficha = $this->ficha->fresh();
        $this->assertSame(['viva', null, 2], [$ficha->estado_vital, $ficha->fecha_fallecimiento, $ficha->revision]);
        $this->assertSame(4, CambioUsuarioHc::count());

        // Los formularios abiertos antes quedan viejos (CA-15).
        $this->actingAs($this->editor)->put(route('usuarios-hc.update', $ficha), ['primer_nombre' => 'Tarde', 'revision' => 0] + $this->datos($ficha))
            ->assertSessionHasErrors('revision');
    }

    public function test_doc26_ca20_la_ficha_guarda_el_componente_de_registro_y_editar_no_lo_cambia(): void
    {
        $this->corregir(['primer_nombre' => 'Bea', 'componente_registro_id' => $this->estabilizacion->id, 'dependencia_id' => 999])
            ->assertSessionHasNoErrors();
        $this->assertSame($this->basica->id, $this->ficha->fresh()->componente_registro_id);
        $this->assertSame($this->dependencia->id, $this->ficha->fresh()->dependencia_id);

        // El coordinador líder, parado en otro componente: el historial dice dónde estaba, la ficha no se mueve.
        $lider = $this->usuarioCon(RolDependencia::Administracion, $this->dependencia);
        $this->actingAs($lider)->withSession(['componente_id' => $this->estabilizacion->id])
            ->put(route('usuarios-hc.update', $this->ficha), $this->datos($this->ficha, ['primer_nombre' => 'Cleo']))
            ->assertSessionHasNoErrors();
        $this->assertSame('Cleo', $this->ficha->fresh()->primer_nombre);
        $this->assertSame($this->basica->id, $this->ficha->fresh()->componente_registro_id);
        $this->assertSame($this->estabilizacion->id, CambioUsuarioHc::latest('id')->firstOrFail()->componente_id);
    }

    public function test_doc26_ca30_la_auditoria_lleva_campos_y_motivo_sin_valores(): void
    {
        $this->corregir(['primer_nombre' => 'Zulema', 'numero_documento' => '7788', 'motivo' => 'Documento mal escrito'])->assertSessionHasNoErrors();

        $registro = $this->conAuditoria();
        $this->assertMismosDatos(['cambios' => ['Número de documento', 'Primer nombre'], 'motivo' => 'Documento mal escrito'], $registro->datos);
        $this->assertSame($this->basica->id, $registro->componente_id);
        $this->assertStringNotContainsString('Zulema', json_encode($registro->datos).$registro->descripcion);
        $this->assertStringNotContainsString('7788', json_encode($registro->datos).$registro->descripcion);
        $this->assertStringNotContainsString('1001', json_encode($registro->datos).$registro->descripcion);

        // La pantalla de Auditoría la abre sin error y no muestra valores (el formato anidado daba 500).
        $lider = $this->usuarioCon(RolDependencia::Administracion, $this->dependencia);
        $this->flushSession();
        $this->actingAs($lider)->withSession(['componente_id' => $this->basica->id])
            ->get(route('auditoria.index'))->assertOk()
            ->assertSee('Corrigió un Usuario HC')->assertSee('Número de documento, Primer nombre')->assertSee('Documento mal escrito')
            ->assertDontSee('Zulema')->assertDontSee('7788')->assertDontSee('1001');
    }

    public function test_doc26_ca31_ficha_de_otra_dependencia_da_no_encontrado(): void
    {
        $otra = Dependencia::factory()->create();
        $componenteAjeno = Componente::factory()->create(['dependencia_id' => $otra->id, 'modulos' => ['usuarios_hc']]);
        $ajena = UsuarioHc::factory()->en($componenteAjeno)->create(['primer_nombre' => 'Eva']);

        // Líder en las dos dependencias, parado en la primera: tampoco la alcanza.
        $lider = $this->usuarioCon(RolDependencia::Administracion, $this->dependencia);
        $this->darRol($lider, RolDependencia::Administracion, $otra);
        $sesion = ['dependencia_id' => $this->dependencia->id, 'componente_id' => $this->basica->id];

        foreach ([$this->editor, $lider] as $usuario) {
            $sesionDe = $usuario->is($lider) ? $sesion : [];
            $this->actingAs($usuario)->withSession($sesionDe)->get(route('usuarios-hc.edit', $ajena))->assertNotFound();
            $this->actingAs($usuario)->withSession($sesionDe)->put(route('usuarios-hc.update', $ajena), $this->datos($ajena, ['primer_nombre' => 'Intruso']))->assertNotFound();
        }
        $this->assertSame('Eva', $ajena->fresh()->primer_nombre);
        $this->assertSame(0, CambioUsuarioHc::count());
    }

    public function test_doc26_ca06_corregir_a_un_documento_o_ficha_de_otra_ficha_se_rechaza(): void
    {
        UsuarioHc::factory()->en($this->estabilizacion)->create(['numero_documento' => '2002', 'numero_ficha' => 'H-9', 'primer_nombre' => 'Luz']);

        // Otro componente de la misma dependencia: choca igual.
        $this->corregir(['numero_documento' => '2002'])->assertSessionHasErrors('numero_documento');
        $this->corregir(['numero_ficha' => 'h9'])->assertSessionHasErrors('numero_ficha');
        $this->assertSame(0, CambioUsuarioHc::count());
        $this->assertSame(0, $this->ficha->fresh()->revision);

        // Quedarse con el propio no choca consigo misma, y una ficha igual sin guion es la misma.
        $this->corregir(['numero_ficha' => 'F120', 'primer_nombre' => 'Bea'])->assertSessionHasNoErrors();
        $this->assertSame('F120', $this->ficha->fresh()->numero_ficha);
    }

    public function test_doc26_la_vista_de_la_lista_pinta_editar_al_existir_la_ruta(): void
    {
        $this->assertTrue(\Illuminate\Support\Facades\Route::has('usuarios-hc.edit'));
        $this->assertStringEndsWith("/usuarios-hc/{$this->ficha->id}/editar", route('usuarios-hc.edit', $this->ficha));
    }
}
