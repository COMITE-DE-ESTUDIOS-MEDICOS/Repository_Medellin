<?php

namespace Tests\Feature\DocumentosPorComponente;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Models\Auditoria;
use App\Models\Carpeta;
use App\Models\CasoCctv;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Documento;
use App\Models\EnlaceCarga;
use App\Models\GrupoCustodia;
use App\Models\Marcacion;
use App\Models\Recepcion;
use App\Models\User;
use App\Services\ContextoDependencia;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * DOC-37 (CLI-25): el comando de llenado `documentos:asignar-componente` (plan-documentos, «El comando de llenado»).
 * Calle es el único componente con Documentos; Básica no lo tiene (la ventana entre los dos despliegues).
 */
class LlenadoTest extends TestCase
{
    use RefreshDatabase;

    private const TABLAS = ['carpetas' => 'componente_id', 'documentos' => 'componente_id', 'enlaces_carga' => 'componente_dueno_id', 'recepciones' => 'componente_id', 'grupos_custodia' => 'componente_id'];

    private Dependencia $dependencia;

    private Componente $calle;

    private Componente $basica;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dependencia = Dependencia::factory()->create();
        $this->calle = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $this->basica = Componente::factory()->sinModulos()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Básica', 'slug' => 'basica']);
    }

    private function mantenimiento(bool $activo): void
    {
        $this->app->instance(MaintenanceMode::class, new class($activo) implements MaintenanceMode
        {
            public function __construct(private bool $activo) {}

            public function activate(array $payload): void {}

            public function deactivate(): void {}

            public function active(): bool
            {
                return $this->activo;
            }

            public function data(): array
            {
                return [];
            }
        });
    }

    /** @return array{0:int,1:string} código y salida */
    private function correr(array $opciones = [], bool $aplicar = false): array
    {
        $this->mantenimiento($aplicar);
        $codigo = Artisan::call('documentos:asignar-componente', $opciones + ($aplicar ? ['--aplicar' => true] : []));

        return [$codigo, Artisan::output()];
    }

    private function carpeta(string $nombre, ?Carpeta $padre = null): Carpeta
    {
        return Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id, 'componente_id' => $this->calle->id, 'nombre' => $nombre, 'carpeta_id' => $padre?->id]);
    }

    private function documento(?Carpeta $carpeta = null, string $nombre = 'Documento'): Documento
    {
        $fabrica = Documento::factory();
        $carpeta && $fabrica = $fabrica->en($carpeta);

        return $fabrica->create(['nombre' => $nombre, 'dependencia_id' => $this->dependencia->id] + ($carpeta ? [] : ['componente_id' => $this->calle->id]));
    }

    /** Evidencia de una marcación de ese componente. */
    private function conMarcacion(Documento $documento, Componente $componente): void
    {
        Marcacion::factory()->de(Colaborador::factory()->en($componente)->create())->create(['documento_id' => $documento->id]);
    }

    /** La foto de Básica: carpeta «Turnos · Básica» con su documento, evidencia de una marcación de Básica. */
    private function fotoDeBasica(string $carpeta = 'Turnos · Básica'): array
    {
        $carpeta = $this->carpeta($carpeta);
        $foto = $this->documento($carpeta, 'Foto de turno');
        $this->conMarcacion($foto, $this->basica);

        return [$carpeta, $foto];
    }

    /** Deja todo como estaba antes del llenado: sin componente. */
    private function vaciar(): void
    {
        foreach (self::TABLAS as $tabla => $columna) {
            DB::table($tabla)->update([$columna => null]);
        }
    }

    private function pendientes(): int
    {
        return array_sum(array_map(fn ($tabla, $columna) => DB::table($tabla)->whereNull($columna)->count(), array_keys(self::TABLAS), self::TABLAS));
    }

    private function foto(): array
    {
        return [
            collect(self::TABLAS)->map(fn ($c, $tabla) => DB::table($tabla)->orderBy('id')->pluck($c, 'id')->all())->all(),
            DB::table('auditorias')->orderBy('id')->pluck('componente_id', 'id')->all(),
        ];
    }

    private function auditoriaVieja(?int $dependencia, int $cuantas = 2): void
    {
        foreach (range(1, $cuantas) as $_) {
            DB::table('auditorias')->insert(['dependencia_id' => $dependencia, 'accion' => 'documento.creado', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function escenarioCompleto(): void
    {
        $raiz = $this->carpeta('Actas');
        $sub = $this->carpeta('2026', $raiz);
        $this->documento($raiz, 'Acta 1');
        $this->documento($sub, 'Acta 2');
        $this->documento(null, 'Suelto en la raíz');
        $this->fotoDeBasica();

        $enlace = EnlaceCarga::factory()->hacia($raiz)->create();
        Recepcion::factory()->create(['dependencia_id' => $this->dependencia->id, 'documento_id' => $this->documento($raiz, 'Recibido')->id, 'componente_id' => $this->calle->id]);
        Recepcion::factory()->create(['dependencia_id' => $this->dependencia->id, 'documento_id' => null, 'enlace_carga_id' => $enlace->id, 'componente_id' => $this->calle->id]);

        $grupo = GrupoCustodia::withoutGlobalScopes()->create(['dependencia_id' => $this->dependencia->id, 'componente_id' => $this->calle->id, 'nombre' => CasoCctv::GRUPO_CUSTODIA]);
        $grupo->usuarios()->attach(User::factory()->count(2)->create());

        $this->vaciar();
        $this->auditoriaVieja($this->dependencia->id);
    }

    public function test_doc37_ca14_mismos_totales_y_cada_evidencia_con_su_registro(): void
    {
        $this->escenarioCompleto();
        $totales = collect(self::TABLAS)->map(fn ($c, $t) => DB::table($t)->count())->all();
        $miembros = DB::table('grupo_custodia_usuario')->pluck('user_id')->sort()->values()->all();
        $this->auditoriaVieja(null, 1);

        [$codigo, $salida] = $this->correr(aplicar: true);

        $this->assertSame(0, $codigo, $salida);
        $this->assertSame(0, $this->pendientes());
        $this->assertSame($totales, collect(self::TABLAS)->map(fn ($c, $t) => DB::table($t)->count())->all());
        $this->assertSame($miembros, DB::table('grupo_custodia_usuario')->pluck('user_id')->sort()->values()->all());

        // La evidencia, en el componente de su registro; la carpeta que solo la guarda, con ella; lo demás, en Calle.
        $this->assertSame($this->basica->id, (int) DB::table('documentos')->where('nombre', 'Foto de turno')->value('componente_id'));
        $this->assertSame($this->basica->id, (int) DB::table('carpetas')->where('nombre', 'Turnos · Básica')->value('componente_id'));
        $this->assertSame(0, DB::table('documentos')->where('nombre', '!=', 'Foto de turno')->where('componente_id', '!=', $this->calle->id)->count());
        $this->assertSame(0, DB::table('carpetas')->where('nombre', '!=', 'Turnos · Básica')->where('componente_id', '!=', $this->calle->id)->count());

        // Enlaces: el de su carpeta. Recepciones: el de su documento o el de su enlace. Grupos y auditoría: el dueño.
        $this->assertSame([$this->calle->id], DB::table('enlaces_carga')->pluck('componente_dueno_id')->map(fn ($v) => (int) $v)->unique()->all());
        $this->assertSame([$this->calle->id], DB::table('recepciones')->pluck('componente_id')->map(fn ($v) => (int) $v)->unique()->all());
        $this->assertSame($this->calle->id, (int) DB::table('grupos_custodia')->value('componente_id'));
        $this->assertSame(2, DB::table('auditorias')->where('dependencia_id', $this->dependencia->id)->where('componente_id', $this->calle->id)->where('accion', 'documento.creado')->count());
        $this->assertSame(1, DB::table('auditorias')->whereNull('dependencia_id')->whereNull('componente_id')->count());

        $registro = Auditoria::withoutGlobalScopes()->where('accion', AccionAuditoria::DocumentosAsignados->value)->sole();
        $this->assertSame($this->dependencia->id, $registro->dependencia_id);
        $this->assertSame($this->calle->id, $registro->componente_id);
        $this->assertSame(5, $registro->datos['documentos']);
        $this->assertSame(3, $registro->datos['carpetas']);
        $this->assertSame(2, $registro->datos['auditoria']);
    }

    public function test_doc37_ca14_la_derivacion_eliminada_tambien_cuenta(): void
    {
        [, $foto] = $this->fotoDeBasica();
        $colaborador = Colaborador::factory()->en($this->basica)->create();
        DB::table('derivaciones')->insert([
            'dependencia_id' => $this->dependencia->id, 'componente_id' => $this->basica->id, 'colaborador_id' => $colaborador->id,
            'cedula' => '1', 'nombre' => 'X', 'fecha_requerimiento' => '2026-12-01', 'hora_requerimiento' => '08:00:00', 'entidad' => 'E',
            'descripcion' => 'd', 'ubicacion' => 'u', 'hora_respuesta' => '09:00:00', 'tiempo_respuesta_min' => 60,
            'soporte_documento_id' => ($soporte = $this->documento($this->carpeta('Soportes'), 'Soporte'))->id,
            'created_at' => now(), 'updated_at' => now(), 'deleted_at' => now(),
        ]);
        DB::table('marcaciones')->delete();
        $this->vaciar();

        [$codigo, $salida] = $this->correr(aplicar: true);

        $this->assertSame(0, $codigo, $salida);
        $this->assertSame($this->basica->id, (int) DB::table('documentos')->where('id', $soporte->id)->value('componente_id'));
        $this->assertSame($this->basica->id, (int) DB::table('carpetas')->where('nombre', 'Soportes')->value('componente_id'));
    }

    public function test_doc37_ca25_la_revision_no_cambia_nada_y_no_imprime_nombres(): void
    {
        $this->escenarioCompleto();
        $antes = $this->foto();

        [$codigo, $salida] = $this->correr();

        $this->assertSame(0, $codigo, $salida);
        $this->assertSame($antes, $this->foto());
        $this->assertSame(0, Auditoria::withoutGlobalScopes()->where('accion', AccionAuditoria::DocumentosAsignados->value)->count());
        $this->assertStringContainsString('Revisión', $salida);
        $this->assertStringContainsString('documentos:', $salida);
        $this->assertStringNotContainsString('Acta', $salida);
        $this->assertStringNotContainsString('Foto de turno', $salida);
        $this->assertStringNotContainsString('Calle', $salida);
    }

    public function test_doc37_ca25_aplicar_exige_el_sitio_en_mantenimiento(): void
    {
        $this->escenarioCompleto();
        $antes = $this->foto();

        $this->mantenimiento(false);
        $codigo = Artisan::call('documentos:asignar-componente', ['--aplicar' => true]);

        $this->assertSame(1, $codigo);
        $this->assertStringContainsString('mantenimiento', Artisan::output());
        $this->assertSame($antes, $this->foto());
    }

    public function test_doc37_ca25_corrido_dos_veces_la_segunda_cambia_cero(): void
    {
        $this->escenarioCompleto();

        $this->assertSame(0, $this->correr(aplicar: true)[0]);
        $despues = $this->foto();
        $registros = Auditoria::withoutGlobalScopes()->count();

        [$codigo, $salida] = $this->correr(aplicar: true);

        $this->assertSame(0, $codigo, $salida);
        $this->assertStringContainsString('cero cambios', $salida);
        $this->assertSame($despues, $this->foto());
        $this->assertSame($registros, Auditoria::withoutGlobalScopes()->count(), 'la segunda corrida no deja otro registro de auditoría');
    }

    public function test_doc37_ca25_si_falla_a_la_mitad_no_deja_nada(): void
    {
        $this->escenarioCompleto();
        $antes = $this->foto();
        $registros = Auditoria::withoutGlobalScopes()->count();

        // Todo ya se escribió cuando llega el registro de auditoría: si este falla, nada debe quedar.
        Auditoria::creating(fn () => throw new RuntimeException('falla simulada'));

        [$codigo, $salida] = $this->correr(aplicar: true);

        $this->assertSame(1, $codigo);
        $this->assertStringContainsString('Se deshizo todo', $salida);
        $this->assertStringNotContainsString('falla simulada', $salida);
        $this->assertSame($antes, $this->foto());
        $this->assertSame($registros, Auditoria::withoutGlobalScopes()->count());
    }

    /** Se detiene con ese motivo y no deja nada: ni cambios ni registro de auditoría. */
    private function sinCambios(string $texto, array $opciones = []): void
    {
        $antes = $this->foto();

        [$codigo, $salida] = $this->correr($opciones, aplicar: true);

        $this->assertSame(1, $codigo, $salida);
        $this->assertStringContainsString($texto, $salida);
        $this->assertStringContainsString('No se cambió nada', $salida);
        $this->assertSame($antes, $this->foto());
        $this->assertSame(0, Auditoria::withoutGlobalScopes()->where('accion', AccionAuditoria::DocumentosAsignados->value)->count());
    }

    public function test_doc37_ca15_se_detiene_si_un_documento_es_de_registros_de_dos_componentes(): void
    {
        $carpeta = $this->carpeta('Mixta');
        $documento = $this->documento($carpeta);
        $this->conMarcacion($documento, $this->basica);
        $this->conMarcacion($documento, $this->calle);
        $this->vaciar();

        $this->sinCambios("el documento {$documento->id} pertenece a registros de dos componentes");
    }

    public function test_doc37_ca15_se_detiene_si_una_carpeta_mezcla_evidencias_de_otro_componente_con_otros_documentos(): void
    {
        [$carpeta] = $this->fotoDeBasica();
        $this->documento($carpeta, 'Otro documento');
        $this->vaciar();

        $this->sinCambios("la carpeta {$carpeta->id} mezcla evidencias de otro componente con otros documentos");
    }

    public function test_doc37_ca15_se_detiene_si_una_carpeta_guarda_evidencias_de_dos_componentes(): void
    {
        [$carpeta] = $this->fotoDeBasica();
        $otra = $this->documento($carpeta, 'Foto de Calle');
        $this->conMarcacion($otra, $this->calle);
        $this->vaciar();

        // Calle es el dueño: su evidencia no es «de otro componente», pero dos componentes en la misma carpeta sí es duda.
        $this->sinCambios("la carpeta {$carpeta->id} guarda evidencias de dos componentes");
    }

    public function test_doc37_ca15_se_detiene_si_una_subcarpeta_queda_en_otro_componente_que_su_carpeta(): void
    {
        $raiz = $this->carpeta('Principal');
        $this->documento($raiz, 'Acta');
        [$sub] = $this->fotoDeBasica('Turnos · Básica');
        DB::table('carpetas')->where('id', $sub->id)->update(['carpeta_id' => $raiz->id]);
        $this->vaciar();

        $this->sinCambios('subcarpetas de otro componente que su carpeta (ids: '.$sub->id.')');
    }

    public function test_doc37_ca15_se_detiene_si_una_carpeta_de_otro_componente_esta_bajo_un_grupo_de_custodia_de_calle(): void
    {
        [$cctv] = $this->fotoDeBasica('Seguridad CCTV · Básica');
        $grupo = GrupoCustodia::withoutGlobalScopes()->create(['dependencia_id' => $this->dependencia->id, 'componente_id' => $this->calle->id, 'nombre' => CasoCctv::GRUPO_CUSTODIA]);
        DB::table('carpetas')->where('id', $cctv->id)->update(['grupo_custodia_id' => $grupo->id]);
        $this->vaciar();

        $this->sinCambios("carpetas de otro componente bajo un grupo de custodia ajeno (ids: {$cctv->id})");
    }

    public function test_doc37_ca15_se_detiene_si_no_hay_un_dueno_claro(): void
    {
        $this->carpeta('Actas');
        $this->vaciar();

        DB::table('componentes')->where('id', $this->calle->id)->update(['modulos' => json_encode([])]);
        $this->sinCambios('ningún componente con Documentos');

        DB::table('componentes')->update(['modulos' => json_encode(['documentos'])]);
        $this->sinCambios('2 componentes con Documentos');
    }

    public function test_doc37_ca15_la_lista_de_carpetas_pone_la_carpeta_y_todo_lo_que_contiene(): void
    {
        $lista = $this->carpeta('De otro equipo');
        $sub = $this->carpeta('Sub', $lista);
        $uno = $this->documento($lista, 'Uno');
        $dos = $this->documento($sub, 'Dos');
        $propia = $this->carpeta('De Calle');
        $this->documento($propia, 'Tres');
        $this->vaciar();

        [$codigo, $salida] = $this->correr(['--carpeta' => ["{$lista->id}:{$this->basica->id}"]], aplicar: true);

        $this->assertSame(0, $codigo, $salida);
        foreach ([$lista, $sub] as $c) {
            $this->assertSame($this->basica->id, (int) DB::table('carpetas')->where('id', $c->id)->value('componente_id'));
        }
        $this->assertSame([$this->basica->id], DB::table('documentos')->whereIn('id', [$uno->id, $dos->id])->pluck('componente_id')->map(fn ($v) => (int) $v)->unique()->all());
        $this->assertSame($this->calle->id, (int) DB::table('carpetas')->where('id', $propia->id)->value('componente_id'));
        $this->assertSame($this->calle->id, (int) DB::table('documentos')->where('nombre', 'Tres')->value('componente_id'));

        // Con la misma lista, la segunda corrida no cambia nada (también con el slug del componente).
        $despues = $this->foto();
        [$codigo, $salida] = $this->correr(['--carpeta' => ["{$lista->id}:basica"]], aplicar: true);
        $this->assertSame(0, $codigo, $salida);
        $this->assertStringContainsString('cero cambios', $salida);
        $this->assertSame($despues, $this->foto());
    }

    public function test_doc37_ca15_una_lista_con_carpeta_o_componente_que_no_existe_se_rechaza(): void
    {
        $carpeta = $this->carpeta('Actas');
        $this->vaciar();

        $this->sinCambios('debe ser ID:componente', ['--carpeta' => ['9999:basica']]);
        $this->sinCambios('ese componente no existe', ['--carpeta' => ["{$carpeta->id}:nada"]]);
    }

    public function test_doc37_ca27_el_grupo_de_cctv_queda_en_calle_con_sus_usuarios_y_se_avisa_de_otro_equipo(): void
    {
        $grupo = GrupoCustodia::withoutGlobalScopes()->create(['dependencia_id' => $this->dependencia->id, 'componente_id' => $this->calle->id, 'nombre' => CasoCctv::GRUPO_CUSTODIA]);
        $de_calle = $this->usuarioConRol($this->calle);
        $de_basica = $this->usuarioConRol($this->basica);
        $grupo->usuarios()->attach([$de_calle->id, $de_basica->id]);
        $this->carpeta('Actas');
        $this->vaciar();

        [$codigo, $salida] = $this->correr(aplicar: true);

        $this->assertSame(0, $codigo, $salida);
        $this->assertSame($this->calle->id, (int) DB::table('grupos_custodia')->where('id', $grupo->id)->value('componente_id'));
        $this->assertEqualsCanonicalizing([$de_calle->id, $de_basica->id], DB::table('grupo_custodia_usuario')->where('grupo_custodia_id', $grupo->id)->pluck('user_id')->all());
        $this->assertSame($grupo->id, GrupoCustodia::cctvDe($this->calle)->id, 'los responsables siguen en el mismo grupo');
        $this->assertStringContainsString('1 miembros de grupos de custodia son de otro componente', $salida);
        $this->assertStringNotContainsString($de_basica->name, $salida);
    }

    private function usuarioConRol(Componente $componente): User
    {
        return $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $componente);
    }

    public function test_doc37_ca25_el_comando_pasa_por_encima_de_los_filtros_de_dependencia_y_componente(): void
    {
        $this->escenarioCompleto();
        $otra = Dependencia::factory()->create();
        $ajena = Componente::factory()->create(['dependencia_id' => $otra->id]);
        $carpetaAjena = Carpeta::factory()->create(['dependencia_id' => $otra->id, 'componente_id' => $ajena->id]);
        DB::table('carpetas')->where('id', $carpetaAjena->id)->update(['componente_id' => null]);

        // Parado en Básica (filtraría a Calle y a lo pendiente de ahí): el comando ve y llena todo.
        $contexto = app(ContextoDependencia::class);
        $contexto->establecer($this->dependencia);
        $contexto->establecerComponente($this->basica);

        [$codigo, $salida] = $this->correr(aplicar: true);

        $this->assertSame(0, $codigo, $salida);
        $this->assertSame(0, $this->pendientes());
        $this->assertSame($ajena->id, (int) DB::table('carpetas')->where('id', $carpetaAjena->id)->value('componente_id'), 'cada dependencia con su propio dueño');
    }
}
