<?php

namespace Tests\Feature\DocumentosPorComponente;

use App\Models\Carpeta;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Documento;
use App\Models\EnlaceCarga;
use App\Models\GrupoCustodia;
use App\Models\Recepcion;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * DOC-37 (CLI-19, CA-26): la migración que solo agrega se repite y se revierte sin perder datos,
 * y se niega a revertirse si otro componente ya usó Documentos. Con datos y cambios de tabla:
 * DatabaseMigrations, no RefreshDatabase (en SQLite, cambiar una tabla la recrea).
 */
class MigracionTest extends TestCase
{
    use DatabaseMigrations;

    private const COLUMNAS = [
        'carpetas' => 'componente_id',
        'documentos' => 'componente_id',
        'grupos_custodia' => 'componente_id',
        'recepciones' => 'componente_id',
        'enlaces_carga' => 'componente_dueno_id',
    ];

    /**
     * Igual que el de DatabaseMigrations, sin el `migrate:rollback` del final: estas pruebas dejan la base
     * en un estado que no se puede devolver a propósito (y en SQLite hay migraciones viejas que no se revierten).
     * La siguiente prueba la rehace con migrate:fresh.
     */
    public function runDatabaseMigrations(): void
    {
        $this->refreshTestDatabase();

        $this->beforeApplicationDestroyed(fn () => RefreshDatabaseState::$migrated = false);
    }

    private Dependencia $dependencia;

    private Componente $calle;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dependencia = Dependencia::factory()->create();
        $this->calle = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle']);
    }

    private function migracion(): Migration
    {
        return require base_path('database/migrations/2026_12_17_000001_componente_en_documentos.php');
    }

    /** Datos de las cinco tablas, todos de Calle. */
    private function datos(): void
    {
        $carpeta = Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Informes']);
        $documento = Documento::factory()->en($carpeta)->create(['nombre' => 'Acta 1']);
        $enlace = EnlaceCarga::factory()->hacia($carpeta)->create();
        Recepcion::factory()->de($documento)->delEnlace($enlace)->create();
        GrupoCustodia::create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Responsables']);
    }

    /** @return array<string, int> */
    private function conteos(): array
    {
        return collect(array_keys(self::COLUMNAS))->mapWithKeys(fn (string $t) => [$t => DB::table($t)->count()])->all();
    }

    public function test_doc37_ca26_cada_migracion_se_revierte_sin_perder_datos(): void
    {
        $this->datos();
        $antes = $this->conteos();

        foreach (self::COLUMNAS as $tabla => $columna) {
            $this->assertTrue(Schema::hasColumn($tabla, $columna), "{$tabla} debería tener {$columna}.");
        }

        $migracion = $this->migracion();
        $migracion->down();

        foreach (self::COLUMNAS as $tabla => $columna) {
            $this->assertFalse(Schema::hasColumn($tabla, $columna), "{$tabla} no debería tener {$columna}.");
        }
        $this->assertSame($antes, $this->conteos());
        $this->assertSame('Acta 1', DB::table('documentos')->value('nombre'));
        $this->assertTrue(Schema::hasIndex('grupos_custodia', 'grupos_custodia_dependencia_id_nombre_unique'));
        // 'enlaces_carga.componente_id' (la cédula de quien envía) no se toca.
        $this->assertTrue(Schema::hasColumn('enlaces_carga', 'componente_id'));

        // Se puede repetir: sube, y sube otra vez sin fallar (cada paso solo si falta).
        $migracion->up();
        $migracion->up();

        foreach (self::COLUMNAS as $tabla => $columna) {
            $this->assertTrue(Schema::hasColumn($tabla, $columna));
        }
        $this->assertSame($antes, $this->conteos());
        $this->assertTrue(Schema::hasIndex('grupos_custodia', 'grupos_custodia_dependencia_id_componente_id_nombre_unique'));
        $this->assertFalse(Schema::hasIndex('grupos_custodia', 'grupos_custodia_dependencia_id_nombre_unique'));
    }

    public function test_doc37_ca26_la_primera_migracion_se_niega_si_otro_componente_ya_usa_documentos(): void
    {
        $this->datos();
        Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Básica', 'slug' => 'basica']);

        try {
            $this->migracion()->down();
            $this->fail('Debió negarse: hay dos componentes con Documentos.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('más de un componente con Documentos', $e->getMessage());
        }

        foreach (self::COLUMNAS as $tabla => $columna) {
            $this->assertTrue(Schema::hasColumn($tabla, $columna), "{$tabla} conserva {$columna}.");
        }
    }

    public function test_doc37_ca26_se_niega_si_hay_algo_de_un_componente_que_no_tiene_documentos(): void
    {
        $basica = Componente::factory()->sinModulos()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Básica', 'slug' => 'basica']);

        // Lo que hizo el sistema en un componente sin Documentos (su carpeta de Turnos) se puede perder: el comando lo reconstruye.
        Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id, 'componente_id' => $basica->id, 'creado_por' => null]);
        $this->migracion()->down();
        $this->migracion()->up();

        $casos = [
            'carpetas hechas por una persona' => fn () => Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id, 'componente_id' => $basica->id, 'creado_por' => User::factory()->create()->id]),
            'documentos en la raíz' => fn () => Documento::factory()->create(['dependencia_id' => $this->dependencia->id, 'componente_id' => $basica->id]),
            'enlaces de carga' => fn () => EnlaceCarga::factory()->create(['dependencia_id' => $this->dependencia->id, 'componente_dueno_id' => $basica->id]),
            'recepciones' => fn () => Recepcion::factory()->create(['dependencia_id' => $this->dependencia->id, 'componente_id' => $basica->id, 'documento_id' => null]),
            'grupos de custodia' => fn () => GrupoCustodia::create(['dependencia_id' => $this->dependencia->id, 'componente_id' => $basica->id, 'nombre' => 'Los de Básica']),
        ];

        foreach ($casos as $que => $crear) {
            $registro = $crear();

            try {
                $this->migracion()->down();
                $this->fail("Debió negarse por {$que}.");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString($que, $e->getMessage());
            }

            DB::table($registro->getTable())->where('id', $registro->id)->delete();
        }

        // Sin nada ajeno, se revierte.
        $this->migracion()->down();
        $this->assertFalse(Schema::hasColumn('documentos', 'componente_id'));
    }

    public function test_doc37_ca26_el_nombre_de_un_grupo_se_repite_entre_componentes_pero_no_dentro_de_uno(): void
    {
        $otro = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Vigilancia', 'slug' => 'vigilancia']);
        $nuevo = fn (Componente $c) => GrupoCustodia::create(['dependencia_id' => $this->dependencia->id, 'componente_id' => $c->id, 'nombre' => 'Responsables de Seguridad CCTV']);

        $nuevo($this->calle);
        $nuevo($otro);
        $this->assertSame(2, GrupoCustodia::withoutGlobalScopes()->count());

        $this->expectException(QueryException::class);
        $nuevo($this->calle);
    }
}
