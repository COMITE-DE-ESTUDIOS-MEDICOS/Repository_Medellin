<?php

namespace Tests\Feature;

use App\Enums\RolDependencia;
use App\Models\CaracterizacionUsuarioHc;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Marcacion;
use App\Models\Nodo;
use App\Models\User;
use App\Models\UsuarioHc;
use App\Services\ContextoDependencia;
use App\Services\FichasUsuariosHc;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** DOC-39 (CA-31): los números «sin signo» de MySQL se validan igual en PostgreSQL. */
class NumerosSinSignoTest extends TestCase
{
    use RefreshDatabase;

    public function test_ca31_los_numeros_sin_signo_se_validan_igual_en_postgresql(): void
    {
        $dependencia = Dependencia::factory()->create();
        $basica = Componente::factory()->create(['dependencia_id' => $dependencia->id, 'nombre' => 'Básica', 'slug' => 'basica', 'modulos' => ['usuarios_hc']]);
        $editor = $this->usuarioCon(RolDependencia::Edicion, $dependencia, $basica);
        $ficha = UsuarioHc::factory()->en($basica)->create();
        // Las otras columnas pequeñas también llegan a 65 535 (antes de fijar el componente).
        $nodo = Nodo::factory()->create(['orden' => 65535]);
        $this->assertSame(65535, $nodo->fresh()->orden);
        $marcacion = Marcacion::factory()->create(['minutos_tarde' => 65535]);
        $this->assertSame(65535, $marcacion->fresh()->minutos_tarde);

        $contexto = app(ContextoDependencia::class);
        $contexto->establecer($dependencia);
        $contexto->establecerComponente($basica);
        $this->actingAs($editor);

        $guardar = fn (array $datos) => app(FichasUsuariosHc::class)->guardarCaracterizacion($ficha->fresh(), $datos, $ficha->fresh()->revision, null);

        // Lo que se rechaza hoy: negativos, decimales, notación y lo que pasa de 65 535, con el mismo mensaje.
        foreach (['-1', '1.5', '1e3', '65536', '99999', -3] as $malo) {
            try {
                $guardar(['calle_anios' => $malo]);
                $this->fail('Debía rechazar: '.var_export($malo, true));
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('calle_anios', $e->errors());
                $this->assertNotEmpty($e->errors()['calle_anios'][0]);
            }
        }

        // Lo que se acepta hoy: hasta 65 535, sin error 500.
        $guardar(['calle_anios' => '65535', 'calle_meses' => '65535', 'calle_semanas' => '40000']);
        $car = CaracterizacionUsuarioHc::where('usuario_hc_id', $ficha->id)->first();
        $this->assertSame(65535, $car->calle_anios);
        $this->assertSame(40000, $car->calle_semanas);

        // La base también frena los negativos (en SQLite no existe ese tipo).
        if (DB::getDriverName() !== 'sqlite') {
            try {
                DB::transaction(fn () => DB::table('usuario_hc_caracterizaciones')->where('usuario_hc_id', $ficha->id)->update(['calle_meses' => -1]));
                $this->fail('La base aceptó un negativo en una columna sin signo.');
            } catch (QueryException) {
                $this->assertSame(65535, $car->fresh()->calle_meses);
            }
        }
    }
}
