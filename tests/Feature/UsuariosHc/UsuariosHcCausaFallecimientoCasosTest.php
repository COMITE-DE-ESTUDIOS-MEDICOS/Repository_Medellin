<?php

namespace Tests\Feature\UsuariosHc;

use App\Enums\RolDependencia;
use App\Models\Auditoria;
use App\Models\CambioUsuarioHc;
use App\Models\CaracterizacionUsuarioHc;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Estadia;
use App\Models\Sede;
use App\Models\UsuarioHc;
use App\Services\ContextoDependencia;
use App\Services\FichasUsuariosHc;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\IngresosEgresos\PreparaEstadias;
use Tests\TestCase;

/**
 * DOC-26 v1.3 (UHC-23 y UHC-24): casos de borde de la causa de fallecimiento que salieron en la
 * revisión de QA (saltos de línea, permisos por estadía, otra dependencia, concurrencia, HTTP).
 */
class UsuariosHcCausaFallecimientoCasosTest extends TestCase
{
    use PreparaEstadias, RefreshDatabase;

    private const SECRETO = 'Textosecreto de la causa';

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEstadias();
    }

    private function fichaDe(): UsuarioHc
    {
        return UsuarioHc::withoutGlobalScopes()->find($this->persona->id);
    }

    private function causa(): ?string
    {
        return CaracterizacionUsuarioHc::where('usuario_hc_id', $this->persona->id)->value('causa_fallecimiento');
    }

    /** Marca «Fallecida» con causa desde la ficha, como el coordinador líder. */
    private function fallecida(string $causa = self::SECRETO): void
    {
        $this->como($this->usuarioCon(RolDependencia::Administracion, $this->dependencia));
        $ficha = $this->fichaDe();
        app(FichasUsuariosHc::class)->corregir($ficha, ['estado_vital' => 'fallecida', 'fecha_fallecimiento' => '2026-12-01',
            'causa_fallecimiento' => $causa], (int) $ficha->revision, 'Prueba');
        $this->como($this->edicion);
    }

    /** Campos de un PUT completo desde la ficha actual; $cambios pisa lo que se quiera. */
    private function datos(array $cambios = []): array
    {
        $f = $this->fichaDe();

        return $cambios + [
            'tipo_documento' => $f->tipo_documento, 'numero_documento' => $f->numero_documento, 'numero_ficha' => $f->numero_ficha,
            'primer_nombre' => $f->primer_nombre, 'primer_apellido' => $f->primer_apellido,
            'estado_vital' => $f->estado_vital, 'revision' => $f->revision, 'motivo' => 'Prueba',
        ];
    }

    /** Una estadía en ese componente, con su sede; se crea parado en él, como exige el modelo. */
    private function estadia(Componente $componente, string $estado = 'egresada'): Estadia
    {
        return $this->dentroDe($componente, function () use ($componente, $estado) {
            $sede = Sede::factory()->en($componente)->create();
            $fabrica = Estadia::factory()->en($componente);
            $fabrica = match ($estado) {
                'egresada' => $fabrica->egresada(),
                'anulada' => $fabrica->anulada(),
                default => $fabrica,
            };

            return $fabrica->create([
                'usuario_hc_id' => $this->persona->id, 'sede_id' => $sede->id, 'sede_nombre' => $sede->nombre,
                'ingreso_en' => '2026-12-09 08:00', 'egreso_en' => $estado === 'egresada' ? '2026-12-09 12:00' : null,
                'procedencia' => 'estabilizacion', 'procedencia_texto' => 'Estabilización',
            ]);
        });
    }

    /** El navegador manda cada salto de línea como CRLF: se guarda como LF y cuenta uno (500 para quien escribe). */
    public function test_doc26_ca40_saltos_de_linea_no_bajan_el_tope_de_500(): void
    {
        $this->como($this->usuarioCon(RolDependencia::Administracion, $this->dependencia));
        $causa = str_repeat('a', 240).str_repeat("\r\n", 20).str_repeat('a', 240);

        $ficha = $this->fichaDe();
        app(FichasUsuariosHc::class)->corregir($ficha, ['estado_vital' => 'fallecida', 'fecha_fallecimiento' => '2026-12-01',
            'causa_fallecimiento' => $causa], (int) $ficha->revision, 'Prueba de saltos de línea');

        $this->assertSame(str_replace("\r\n", "\n", $causa), $this->causa());
        $this->assertSame(500, mb_strlen($this->causa()));
    }

    /**
     * El motivo es texto libre y va a la auditoría (RN-55): el sistema no puede saber si alguien copió ahí
     * la causa. Lo que sí hace es advertirlo junto al campo; la causa misma nunca llega a la auditoría.
     */
    public function test_doc26_ca46_el_formulario_advierte_no_escribir_la_causa_en_el_motivo(): void
    {
        $this->fallecida();
        $this->como($this->usuarioCon(RolDependencia::Administracion, $this->dependencia));

        $this->get(route('usuarios-hc.edit', $this->fichaDe()))->assertOk()
            ->assertSee('no escribas aquí la causa de fallecimiento ni otros datos de salud');

        $ficha = $this->fichaDe();
        app(FichasUsuariosHc::class)->corregir($ficha, ['causa_fallecimiento' => 'Sepsis por '.self::SECRETO],
            (int) $ficha->revision, 'Llegó el certificado de defunción');
        foreach (Auditoria::withoutGlobalScopes()->get() as $registro) {
            $this->assertStringNotContainsString(self::SECRETO, $registro->descripcion.json_encode($registro->datos, JSON_UNESCAPED_UNICODE));
        }
    }

    /** CA-44: la causa escrita desde la ficha se conserva cuando el egreso es por Fallecimiento. */
    public function test_doc26_ca44_fallecida_con_causa_y_egreso_por_fallecimiento_conserva_la_causa(): void
    {
        $this->como($this->usuarioCon(RolDependencia::Administracion, $this->dependencia));
        $activa = Estadia::factory()->en($this->basica)->create([
            'usuario_hc_id' => $this->persona->id, 'sede_id' => $this->sede->id, 'ingreso_en' => '2026-12-09 08:00',
        ]);
        $this->fallecida('Cirrosis');
        $this->como($this->usuarioCon(RolDependencia::Administracion, $this->dependencia));

        $this->servicio()->registrarEgreso($activa->id, 0, ['egreso_en' => '2026-12-09T12:00',
            'motivo_egreso' => 'fallecimiento', 'fecha_fallecimiento' => '2026-12-08']);

        $this->assertSame('Cirrosis', $this->causa());
        $this->assertSame(1, CambioUsuarioHc::where('usuario_hc_id', $this->persona->id)->where('campo', 'causa_fallecimiento')->count());
    }

    /** CA-45: el historial lo ve quien ve la caracterización; Lectura y otro componente, rechazo. */
    public function test_doc26_ca45_historial_con_la_causa_solo_para_quien_ve_la_caracterizacion(): void
    {
        $this->fallecida();
        $url = route('usuarios-hc.historial', $this->persona);

        $this->como($this->edicion);
        $this->get($url)->assertOk()->assertSee(self::SECRETO);

        $this->como($this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica));
        $this->get($url)->assertForbidden();

        $this->como($this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->estabilizacion), $this->estabilizacion);
        $this->get($url)->assertForbidden();
    }

    /** CA-45: una estadía egresada da derecho a ver la causa en su componente (DOC-27, «tuvo una estadía válida»). */
    public function test_doc26_ca45_estadia_egresada_en_otro_componente_da_derecho_a_ver_la_causa(): void
    {
        $this->fallecida();
        $this->estadia($this->estabilizacion, 'egresada');

        $this->como($this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->estabilizacion), $this->estabilizacion);
        $this->get(route('usuarios-hc.show', $this->persona))->assertOk()->assertSee(self::SECRETO);
    }

    /** CA-45: una estadía anulada no da ese derecho. */
    public function test_doc26_ca45_estadia_anulada_no_da_derecho_a_ver_la_causa(): void
    {
        $this->fallecida();
        $this->estadia($this->estabilizacion, 'anulada');

        $this->como($this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->estabilizacion), $this->estabilizacion);
        $this->get(route('usuarios-hc.show', $this->persona))->assertOk()
            ->assertDontSee('Causa de fallecimiento')->assertDontSee(self::SECRETO);
    }

    /** Otra dependencia: ni ver, ni corregir, ni el historial, ni por dirección directa. */
    public function test_doc26_ca45_otra_dependencia_no_ve_ni_cambia_la_causa(): void
    {
        $this->fallecida();
        $otra = Dependencia::factory()->create();
        $componente = Componente::factory()->create(['dependencia_id' => $otra->id, 'nombre' => 'Otra', 'slug' => 'otra',
            'modulos' => ['usuarios_hc']]);
        $intruso = $this->usuarioCon(RolDependencia::Administracion, $otra, $componente);
        app(ContextoDependencia::class)->establecer($otra);
        app(ContextoDependencia::class)->establecerComponente($componente);
        $this->actingAs($intruso);

        $this->get(route('usuarios-hc.show', $this->persona))->assertNotFound()->assertDontSee(self::SECRETO);
        $this->get(route('usuarios-hc.edit', $this->persona))->assertNotFound()->assertDontSee(self::SECRETO);
        $this->get(route('usuarios-hc.historial', $this->persona))->assertNotFound()->assertDontSee(self::SECRETO);
        $this->put(route('usuarios-hc.update', $this->persona), ['estado_vital' => 'viva', 'causa_fallecimiento' => 'Cambiada', 'motivo' => 'x',
            'revision' => $this->fichaDe()->revision])->assertNotFound();

        $this->assertSame(self::SECRETO, $this->causa());
    }

    /** Lectura no puede corregir la causa ni por HTTP (la Policy lo niega). */
    public function test_doc26_ca39_lectura_no_puede_cambiar_la_causa_por_http(): void
    {
        $this->fallecida();
        $this->como($this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica));

        $this->put(route('usuarios-hc.update', $this->persona), $this->datos(['causa_fallecimiento' => 'Cambiada', 'motivo' => 'x']))
            ->assertForbidden();
        $this->assertSame(self::SECRETO, $this->causa());
    }

    /** CA-43 por HTTP: el textarea oculto con «Viva» viaja con el texto y el servidor lo descarta. */
    public function test_doc26_ca43_put_con_viva_y_causa_oculta_la_descarta(): void
    {
        $this->fallecida();
        $this->como($this->edicion);

        $this->put(route('usuarios-hc.update', $this->persona), $this->datos(['estado_vital' => 'viva', 'causa_fallecimiento' => self::SECRETO]))
            ->assertRedirect(route('usuarios-hc.show', $this->persona));

        $this->assertSame(UsuarioHc::VIVA, $this->fichaDe()->estado_vital);
        $this->assertNull($this->causa());
    }

    /** CA-41 y CA-15: un formulario abierto antes del último guardado no pisa la causa. */
    public function test_doc26_ca41_formulario_con_revision_vieja_no_pisa_la_causa(): void
    {
        $this->como($this->edicion);
        $revisionVieja = (int) $this->fichaDe()->revision;

        $this->fallecida('Causa de la otra persona');
        $this->como($this->edicion);

        $this->put(route('usuarios-hc.update', $this->persona), $this->datos([
            'estado_vital' => 'fallecida', 'causa_fallecimiento' => 'Mi causa', 'revision' => $revisionVieja,
            'motivo' => 'Certificado',
        ]))->assertSessionHasErrors('revision');

        $this->assertSame('Causa de la otra persona', $this->causa());
    }

    /** Un dato que no es texto (un arreglo) se rechaza como validación, no como error 500. */
    public function test_doc26_ca39_causa_que_llega_como_arreglo_se_rechaza_sin_500(): void
    {
        $this->como($this->edicion);

        $this->put(route('usuarios-hc.update', $this->persona), $this->datos(['estado_vital' => 'fallecida', 'causa_fallecimiento' => ['x']]))
            ->assertSessionHasErrors('causa_fallecimiento');
        $this->assertSame(UsuarioHc::VIVA, $this->fichaDe()->estado_vital);
    }

    /** CA-40 por HTTP: 501 se rechaza con el mensaje que dice el máximo. */
    public function test_doc26_ca40_501_por_http_se_rechaza_con_el_mensaje(): void
    {
        $this->como($this->edicion);

        $this->from(route('usuarios-hc.edit', $this->persona))
            ->put(route('usuarios-hc.update', $this->persona), $this->datos(['estado_vital' => 'fallecida', 'causa_fallecimiento' => str_repeat('a', 501)]))
            ->assertSessionHasErrors(['causa_fallecimiento' => 'La causa de fallecimiento puede tener hasta 500 caracteres.']);
        $this->assertSame(UsuarioHc::VIVA, $this->fichaDe()->estado_vital);
    }

    /** El aviso de coincidencias (CA-07, CA-21) no trae la causa. */
    public function test_doc26_ca45_aviso_de_coincidencias_no_trae_la_causa(): void
    {
        $this->fallecida();
        $this->como($this->edicion);
        $f = $this->fichaDe();

        $this->post(route('usuarios-hc.coincidencias'), ['tipo_documento' => $f->tipo_documento, 'numero_documento' => $f->numero_documento])
            ->assertOk()->assertDontSee(self::SECRETO)->assertDontSee('Causa de fallecimiento');
    }

    /** La ficha escapa el texto: una causa con HTML no se ejecuta en la página. */
    public function test_doc26_ca45_la_causa_se_escapa_en_la_ficha(): void
    {
        $this->fallecida('<b>Negrita</b>');

        $html = $this->get(route('usuarios-hc.show', $this->persona))->assertOk()->getContent();
        $this->assertStringNotContainsString('<b>Negrita</b>', $html);
        $this->assertStringContainsString('&lt;b&gt;Negrita&lt;/b&gt;', $html);
    }

    /** La migración baja y sube sin dejar la tabla rota (down quita la columna, up la pone). */
    public function test_doc26_ca39_migracion_baja_y_sube(): void
    {
        $migracion = require database_path('migrations/2026_12_02_000001_causa_de_fallecimiento.php');

        $migracion->down();
        $this->assertFalse(Schema::hasColumn('usuario_hc_caracterizaciones', 'causa_fallecimiento'));

        $migracion->up();
        $this->assertTrue(Schema::hasColumn('usuario_hc_caracterizaciones', 'causa_fallecimiento'));
    }
}
