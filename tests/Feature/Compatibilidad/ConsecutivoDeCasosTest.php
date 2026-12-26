<?php

namespace Tests\Feature\Compatibilidad;

use App\Enums\RolDependencia;
use App\Http\Controllers\Admin\Turnos\CargaMasivaCasosController as Carga;
use App\Models\CasoCctv;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Derivacion;
use App\Models\Nodo;
use App\Models\User;
use App\Support\Xlsx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** DOC-39 (CA-09, CA-34): los códigos DC-… y CCTV-… siguen sin repetirse en cualquier motor (RN-29). */
class ConsecutivoDeCasosTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    private Componente $conNodos;

    private Componente $sinNodos;

    private Nodo $nodo;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('repositorio.disco'));
        // Dentro del plazo de la carga masiva (casos_carga_masiva.abierta_hasta).
        Carbon::setTestNow('2026-11-17 14:00:00');

        $this->dependencia = Dependencia::factory()->create();
        $this->conNodos = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $this->sinNodos = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Móvil', 'slug' => 'movil']);
        $this->nodo = Nodo::factory()->create(['componente_id' => $this->conNodos->id, 'nombre' => 'Nodo 2']);

        // Otra dependencia con números más altos: no cambia los códigos de la primera.
        // Antes de abrir sesión: con una abierta, el modelo exige que sea del componente del usuario.
        $otro = Componente::factory()->create();
        Derivacion::withoutGlobalScopes()->create([
            'dependencia_id' => $otro->dependencia_id, 'componente_id' => $otro->id, 'numero' => 40,
            'remitente' => 'alcaldia', 'entidad' => 'Alcaldía', 'descripcion' => 'Caso ajeno.', 'ubicacion' => 'Lejos',
            'estado' => Derivacion::SOLUCIONADA, 'fecha_requerimiento' => '2026-11-15', 'hora_requerimiento' => '09:00',
        ]);
        CasoCctv::factory()->de($otro)->create(['numero' => 40]);
    }

    public function test_ca09_los_codigos_de_los_casos_siguen_sin_repetirse(): void
    {
        $persona = $this->persona($this->conNodos, $this->nodo);
        $usuario = $this->responsable($this->conNodos);

        // Código siguiente.
        $this->derivar($usuario, $this->conNodos)->assertSessionHas('caso.creado.codigo', 'DC-001');
        $this->derivar($usuario, $this->conNodos)->assertSessionHas('caso.creado.codigo', 'DC-002');
        $this->registrar($usuario, $persona, $this->nodo)->assertSessionHas('caso.creado.codigo', 'CCTV-001');
        $this->registrar($usuario, $persona, $this->nodo)->assertSessionHas('caso.creado.codigo', 'CCTV-002');

        // El anterior eliminado (derivación) o anulado (CCTV) no se reutiliza.
        Derivacion::withoutGlobalScopes()->where('numero', 2)->firstOrFail()->delete();
        CasoCctv::withoutGlobalScopes()->where('numero', 2)->update(['estado' => CasoCctv::ANULADO]);
        $this->derivar($usuario, $this->conNodos)->assertSessionHas('caso.creado.codigo', 'DC-003');
        $this->registrar($usuario, $persona, $this->nodo)->assertSessionHas('caso.creado.codigo', 'CCTV-003');

        $numeros = fn (string $modelo) => $modelo::withoutGlobalScopes()->where('dependencia_id', $this->dependencia->id)->orderBy('numero')->pluck('numero')->all();
        $this->assertSame([1, 2, 3], $numeros(Derivacion::class));
        $this->assertSame([1, 2, 3], $numeros(CasoCctv::class));
    }

    public function test_ca34_el_consecutivo_ignora_los_casos_sin_numero(): void
    {
        // Derivación: casos viejos sin número (con y sin nodo) y otro con el 7.
        $this->derivacionVieja(null, $this->conNodos, $this->nodo);
        $this->derivacionVieja(null, $this->sinNodos);
        $this->derivacionVieja(7, $this->conNodos, $this->nodo);
        // En Seguridad CCTV el número es obligatorio en la base: solo existe el del 7.
        // Se crea antes de abrir sesión: con una abierta, el modelo exige que sea de su componente.
        CasoCctv::factory()->de($this->conNodos)->create(['numero' => 7, 'nodo_id' => $this->nodo->id]);
        $persona = $this->persona($this->conNodos, $this->nodo);
        $otra = $this->persona($this->sinNodos);

        $conNodo = $this->responsable($this->conNodos);
        $sinNodo = $this->responsable($this->sinNodos);
        $this->derivar($conNodo, $this->conNodos)->assertSessionHas('caso.creado.codigo', 'DC-008');
        $this->derivar($sinNodo, $this->sinNodos)->assertSessionHas('caso.creado.codigo', 'DC-009');

        // Seguridad CCTV.
        $this->registrar($conNodo, $persona, $this->nodo)->assertSessionHas('caso.creado.codigo', 'CCTV-008');
        $this->registrar($sinNodo, $otra)->assertSessionHas('caso.creado.codigo', 'CCTV-009');

        // Carga masiva: con nodo y sin él, cada componente con su coordinación.
        $this->cargar($this->conNodos, $persona, 'Nodo 2')->assertSessionHas('exito', 'Se cargó 1 caso: DC-010.');
        $this->cargar($this->sinNodos, $otra, null)->assertSessionHas('exito', 'Se cargó 1 caso: DC-011.');
    }

    private function cargar(Componente $componente, Colaborador $persona, ?string $nodo)
    {
        return $this->actingAs($this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $componente))
            ->post(route('admin.turnos.derivaciones.carga.importar'), ['archivo' => $this->excel([[
                $componente->nombre, 'Habitante de calle requiere traslado.', 'alcaldia', null, 5, 'Parque de Castilla',
                '13/11/2026 14:30', '13/11/2026 16:00', $nodo, $persona->documento, 'Se trasladó a la persona al centro día.', 'Sí', null, null,
            ]])]);
    }

    private function persona(Componente $componente, ?Nodo $nodo = null): Colaborador
    {
        return Colaborador::factory()->en($componente, $nodo)->create();
    }

    private function responsable(Componente $componente): User
    {
        $usuario = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $componente);
        $usuario->dependencias()->updateExistingPivot($this->dependencia->id, ['responsable_cctv' => true]);

        return $usuario->unsetRelation('dependencias');
    }

    private function derivar(User $usuario, Componente $componente)
    {
        return $this->actingAs($usuario)->post(route('admin.turnos.derivaciones.store'), [
            'clave_formulario' => (string) Str::uuid(), 'componente_id' => $componente->id,
            'descripcion' => 'Habitante de calle requiere traslado.', 'remitente' => 'alcaldia',
            'ubicacion' => 'Cra. 65 #97-121 '.Str::random(4), 'comuna' => 5,
        ]);
    }

    private function registrar(User $usuario, Colaborador $persona, ?Nodo $nodo = null)
    {
        return $this->actingAs($usuario)->post(route('admin.turnos.cctv.store'), [
            'clave_formulario' => (string) Str::uuid(), 'entidad' => 'policia',
            'requerido_at' => now()->subHour()->format('Y-m-d\TH:i'), 'cedula_asignado' => $persona->documento,
            'nodo_id' => $nodo?->id, 'descripcion' => 'Persona sospechosa frente al CAI.',
            'ubicacion' => 'Cra. 65 #97-121', 'comuna' => 5,
        ]);
    }

    private function derivacionVieja(?int $numero, Componente $componente, ?Nodo $nodo = null): void
    {
        Derivacion::withoutGlobalScopes()->create([
            'dependencia_id' => $this->dependencia->id, 'componente_id' => $componente->id, 'nodo_id' => $nodo?->id,
            'numero' => $numero, 'remitente' => 'alcaldia', 'entidad' => 'Alcaldía', 'descripcion' => 'Caso anterior.',
            'ubicacion' => 'Otra parte', 'estado' => Derivacion::SOLUCIONADA,
            'fecha_requerimiento' => '2026-11-15', 'hora_requerimiento' => '09:00', 'tiempo_respuesta_min' => 10,
        ]);
    }

    /** El Excel de la carga masiva, con las tres evidencias flotantes en cada fila (el soporte es opcional). */
    private function excel(array $filas): UploadedFile
    {
        $imagen = ['imagen' => base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='), 'ancho' => 10, 'alto' => 10];
        $filas = array_map(fn (array $fila) => array_merge($fila, [null, $imagen, $imagen, $imagen]), $filas);
        $ruta = Xlsx::guardar(tempnam(sys_get_temp_dir(), 'casos'), 'Casos', Carga::ENCABEZADOS, $filas);

        return new UploadedFile($ruta, 'casos.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }
}
