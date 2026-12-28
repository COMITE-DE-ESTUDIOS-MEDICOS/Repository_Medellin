<?php

namespace Tests\Feature\Compatibilidad;

use App\Enums\RolDependencia;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\UsuarioHc;
use Illuminate\Support\Facades\DB;

/** DOC-39 (CA-10): dos personas guardan a la vez la ficha del mismo documento. */
class FichaRepetidaSimultaneaTest extends DosProcesosTestCase
{
    public function test_ca10_ficha_repetida_a_la_vez_da_el_mensaje(): void
    {
        $dependencia = Dependencia::factory()->create();
        $componente = Componente::factory()->create(['dependencia_id' => $dependencia->id, 'modulos' => ['usuarios_hc']]);
        $editor = $this->usuarioCon(RolDependencia::Edicion, $dependencia, $componente);

        // La primera ficha está guardada sin confirmar: la segunda pasa la validación y choca con el índice único.
        DB::beginTransaction();
        UsuarioHc::factory()->create([
            'dependencia_id' => $dependencia->id, 'componente_registro_id' => $componente->id,
            'tipo_documento' => 'CC', 'numero_documento' => '5555', 'numero_ficha' => null,
            'primer_nombre' => 'Rosa', 'segundo_nombre' => null, 'primer_apellido' => 'Díaz', 'segundo_apellido' => null,
        ]);

        $esperaba = $this->lanzar(<<<PHP
            auth()->setUser(App\Models\User::find({$editor->id}));
            \$respuesta = app(Illuminate\Contracts\Http\Kernel::class)->handle(Illuminate\Http\Request::create(
                route('usuarios-hc.store'), 'POST',
                ['tipo_documento' => 'CC', 'numero_documento' => '5555', 'primer_nombre' => 'Ana', 'primer_apellido' => 'Gómez'],
            ));
            return \$respuesta->getStatusCode().' '.session('errors')?->first('numero_documento');
        PHP);
        DB::commit();

        $this->assertTrue($esperaba, 'La segunda ficha no llegó a chocar con la primera.');
        $this->assertSame('302 Ya existe una ficha con ese documento: Rosa Díaz', $this->resultado());
        $this->assertSame(1, UsuarioHc::withoutGlobalScopes()->where('documento_normalizado', '5555')->count());
    }
}
