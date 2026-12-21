<?php

namespace Tests\Feature\DocumentosPorComponente;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Models\Auditoria;
use App\Models\Carpeta;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Documento;
use App\Models\EnlaceCarga;
use App\Models\Recepcion;
use App\Services\Auditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * DOC-37 (CLI-21, plan D4): el enlace de carga tiene dueño (el componente de su carpeta), la auditoría y los
 * avisos lo respetan, y los enlaces ya entregados siguen recibiendo igual (CA-12).
 */
class EnlacesDeCargaTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    private Componente $calle;

    private Componente $basica;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('repositorio.disco'));
        Storage::fake('public');

        $this->dependencia = Dependencia::factory()->create();
        $this->calle = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $this->basica = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Básica', 'slug' => 'basica']);
    }

    private function carpeta(Componente $componente, string $nombre = 'Informes'): Carpeta
    {
        return Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id, 'componente_id' => $componente->id, 'nombre' => $nombre]);
    }

    /** @return array<string, mixed> */
    private function envio(): array
    {
        return [
            'remitente_nombre' => 'Ana Ramírez',
            'remitente_email' => 'ana@entidad-externa.co',
            'remitente_entidad' => 'Contratista Uno',
            'nodo' => 3,
            'archivo' => [$this->archivoPdf('acta.pdf', 'CONTENIDO')],
        ];
    }

    /**
     * Solo el formulario: la acción y los nombres de sus campos, sin el token del enlace ni lo que cambia
     * por petición (token de seguridad, ids al azar, el script de Livewire).
     *
     * @return array{action: string, campos: list<string>}
     */
    private function huellaDelFormulario(string $html, string $token): array
    {
        $this->assertSame(1, preg_match('/<form\b[^>]*action="([^"]*)"[^>]*>(.*?)<\/form>/s', $html, $m), 'No hay formulario de envío.');

        preg_match_all('/<(?:input|textarea|select)\b[^>]*\bname="([^"]+)"/', $m[2], $campos);
        $nombres = array_values(array_unique(array_filter($campos[1], fn ($n) => $n !== '_token')));
        sort($nombres);

        return ['action' => str_replace($token, 'TOKEN', $m[1]), 'campos' => $nombres];
    }

    public function test_doc37_ca12_el_enlace_nuevo_nace_con_el_componente_de_su_carpeta(): void
    {
        $carpeta = $this->carpeta($this->basica);
        $coordinador = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->basica);

        $this->actingAs($coordinador)->post(route('admin.enlaces.store'), ['carpeta_id' => $carpeta->id])
            ->assertSessionHasNoErrors();

        $enlace = EnlaceCarga::withoutGlobalScopes()->sole();
        $this->assertSame($this->basica->id, $enlace->componente_dueno_id);
        // «componente_id» (la cédula) no se toca.
        $this->assertNull($enlace->componente_id);
    }

    public function test_doc37_ca12_un_enlace_ya_entregado_recibe_igual_y_queda_en_su_componente(): void
    {
        $carpeta = $this->carpeta($this->calle);

        // Uno anterior (sin dueño) y uno nuevo (con dueño), hacia la misma carpeta.
        $viejo = EnlaceCarga::factory()->hacia($carpeta)->create();
        DB::table('enlaces_carga')->where('id', $viejo->id)->update(['componente_dueno_id' => null]);
        $nuevo = EnlaceCarga::factory()->hacia($carpeta)->create();

        $this->assertNull($viejo->fresh()->componente_dueno_id);
        $this->assertSame($this->calle->id, $nuevo->componente_dueno_id);

        $formularios = [];

        foreach ([$viejo->fresh(), $nuevo] as $enlace) {
            $token = $enlace->token();
            $url = route('envio.formulario', ['token' => $token]);
            $this->assertSame('/enviar/'.$token, parse_url($url, PHP_URL_PATH));

            $html = $this->get($url)->assertOk()->getContent();
            $formularios[] = $this->huellaDelFormulario($html, $token);

            $this->post(route('envio.recibir', ['token' => $token]), $this->envio())
                ->assertRedirect(route('envio.confirmacion'));
        }

        $this->assertNotEmpty($formularios[0]['campos']);
        $this->assertSame($formularios[0], $formularios[1]);

        // Lo recibido por el viejo queda en el componente de su carpeta, igual que lo del nuevo.
        $this->assertSame(2, Documento::withoutGlobalScopes()->where('componente_id', $this->calle->id)->count());
        $this->assertSame(2, Recepcion::withoutGlobalScopes()->where('componente_id', $this->calle->id)->count());
    }

    public function test_doc37_ca12_un_enlace_vigente_recibe_aunque_se_apague_documentos_en_el_componente(): void
    {
        $carpeta = $this->carpeta($this->basica);
        $enlace = EnlaceCarga::factory()->hacia($carpeta)->create();

        $this->basica->forceFill(['modulos' => []])->save();
        $this->assertFalse($this->basica->fresh()->tieneModulo('documentos'));

        $this->get(route('envio.formulario', ['token' => $enlace->token()]))->assertOk();
        $this->post(route('envio.recibir', ['token' => $enlace->token()]), $this->envio())
            ->assertRedirect(route('envio.confirmacion'));

        $this->assertSame(1, Recepcion::withoutGlobalScopes()->where('componente_id', $this->basica->id)->count());
    }

    public function test_doc37_ca12_el_aviso_de_envio_solo_llega_a_quien_sigue_siendo_del_componente(): void
    {
        $carpeta = $this->carpeta($this->basica);
        $quienLoCreo = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->basica);
        $enlace = EnlaceCarga::factory()->hacia($carpeta)->creadoPor($quienLoCreo)->create();

        // Sigue en Básica: se entera.
        $this->post(route('envio.recibir', ['token' => $enlace->token()]), $this->envio())->assertRedirect();
        $this->assertSame(1, $quienLoCreo->notifications()->count());

        // Pasó a Calle: ya no le llega nada de Básica.
        DB::table('dependencia_usuario')->where('user_id', $quienLoCreo->id)->update(['componente_id' => $this->calle->id]);
        $this->post(route('envio.recibir', ['token' => $enlace->token()]), $this->envio())->assertRedirect();
        $this->assertSame(1, $quienLoCreo->fresh()->notifications()->count());

        // El coordinador líder sí, esté donde esté.
        $lider = $this->usuarioCon(RolDependencia::Administracion, $this->dependencia);
        $suyo = EnlaceCarga::factory()->hacia($carpeta)->creadoPor($lider)->create();
        $this->post(route('envio.recibir', ['token' => $suyo->token()]), $this->envio())->assertRedirect();
        $this->assertSame(1, $lider->notifications()->count());

        // Una persona inactiva no recibe nada.
        $inactivo = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->basica);
        $inactivo->forceFill(['activo' => false])->save();
        $deInactivo = EnlaceCarga::factory()->hacia($carpeta)->creadoPor($inactivo)->create();
        $this->post(route('envio.recibir', ['token' => $deInactivo->token()]), $this->envio())->assertRedirect();
        $this->assertSame(0, $inactivo->notifications()->count());
    }

    public function test_doc37_ca12_el_aviso_de_comentario_solo_llega_a_quien_es_del_componente(): void
    {
        $carpeta = $this->carpeta($this->basica);
        $autor = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->basica);
        $subio = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->basica);
        $documento = Documento::factory()->en($carpeta)->create(['creado_por' => $subio->id]);

        $this->actingAs($autor)->post(route('documentos.comentarios.store', $documento), ['texto' => 'Primero'])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, $subio->notifications()->count());

        // Quien subió el archivo pasó a otro equipo: no se entera.
        DB::table('dependencia_usuario')->where('user_id', $subio->id)->update(['componente_id' => $this->calle->id]);
        $this->actingAs($autor)->post(route('documentos.comentarios.store', $documento), ['texto' => 'Segundo'])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, $subio->fresh()->notifications()->count());
    }

    public function test_doc37_ca17_otro_componente_no_ve_la_auditoria_vieja_de_calle_y_si_la_suya(): void
    {
        $carpeta = $this->carpeta($this->basica);
        $deBasica = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->basica);
        $deCalle = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->calle);

        $this->actingAs($deBasica)->post(route('admin.enlaces.store'), ['carpeta_id' => $carpeta->id, 'proposito' => 'Informes del mes'])
            ->assertSessionHasNoErrors();

        // La auditoría de un enlace lleva el componente dueño, no el de la cédula.
        $registro = Auditoria::where('accion', AccionAuditoria::EnlaceCreado->value)->sole();
        $this->assertSame($this->basica->id, $registro->componente_id);

        $this->actingAs($deBasica)->get(route('auditoria.index'))->assertOk()->assertSee('hacia «Informes»', false);
        $this->actingAs($deCalle)->get(route('auditoria.index'))->assertOk()->assertDontSee('hacia «Informes»', false);
    }

    public function test_doc37_ca17_el_auditor_usa_el_dueno_y_no_la_cedula_en_un_enlace(): void
    {
        $carpeta = $this->carpeta($this->basica);
        $enlace = EnlaceCarga::factory()->hacia($carpeta)->create(['componente_id' => $this->calle->id]);

        $registro = app(Auditor::class)->registrar(AccionAuditoria::EnlaceRevocado, $enlace, 'Revocó');

        $this->assertSame($this->basica->id, $registro->componente_id);
    }

    public function test_doc37_ca12_enlace_crear_busca_por_componente_y_se_detiene_si_el_nombre_se_repite(): void
    {
        $this->carpeta($this->calle);
        $deBasica = $this->carpeta($this->basica);

        // Sin indicar: el nombre está en dos componentes, se detiene y no crea nada.
        $this->artisan('enlace:crear', ['carpeta' => 'Informes', '--dependencia' => $this->dependencia->slug])
            ->expectsOutputToContain('--componente')
            ->assertExitCode(1);
        $this->assertSame(0, EnlaceCarga::withoutGlobalScopes()->count());

        // Indicando el componente: crea el de Básica, con su dueño.
        $this->artisan('enlace:crear', ['carpeta' => 'Informes', '--dependencia' => $this->dependencia->slug, '--componente' => 'basica'])
            ->assertExitCode(0);

        $enlace = EnlaceCarga::withoutGlobalScopes()->sole();
        $this->assertSame($deBasica->id, $enlace->carpeta_id);
        $this->assertSame($this->basica->id, $enlace->componente_dueno_id);
        $this->assertSame($this->basica->id, Auditoria::where('accion', AccionAuditoria::EnlaceCreado->value)->sole()->componente_id);

        // Un nombre que no se repite no pide componente.
        $this->carpeta($this->calle, 'Única');
        $this->artisan('enlace:crear', ['carpeta' => 'Única', '--dependencia' => $this->dependencia->slug])->assertExitCode(0);
        $this->assertSame($this->calle->id, EnlaceCarga::withoutGlobalScopes()->latest('id')->first()->componente_dueno_id);
    }
}
