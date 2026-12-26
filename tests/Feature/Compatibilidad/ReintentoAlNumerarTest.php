<?php

namespace Tests\Feature\Compatibilidad;

use App\Enums\RolDependencia;
use App\Http\Controllers\Admin\Turnos\CargaMasivaCasosController as Carga;
use App\Models\Auditoria;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\DocumentoVersion;
use App\Support\Xlsx;
use Exception;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * DOC-39 (CA-09): al repetir la transacción por un bloqueo mutuo no quedan casos duplicados ni
 * archivos sueltos. Sin RefreshDatabase: dentro de su transacción Laravel no reintenta.
 */
class ReintentoAlNumerarTest extends TestCase
{
    private Dependencia $dependencia;

    private Componente $componente;

    /** Cuántos intentos quedan por hacer fallar. */
    private int $fallos = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Artisan::call('migrate:fresh', ['--force' => true]);
        RefreshDatabaseState::$migrated = false;
        Storage::fake(config('repositorio.disco'));
        // Dentro del plazo de la carga masiva.
        Carbon::setTestNow('2026-11-17 14:00:00');

        $this->dependencia = Dependencia::factory()->create();
        $this->componente = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Calle']);

        // La auditoría es lo último de la transacción: ya hay archivos guardados.
        Auditoria::creating(function () {
            if ($this->fallos > 0) {
                $this->fallos--;
                throw new Exception('Deadlock found when trying to get lock');
            }
        });
    }

    public function test_ca09_un_reintento_al_numerar_no_duplica_ni_deja_archivos_sueltos(): void
    {
        foreach ($this->altas() as $nombre => $alta) {
            $antes = DocumentoVersion::count();
            $this->fallos = 1;

            $alta()->assertSessionHasNoErrors()->assertRedirect();

            $this->assertSame(0, $this->fallos, $nombre);
            $this->assertGreaterThan($antes, DocumentoVersion::count(), $nombre);
            $this->assertArchivosIgualQueLasVersiones($nombre);
        }

        $this->assertDatabaseCount('derivaciones', 2);
        $this->assertDatabaseCount('casos_cctv', 1);
    }

    public function test_ca09_si_los_tres_intentos_fallan_no_queda_caso_ni_archivo(): void
    {
        foreach ($this->altas() as $nombre => $alta) {
            $this->fallos = 3;

            $alta()->assertServerError();

            $this->assertSame(0, $this->fallos, $nombre);
            $this->assertArchivosIgualQueLasVersiones($nombre);
        }

        $this->assertDatabaseCount('derivaciones', 0);
        $this->assertDatabaseCount('casos_cctv', 0);
        $this->assertDatabaseCount('documento_versiones', 0);
    }

    private function assertArchivosIgualQueLasVersiones(string $nombre): void
    {
        $this->assertEqualsCanonicalizing(
            DocumentoVersion::pluck('ruta')->all(),
            Storage::disk(config('repositorio.disco'))->allFiles(),
            $nombre,
        );
    }

    /** Los tres controladores que numeran, cada uno guardando archivos. */
    private function altas(): array
    {
        $persona = Colaborador::factory()->en($this->componente)->create();
        $usuario = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->componente);
        $usuario->dependencias()->updateExistingPivot($this->dependencia->id, ['responsable_cctv' => true]);
        $usuario->unsetRelation('dependencias');

        return [
            'derivación' => fn () => $this->actingAs($usuario)->post(route('admin.turnos.derivaciones.store'), [
                'clave_formulario' => (string) Str::uuid(), 'componente_id' => $this->componente->id,
                'descripcion' => 'Traslado.', 'remitente' => 'alcaldia', 'ubicacion' => 'Cra. 65', 'comuna' => 5,
                'soporte' => $this->archivoJpg(),
            ]),
            'CCTV' => fn () => $this->actingAs($usuario)->post(route('admin.turnos.cctv.store'), [
                'clave_formulario' => (string) Str::uuid(), 'entidad' => 'policia',
                'requerido_at' => now()->subHour()->format('Y-m-d\TH:i'), 'cedula_asignado' => $persona->documento,
                'descripcion' => 'Persona sospechosa.', 'ubicacion' => 'Cra. 65', 'comuna' => 5,
                'soporte' => $this->archivoJpg(),
            ]),
            'carga masiva' => fn () => $this->actingAs($usuario)->post(route('admin.turnos.derivaciones.carga.importar'), [
                'archivo' => $this->excel($persona),
            ]),
        ];
    }

    private function excel(Colaborador $persona): UploadedFile
    {
        $imagen = ['imagen' => base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='), 'ancho' => 10, 'alto' => 10];
        $ruta = Xlsx::guardar(tempnam(sys_get_temp_dir(), 'casos'), 'Casos', Carga::ENCABEZADOS, [[
            'Calle', 'Habitante de calle requiere traslado.', 'alcaldia', null, 5, 'Parque de Castilla',
            '13/11/2026 14:30', '13/11/2026 16:00', null, $persona->documento, 'Se trasladó a la persona al centro día.', 'Sí', null, null,
            null, $imagen, $imagen, $imagen,
        ]]);

        return new UploadedFile($ruta, 'casos.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }
}
