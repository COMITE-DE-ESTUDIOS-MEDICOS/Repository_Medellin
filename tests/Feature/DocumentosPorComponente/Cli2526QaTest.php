<?php

namespace Tests\Feature\DocumentosPorComponente;

use App\Enums\AccionAuditoria;
use App\Models\Auditoria;
use App\Models\Carpeta;
use App\Models\CasoCctv;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Documento;
use App\Models\EnlaceCarga;
use App\Models\Marcacion;
use App\Models\Recepcion;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * QA de CLI-25 y CLI-26 (DOC-37): huecos de prueba y bordes del comando de llenado.
 */
class Cli2526QaTest extends TestCase
{
    use RefreshDatabase;

    private const TABLAS = ['carpetas' => 'componente_id', 'documentos' => 'componente_id', 'enlaces_carga' => 'componente_dueno_id', 'recepciones' => 'componente_id', 'grupos_custodia' => 'componente_id'];

    private Dependencia $dep;

    private Componente $calle;

    private Componente $basica;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dep = Dependencia::factory()->create();
        $this->calle = Componente::factory()->create(['dependencia_id' => $this->dep->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $this->basica = Componente::factory()->sinModulos()->create(['dependencia_id' => $this->dep->id, 'nombre' => 'Basica', 'slug' => 'basica']);
    }

    private function correr(array $opciones = [], bool $aplicar = true): array
    {
        $this->app->instance(MaintenanceMode::class, new class($aplicar) implements MaintenanceMode
        {
            public function __construct(private bool $a) {}

            public function activate(array $payload): void {}

            public function deactivate(): void {}

            public function active(): bool
            {
                return $this->a;
            }

            public function data(): array
            {
                return [];
            }
        });
        $codigo = Artisan::call('documentos:asignar-componente', $opciones + ($aplicar ? ['--aplicar' => true] : []));

        return [$codigo, Artisan::output()];
    }

    private function carpeta(string $n, ?Carpeta $padre = null, ?Componente $c = null): Carpeta
    {
        return Carpeta::factory()->create(['dependencia_id' => $this->dep->id, 'componente_id' => ($c ?? $this->calle)->id, 'nombre' => $n, 'carpeta_id' => $padre?->id]);
    }

    private function documento(?Carpeta $carpeta = null, string $n = 'Doc'): Documento
    {
        $f = Documento::factory();
        $carpeta && $f = $f->en($carpeta);

        return $f->create(['nombre' => $n, 'dependencia_id' => $this->dep->id] + ($carpeta ? [] : ['componente_id' => $this->calle->id]));
    }

    private function vaciar(): void
    {
        foreach (self::TABLAS as $t => $c) {
            DB::table($t)->update([$c => null]);
        }
    }

    private function foto(): array
    {
        return [
            collect(self::TABLAS)->map(fn ($c, $t) => DB::table($t)->orderBy('id')->pluck($c, 'id')->all())->all(),
            DB::table('auditorias')->orderBy('id')->pluck('componente_id', 'id')->all(),
        ];
    }

    private function comp(string $tabla, int $id, string $col = 'componente_id'): int
    {
        return (int) DB::table($tabla)->where('id', $id)->value($col);
    }

    private function supervision(Componente $c, array $evidencias): int
    {
        $p = Colaborador::factory()->en($c)->create();

        return DB::table('supervisiones')->insertGetId([
            'dependencia_id' => $c->dependencia_id, 'componente_id' => $c->id, 'supervisor_id' => $p->id, 'supervisor_nombre' => 'S',
            'supervisor_cedula' => '1', 'dinamizador1_id' => $p->id, 'visita_at' => now(), 'descripcion_punto' => 'x',
            'c_horario' => 3, 'c_presencia' => 3, 'c_territorio' => 3, 'c_aplicativos' => 3, 'c_protocolos' => 3, 'c_epp' => 3,
            'c_comunidad' => 3, 'c_mediacion' => 3, 'c_presentacion' => 3, 'calificacion_global' => 3, 'incidencia' => 'ninguna',
            'casos_escalados' => false, 'recomendaciones' => 'x', 'created_at' => now(), 'updated_at' => now(),
        ] + $evidencias);
    }

    public function test_qa_supervisiones_y_cctv_dan_su_componente_a_la_evidencia_y_a_su_carpeta(): void
    {
        $cs = $this->carpeta('Sup');
        $s = $this->documento($cs, 'S1');
        $this->supervision($this->basica, ['evidencia1_documento_id' => $s->id]);
        $cc = $this->carpeta('Cctv');
        $c = $this->documento($cc, 'C1');
        CasoCctv::factory()->de($this->basica)->create(['soporte_documento_id' => $c->id]);
        $this->vaciar();

        [$codigo, $salida] = $this->correr();

        $this->assertSame(0, $codigo, $salida);
        foreach ([[$s, $cs], [$c, $cc]] as [$d, $car]) {
            $this->assertSame($this->basica->id, $this->comp('documentos', $d->id));
            $this->assertSame($this->basica->id, $this->comp('carpetas', $car->id));
        }
    }

    public function test_qa_recepcion_sin_documento_ni_enlace_va_al_dueno(): void
    {
        $this->carpeta('A');
        Recepcion::factory()->create(['dependencia_id' => $this->dep->id, 'documento_id' => null, 'enlace_carga_id' => null, 'componente_id' => $this->calle->id]);
        $this->vaciar();

        [$codigo, $salida] = $this->correr();

        $this->assertSame(0, $codigo, $salida);
        $this->assertSame($this->calle->id, (int) DB::table('recepciones')->value('componente_id'));
    }

    public function test_qa_recepcion_de_documento_de_basica_toma_basica(): void
    {
        $car = $this->carpeta('F');
        $d = $this->documento($car);
        Marcacion::factory()->de(Colaborador::factory()->en($this->basica)->create())->create(['documento_id' => $d->id]);
        Recepcion::factory()->create(['dependencia_id' => $this->dep->id, 'documento_id' => $d->id, 'componente_id' => $this->calle->id]);
        $this->vaciar();

        $this->correr();

        $this->assertSame($this->basica->id, (int) DB::table('recepciones')->value('componente_id'));
    }

    public function test_qa_lista_repetida_con_componentes_distintos_se_rechaza(): void
    {
        // Hallazgo: la lista repetida (misma carpeta, dos componentes) no se rechaza: gana la ultima en silencio.
        $car = $this->carpeta('X');
        $this->documento($car);
        $this->vaciar();
        $antes = $this->foto();

        [$codigo, $salida] = $this->correr(['--carpeta' => ["{$car->id}:calle", "{$car->id}:basica"]]);

        $this->assertSame(1, $codigo, 'debia detenerse: misma carpeta con dos componentes. Salida: '.$salida);
        $this->assertSame($antes, $this->foto());
    }

    public function test_qa_lista_con_formatos_raros_se_rechaza_sin_cambios(): void
    {
        $car = $this->carpeta('X');
        $this->vaciar();
        $antes = $this->foto();
        foreach (['', ':', "{$car->id}:", ':calle', 'abc:calle', "-{$car->id}:calle", "{$car->id}:calle:otro"] as $par) {
            [$codigo, $salida] = $this->correr(['--carpeta' => [$par]]);
            $this->assertSame(1, $codigo, "par «{$par}»: ".$salida);
            $this->assertSame($antes, $this->foto());
        }
    }

    public function test_qa_lista_padre_e_hija_del_mismo_componente_funciona_en_ambos_ordenes(): void
    {
        $padre = $this->carpeta('P');
        $hija = $this->carpeta('H', $padre);
        $nieta = $this->carpeta('N', $hija);
        $doc = $this->documento($nieta);

        foreach ([["{$padre->id}:basica", "{$hija->id}:basica"], ["{$hija->id}:basica", "{$padre->id}:basica"]] as $lista) {
            $this->vaciar();
            [$codigo, $salida] = $this->correr(['--carpeta' => $lista]);

            $this->assertSame(0, $codigo, implode(' ', $lista).': '.$salida);
            foreach ([$padre, $hija, $nieta] as $c) {
                $this->assertSame($this->basica->id, $this->comp('carpetas', $c->id));
            }
            $this->assertSame($this->basica->id, $this->comp('documentos', $doc->id));
        }
    }

    public function test_qa_lista_hija_en_otro_componente_que_el_padre_se_detiene_sin_importar_el_orden(): void
    {
        // La entrada mas profunda gana (hija:calle); queda una subcarpeta de Calle bajo un padre de Basica y el plan manda detenerse.
        // Si el orden no se respetara (el padre pisara a la hija), todo quedaria en Basica y NO se detendria.
        $padre = $this->carpeta('P');
        $hija = $this->carpeta('H', $padre);
        $nieta = $this->carpeta('N', $hija);
        $this->documento($nieta);
        $this->vaciar();
        $antes = $this->foto();

        foreach ([["{$hija->id}:calle", "{$padre->id}:basica"], ["{$padre->id}:basica", "{$hija->id}:calle"]] as $lista) {
            [$codigo, $salida] = $this->correr(['--carpeta' => $lista]);

            $this->assertSame(1, $codigo, implode(' ', $lista).': '.$salida);
            $this->assertStringContainsString('subcarpetas de otro componente', $salida);
            $this->assertSame($antes, $this->foto());
        }
    }

    public function test_qa_componente_eliminado_con_documentos_no_cuenta_como_dueno(): void
    {
        $this->carpeta('A');
        $viejo = Componente::factory()->create(['dependencia_id' => $this->dep->id, 'nombre' => 'Viejo', 'slug' => 'viejo']);
        $viejo->delete();
        $this->vaciar();

        [$codigo, $salida] = $this->correr();

        $this->assertSame(0, $codigo, 'un componente eliminado (SoftDeletes) no deberia contar como segundo dueno: '.$salida);
        $this->assertSame($this->calle->id, (int) DB::table('carpetas')->value('componente_id'));
    }

    public function test_qa_otra_dependencia_sin_dueno_detiene_todo_y_no_deja_la_primera_llena(): void
    {
        $this->carpeta('A');
        $otra = Dependencia::factory()->create();
        Componente::factory()->sinModulos()->create(['dependencia_id' => $otra->id, 'slug' => 'x', 'nombre' => 'X']);
        Carpeta::factory()->create(['dependencia_id' => $otra->id, 'componente_id' => Componente::withoutGlobalScopes()->where('dependencia_id', $otra->id)->value('id')]);
        $this->vaciar();
        $antes = $this->foto();

        [$codigo, $salida] = $this->correr();

        $this->assertSame(1, $codigo);
        $this->assertSame($antes, $this->foto(), 'la dependencia 1 no puede quedar llena');
        $this->assertSame(0, Auditoria::withoutGlobalScopes()->where('accion', AccionAuditoria::DocumentosAsignados->value)->count());
    }

    public function test_qa_no_pisa_lo_que_ya_tiene_componente_y_documentos_inactivos_se_llenan(): void
    {
        $car = $this->carpeta('A');
        $ya = $this->documento($car, 'Ya');
        $inactivo = $this->documento($car, 'Inactivo');
        $this->vaciar();
        DB::table('documentos')->where('id', $ya->id)->update(['componente_id' => $this->calle->id]);
        DB::table('documentos')->where('id', $inactivo->id)->update(['activo' => false]);

        [$codigo, $salida] = $this->correr();

        $this->assertSame(0, $codigo, $salida);
        $this->assertSame(0, DB::table('documentos')->whereNull('componente_id')->count());
    }

    public function test_qa_la_primera_corrida_con_lista_y_la_segunda_sin_lista_no_cambian(): void
    {
        $car = $this->carpeta('Otro');
        $this->documento($car);
        $this->vaciar();
        $this->correr(['--carpeta' => ["{$car->id}:{$this->basica->id}"]]);
        $d = $this->foto();

        [$codigo, $salida] = $this->correr();

        $this->assertSame(0, $codigo, $salida);
        $this->assertSame($d, $this->foto());
    }

    public function test_qa_enlace_de_carpeta_de_basica_toma_basica_y_recepcion_por_enlace(): void
    {
        $car = $this->carpeta('F');
        $d = $this->documento($car);
        Marcacion::factory()->de(Colaborador::factory()->en($this->basica)->create())->create(['documento_id' => $d->id]);
        $enlace = EnlaceCarga::factory()->hacia($car)->create();
        Recepcion::factory()->create(['dependencia_id' => $this->dep->id, 'documento_id' => null, 'enlace_carga_id' => $enlace->id, 'componente_id' => $this->calle->id]);
        $this->vaciar();

        $this->correr();

        $this->assertSame($this->basica->id, (int) DB::table('enlaces_carga')->value('componente_dueno_id'));
        $this->assertSame($this->basica->id, (int) DB::table('recepciones')->value('componente_id'));
    }

    public function test_qa_la_salida_de_un_alto_no_trae_nombres(): void
    {
        $car = $this->carpeta('Carpeta Secreta Perez');
        $d = $this->documento($car, 'Cedula de Maria Perez');
        Marcacion::factory()->de(Colaborador::factory()->en($this->basica)->create())->create(['documento_id' => $d->id]);
        Marcacion::factory()->de(Colaborador::factory()->en($this->calle)->create())->create(['documento_id' => $d->id]);
        $this->vaciar();

        [, $salida] = $this->correr(['--carpeta' => ["{$car->id}:calle"]]);

        $this->assertStringNotContainsString('Secreta', $salida);
        $this->assertStringNotContainsString('Perez', $salida);
    }

    public function test_qa_documento_ya_lleno_de_otro_componente_dentro_de_carpeta_pendiente_detiene(): void
    {
        $car = $this->carpeta('A');
        $this->documento($car, 'Pendiente');
        $ya = $this->documento($car, 'Ya de Basica');
        $this->vaciar();
        DB::table('documentos')->where('id', $ya->id)->update(['componente_id' => $this->basica->id]);
        $antes = $this->foto();

        [$codigo, $salida] = $this->correr();

        $this->assertSame(1, $codigo, $salida);
        $this->assertStringContainsString('documentos de otro componente que su carpeta', $salida);
        $this->assertSame($antes, $this->foto());
    }

    public function test_qa_evidencia_ya_llena_en_otro_componente_que_su_registro_detiene(): void
    {
        $car = $this->carpeta('A');
        $ya = $this->documento($car, 'Ya');
        Marcacion::factory()->de(Colaborador::factory()->en($this->basica)->create())->create(['documento_id' => $ya->id]);
        $this->vaciar();
        DB::table('documentos')->where('id', $ya->id)->update(['componente_id' => $this->calle->id]);
        DB::table('carpetas')->where('id', $car->id)->update(['componente_id' => $this->calle->id]);
        $this->carpeta('Otra');
        DB::table('carpetas')->where('nombre', 'Otra')->update(['componente_id' => null]);
        $antes = $this->foto();

        [$codigo, $salida] = $this->correr();

        $this->assertSame(1, $codigo, $salida);
        $this->assertStringContainsString('evidencias de marcaciones', $salida);
        $this->assertSame($antes, $this->foto());
    }

    public function test_qa_auditoria_vieja_de_una_dependencia_sin_nada_pendiente_se_llena_con_su_dueno(): void
    {
        // Plan D7: la auditoria vieja de una dependencia con un unico dueño se marca aunque lo demas ya este lleno.
        $this->carpeta('A');
        DB::table('auditorias')->insert(['dependencia_id' => $this->dep->id, 'accion' => 'documento.creado', 'created_at' => now(), 'updated_at' => now()]);

        [$codigo, $salida] = $this->correr();

        $this->assertSame(0, $codigo, $salida);
        $this->assertSame(0, DB::table('auditorias')->whereNull('componente_id')->where('dependencia_id', $this->dep->id)->count());
        $this->assertSame($this->calle->id, (int) DB::table('auditorias')->where('accion', 'documento.creado')->value('componente_id'));

        [, $segunda] = $this->correr();
        $this->assertStringContainsString('cero cambios', $segunda);
    }

    public function test_qa_auditoria_vieja_sin_dueno_unico_no_bloquea_ni_se_toca(): void
    {
        $otra = Dependencia::factory()->create();
        DB::table('auditorias')->insert(['dependencia_id' => $otra->id, 'accion' => 'documento.creado', 'created_at' => now(), 'updated_at' => now()]);

        [$codigo, $salida] = $this->correr();

        $this->assertSame(0, $codigo, $salida);
        $this->assertSame(1, DB::table('auditorias')->whereNull('componente_id')->where('dependencia_id', $otra->id)->count());
    }
}
