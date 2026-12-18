<?php

namespace Tests\Feature\UsuariosHc;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Models\Auditoria;
use App\Models\CambioUsuarioHc;
use App\Models\CaracterizacionUsuarioHc;
use App\Models\Estadia;
use App\Models\IdentidadUsuarioHc;
use App\Models\UsuarioHc;
use App\Services\FichasUsuariosHc;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\IngresosEgresos\PreparaEstadias;
use Tests\TestCase;

/** DOC-26 v1.3 (UHC-23): la causa de fallecimiento en el servicio, el egreso de DOC-27 y la auditoría. */
class UsuariosHcCausaFallecimientoTest extends TestCase
{
    use PreparaEstadias, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEstadias();
        Notification::fake();
    }

    /** Con solo estadías egresadas, la ficha la corrige el coordinador líder (CA-24). */
    private function comoLider(): void
    {
        $this->como($this->usuarioCon(RolDependencia::Administracion, $this->dependencia));
    }

    private function fichaDe(): UsuarioHc
    {
        return UsuarioHc::withoutGlobalScopes()->find($this->persona->id);
    }

    private function corregir(array $cambios, ?string $motivo = 'Corrección de prueba'): array
    {
        $ficha = $this->fichaDe();

        return app(FichasUsuariosHc::class)->corregir($ficha, $cambios, (int) $ficha->revision, $motivo);
    }

    private function causa(): ?string
    {
        return CaracterizacionUsuarioHc::where('usuario_hc_id', $this->persona->id)->value('causa_fallecimiento');
    }

    private function filasDeCausa()
    {
        return CambioUsuarioHc::where('usuario_hc_id', $this->persona->id)->where('campo', 'causa_fallecimiento')->orderBy('id')->get();
    }

    private function fallecida(?string $causa = null): void
    {
        $this->corregir(['estado_vital' => 'fallecida', 'fecha_fallecimiento' => '2026-12-01', 'causa_fallecimiento' => $causa ?? 'No se conoce']);
    }

    /** Como la deja un egreso por Fallecimiento: fallecida y sin causa. */
    private function fallecidaSinCausa(): void
    {
        app(FichasUsuariosHc::class)->cambiarEstadoVital($this->fichaDe(), UsuarioHc::FALLECIDA, Carbon::parse('2026-12-01'), 'Egreso por fallecimiento');
    }

    private function estadiaEgresada(): Estadia
    {
        return Estadia::factory()->en($this->basica)->egresada()->create([
            'usuario_hc_id' => $this->persona->id, 'sede_id' => $this->sede->id, 'sede_nombre' => $this->sede->nombre,
            'ingreso_en' => '2026-12-09 08:00', 'egreso_en' => '2026-12-09 12:00',
            'procedencia' => 'estabilizacion', 'procedencia_texto' => 'Estabilización',
        ]);
    }

    public function test_doc26_ca39_pasar_a_fallecida_exige_la_causa_y_con_ella_se_guarda(): void
    {
        foreach (['', '   ', "\u{00A0}", null] as $vacia) {
            $this->assertRechazo(fn () => $this->corregir(['estado_vital' => 'fallecida', 'causa_fallecimiento' => $vacia]),
                'causa_fallecimiento', 'Escribe la causa de fallecimiento; si no se conoce, escribe «No se conoce»');
        }
        // Sin mandar el campo, tampoco.
        $this->assertRechazo(fn () => $this->corregir(['estado_vital' => 'fallecida']), 'causa_fallecimiento', 'Escribe la causa');

        $this->assertSame(UsuarioHc::VIVA, $this->fichaDe()->estado_vital);
        $this->assertSame(0, CambioUsuarioHc::count());
        $this->assertSame(0, CaracterizacionUsuarioHc::count());

        $cambios = $this->corregir(['estado_vital' => 'fallecida', 'fecha_fallecimiento' => '2026-12-01', 'causa_fallecimiento' => 'No se conoce']);

        $this->assertContains('Causa de fallecimiento', $cambios);
        $this->assertSame(UsuarioHc::FALLECIDA, $this->fichaDe()->estado_vital);
        $this->assertSame('No se conoce', $this->causa());
    }

    public function test_doc26_ca40_hasta_500_caracteres_recortada_y_no_sirve_para_buscar(): void
    {
        $this->corregir(['estado_vital' => 'fallecida', 'causa_fallecimiento' => '  Paro cardíaco  ']);
        $this->assertSame('Paro cardíaco', $this->causa());

        $this->assertRechazo(fn () => $this->corregir(['causa_fallecimiento' => str_repeat('a', 501)]),
            'causa_fallecimiento', 'puede tener hasta 500 caracteres');
        // Los espacios de los extremos no cuentan.
        $this->assertRechazo(fn () => $this->corregir(['causa_fallecimiento' => ' '.str_repeat('a', 501).' ']), 'causa_fallecimiento', '500');
        $this->assertSame('Paro cardíaco', $this->causa());

        $this->corregir(['causa_fallecimiento' => ' '.str_repeat('é', 500)."\u{00A0}"]);
        $this->assertSame(500, mb_strlen($this->causa()));

        $this->corregir(['causa_fallecimiento' => '  Paro cardíaco  ']);
        $this->assertCount(0, UsuarioHc::buscar('cardiaco')->get());
        $this->assertCount(0, UsuarioHc::buscar('Paro')->get());
        $this->assertSame(0, IdentidadUsuarioHc::count());
    }

    public function test_doc26_ca41_fallecida_sin_causa_se_corrige_sin_escribirla(): void
    {
        Storage::fake(config('repositorio.disco'));
        $this->fallecidaSinCausa();
        $this->assertSame(0, CaracterizacionUsuarioHc::count());

        $this->corregir(['fecha_fallecimiento' => '2026-11-30']);
        $this->corregir(['primer_nombre' => 'Marta']);
        $this->corregir(['alias' => 'Mati'], 'Foto y alias');
        app(FichasUsuariosHc::class)->corregir($this->fichaDe(), [], (int) $this->fichaDe()->revision, 'Foto', UploadedFile::fake()->image('f.jpg', 100, 100));

        $this->assertNull($this->causa());
        $this->assertSame(0, CaracterizacionUsuarioHc::count());
        $this->assertSame(0, $this->filasDeCausa()->count());
        $this->assertNotNull($this->fichaDe()->foto_id);

        // La causa sola, con motivo; sin él no.
        $this->assertRechazo(fn () => $this->corregir(['causa_fallecimiento' => 'Cirrosis'], ''), 'motivo', 'Escribe el motivo');
        $this->assertNull($this->causa());
        $this->corregir(['causa_fallecimiento' => 'Cirrosis'], 'Llegó el certificado');
        $this->assertSame('Cirrosis', $this->causa());
    }

    public function test_doc26_ca41_la_causa_escrita_no_se_vacia_y_se_cambia_con_motivo(): void
    {
        $this->fallecida('Cirrosis');

        foreach (['', '  ', "\u{00A0}"] as $vacia) {
            $this->assertRechazo(fn () => $this->corregir(['causa_fallecimiento' => $vacia]),
                'causa_fallecimiento', 'no se puede dejar vacía mientras la persona esté fallecida; si no se conoce, escribe «No se conoce»');
        }
        $this->assertSame('Cirrosis', $this->causa());

        // Si no llega, no cambia: se corrige lo demás.
        $this->corregir(['primer_nombre' => 'Marta']);
        $this->assertSame('Cirrosis', $this->causa());

        // Otro texto, solo con motivo.
        $this->assertRechazo(fn () => $this->corregir(['causa_fallecimiento' => 'Sepsis'], ' '), 'motivo', 'Escribe el motivo');
        $this->assertSame('Cirrosis', $this->causa());
        $this->corregir(['causa_fallecimiento' => 'Sepsis'], 'Certificado nuevo');
        $this->assertSame('Sepsis', $this->causa());
        $this->assertSame(CaracterizacionUsuarioHc::where('usuario_hc_id', $this->persona->id)->count(), 1);
    }

    public function test_doc26_ca42_historial_con_la_causa_y_auditoria_solo_con_el_nombre_del_campo(): void
    {
        $this->fallecida('Hepatitis C avanzada');
        $this->corregir(['causa_fallecimiento' => 'Cirrosis hepática'], 'Certificado nuevo');

        $filas = $this->filasDeCausa();
        $this->assertCount(2, $filas);
        $this->assertSame([null, 'Hepatitis C avanzada', 'identificacion'], [$filas[0]->antes, $filas[0]->despues, $filas[0]->seccion]);
        $this->assertSame(['Hepatitis C avanzada', 'Cirrosis hepática', 'Certificado nuevo', 'Causa de fallecimiento'],
            [$filas[1]->antes, $filas[1]->despues, $filas[1]->motivo, $filas[1]->etiqueta]);

        $registro = Auditoria::where('accion', AccionAuditoria::UsuarioHcActualizado->value)->latest('id')->first();
        $this->assertMismosDatos(['cambios' => ['Causa de fallecimiento'], 'motivo' => 'Certificado nuevo'], $registro->datos);

        $lider = $this->usuarioCon(RolDependencia::Administracion, $this->dependencia);
        $this->como($lider);
        $this->get(route('auditoria.index'))->assertOk()->assertSee('Causa de fallecimiento')
            ->assertDontSee('Hepatitis')->assertDontSee('Cirrosis');
    }

    public function test_doc26_ca43_volver_a_viva_quita_causa_y_fecha_y_no_vuelve_sola(): void
    {
        $this->fallecida('Cirrosis');

        // Con «Viva», lo que llegue de causa se descarta.
        $this->corregir(['estado_vital' => 'viva', 'fecha_fallecimiento' => '2026-12-02', 'causa_fallecimiento' => 'Esto no se guarda'], 'Fue un error');

        $this->assertSame(UsuarioHc::VIVA, $this->fichaDe()->estado_vital);
        $this->assertNull($this->fichaDe()->fecha_fallecimiento);
        $this->assertNull($this->causa());
        $ultima = $this->filasDeCausa()->last();
        $this->assertSame(['Cirrosis', null, 'Fue un error'], [$ultima->antes, $ultima->despues, $ultima->motivo]);

        // Al volver a «Fallecida» la causa no vuelve sola: se pide otra vez.
        $this->assertRechazo(fn () => $this->corregir(['estado_vital' => 'fallecida']), 'causa_fallecimiento', 'Escribe la causa');
        $this->assertNull($this->causa());
        $this->corregir(['estado_vital' => 'fallecida', 'causa_fallecimiento' => 'Sepsis']);
        $this->assertSame('Sepsis', $this->causa());
    }

    public function test_doc26_ca44_el_egreso_por_fallecimiento_no_pide_ni_cambia_la_causa(): void
    {
        $this->comoLider();
        // Registrar el egreso: no pide causa y no la escribe.
        $estadia = Estadia::factory()->en($this->basica)->create([
            'usuario_hc_id' => $this->persona->id, 'sede_id' => $this->sede->id, 'ingreso_en' => '2026-12-09 08:00',
        ]);
        $this->servicio()->registrarEgreso($estadia->id, 0, ['egreso_en' => '2026-12-09T12:00', 'motivo_egreso' => 'fallecimiento', 'fecha_fallecimiento' => '2026-12-08']);

        $this->assertSame(UsuarioHc::FALLECIDA, $this->fichaDe()->estado_vital);
        $this->assertNull($this->causa());
        $this->assertSame(0, CaracterizacionUsuarioHc::count());
        $this->assertSame(0, $this->filasDeCausa()->count());

        // Con una causa ya escrita, corregir el egreso (fecha) no la toca.
        $this->corregir(['causa_fallecimiento' => 'Cirrosis'], 'Llegó el certificado');
        $this->servicio()->corregirEgreso($estadia->id, 1, 'Fecha mal escrita', ['fecha_fallecimiento' => '2026-12-07']);
        $this->servicio()->corregirEgreso($estadia->id, 2, 'Hora', ['egreso_en' => '2026-12-09T13:00']);

        $this->assertSame('2026-12-07', $this->fichaDe()->fecha_fallecimiento->format('Y-m-d'));
        $this->assertSame('Cirrosis', $this->causa());
        $this->assertSame(1, $this->filasDeCausa()->count());

        // Corregir un egreso cualquiera a Fallecimiento, en otra persona sin causa.
        $otra = UsuarioHc::factory()->en($this->basica)->create();
        $egresada = Estadia::factory()->en($this->basica)->egresada()->create([
            'usuario_hc_id' => $otra->id, 'sede_id' => $this->sede->id, 'sede_nombre' => $this->sede->nombre,
            'ingreso_en' => '2026-12-08 08:00', 'egreso_en' => '2026-12-08 12:00',
            'procedencia' => 'estabilizacion', 'procedencia_texto' => 'Estabilización',
        ]);
        $this->servicio()->corregirEgreso($egresada->id, 0, 'Era fallecimiento', ['motivo_egreso' => 'fallecimiento', 'fecha_fallecimiento' => '2026-12-08']);

        $this->assertSame(UsuarioHc::FALLECIDA, UsuarioHc::withoutGlobalScopes()->find($otra->id)->estado_vital);
        $this->assertSame(0, CaracterizacionUsuarioHc::where('usuario_hc_id', $otra->id)->count());
    }

    public function test_doc26_ca44_reabrir_o_anular_con_la_persona_viva_quita_la_causa(): void
    {
        $this->comoLider();
        // Un día distinto por vuelta: las dos estadías de la persona no se cruzan.
        foreach (['reabrir' => '2026-12-07', 'anular' => '2026-12-09'] as $accion => $dia) {
            $estadia = Estadia::factory()->en($this->basica)->create([
                'usuario_hc_id' => $this->persona->id, 'sede_id' => $this->sede->id, 'ingreso_en' => "{$dia} 08:00",
            ]);
            $this->servicio()->registrarEgreso($estadia->id, 0, ['egreso_en' => "{$dia}T12:00", 'motivo_egreso' => 'fallecimiento']);
            $this->corregir(['causa_fallecimiento' => 'Cirrosis'], 'Llegó el certificado');
            $this->assertSame('Cirrosis', $this->causa());

            // «¿La persona está viva?» → Sí (IYE-10): vuelve a Viva por cambiarEstadoVital y la causa se va al historial.
            $this->servicio()->{$accion}($estadia->id, 1, "Prueba de {$accion}", true);

            $this->assertSame(UsuarioHc::VIVA, $this->fichaDe()->estado_vital, $accion);
            $this->assertNull($this->causa(), $accion);
            $this->assertSame('Cirrosis', $this->filasDeCausa()->sortByDesc('id')->first()?->antes, $accion);
            if ($accion === 'reabrir') {
                // Deja la estadía cerrada otra vez para la siguiente vuelta (una sola activa por persona).
                $this->servicio()->registrarEgreso($estadia->id, 2, ['egreso_en' => "{$dia}T13:00", 'motivo_egreso' => 'egreso_voluntario']);
            }
        }
    }

    public function test_doc26_ca44_volver_a_viva_desde_ingresos_y_egresos_quita_la_causa_con_historial(): void
    {
        $this->comoLider();
        $estadia = $this->estadiaEgresada();
        $this->servicio()->corregirEgreso($estadia->id, 0, 'Era fallecimiento', ['motivo_egreso' => 'fallecimiento']);
        $this->corregir(['causa_fallecimiento' => 'Sepsis'], 'Llegó el certificado');
        $this->assertSame('Sepsis', $this->causa());

        // corregirEgreso con «la persona está viva».
        $this->servicio()->corregirEgreso($estadia->id, 1, 'Estaba viva', ['motivo_egreso' => 'evasion', 'persona_viva' => true]);

        $this->assertSame(UsuarioHc::VIVA, $this->fichaDe()->estado_vital);
        $this->assertNull($this->causa());
        $fila = $this->filasDeCausa()->last();
        $this->assertSame(['Sepsis', null, 'Corrección del egreso: Estaba viva'], [$fila->antes, $fila->despues, $fila->motivo]);
        $auditoria = Auditoria::where('accion', AccionAuditoria::UsuarioHcActualizado->value)->latest('id')->first();
        $this->assertContains('Causa de fallecimiento', $auditoria->datos['cambios']);

        // cambiarEstadoVital(viva) directo: el camino de reabrir y anular (IYE-10).
        $this->corregir(['estado_vital' => 'fallecida', 'causa_fallecimiento' => 'Paro respiratorio']);
        $this->assertSame('Paro respiratorio', $this->causa());
        app(FichasUsuariosHc::class)->cambiarEstadoVital($this->fichaDe(), UsuarioHc::VIVA, null, 'Reabierta: la persona está viva');

        $this->assertNull($this->causa());
        $fila = $this->filasDeCausa()->last();
        $this->assertSame(['Paro respiratorio', null, 'Reabierta: la persona está viva'], [$fila->antes, $fila->despues, $fila->motivo]);
        $this->assertSame(4, $this->filasDeCausa()->count());
    }

    public function test_doc26_ca46_ningun_registro_de_la_auditoria_contiene_la_causa(): void
    {
        $this->comoLider();
        $estadia = $this->estadiaEgresada();
        $this->fallecida('Textosecreto uno');
        $this->corregir(['causa_fallecimiento' => 'Textosecreto dos'], 'Certificado nuevo');
        $this->corregir(['estado_vital' => 'viva'], 'Fue un error');
        $this->corregir(['estado_vital' => 'fallecida', 'causa_fallecimiento' => 'Textosecreto tres']);
        $this->servicio()->corregirEgreso($estadia->id, 0, 'Era fallecimiento', ['motivo_egreso' => 'fallecimiento']);
        $this->servicio()->corregirEgreso($estadia->id, 1, 'Estaba viva', ['motivo_egreso' => 'evasion', 'persona_viva' => true]);

        $registros = Auditoria::withoutGlobalScopes()->get();
        $this->assertGreaterThan(4, $registros->count());
        foreach ($registros as $registro) {
            $this->assertStringNotContainsString('Textosecreto', $registro->descripcion.json_encode($registro->datos, JSON_UNESCAPED_UNICODE));
        }
    }
}
