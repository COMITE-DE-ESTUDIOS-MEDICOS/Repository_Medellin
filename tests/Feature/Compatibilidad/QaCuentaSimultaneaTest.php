<?php

namespace Tests\Feature\Compatibilidad;

use App\Enums\RolDependencia;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * QA DOC-39 (CMP-07, CA-03): dos administradores de dependencias distintas dan acceso a la vez a
 * la misma persona, que aún no tiene cuenta. El segundo no puede recibir un error del servidor.
 */
class QaCuentaSimultaneaTest extends DosProcesosTestCase
{
    public function test_ca03_dos_dependencias_dan_acceso_a_la_vez_a_la_misma_persona_nueva(): void
    {
        $una = Dependencia::factory()->create();
        $otra = Dependencia::factory()->create();
        $componente = Componente::factory()->create(['dependencia_id' => $una->id]);
        $componenteDeOtra = Componente::factory()->create(['dependencia_id' => $otra->id]);
        $administra = $this->usuarioCon(RolDependencia::Administracion, $una, $componente);

        // La otra dependencia la está creando: guardada sin confirmar.
        DB::beginTransaction();
        $persona = User::factory()->create(['documento' => '1017000999', 'email' => null]);
        $persona->dependencias()->attach($otra->id, ['rol' => RolDependencia::Edicion->value, 'componente_id' => $componenteDeOtra->id]);

        $rol = RolDependencia::Edicion->value;
        $esperaba = $this->lanzar(<<<PHP
            auth()->setUser(App\Models\User::find({$administra->id}));
            \$respuesta = app(Illuminate\Contracts\Http\Kernel::class)->handle(Illuminate\Http\Request::create(
                route('admin.usuarios.store'), 'POST',
                ['name' => 'Ana', 'documento' => '1017000999', 'rol' => '{$rol}', 'componente_id' => {$componente->id}, 'activo' => 1],
            ));
            return \$respuesta->getStatusCode().' '.(\$respuesta->exception ? get_class(\$respuesta->exception) : '')
                .' '.(session('errors')?->first() ?? '');
        PHP);
        DB::commit();

        $this->assertTrue($esperaba, 'El segundo alta no llegó a chocar con el primero.');
        $this->assertSame('302', trim($this->resultado()));
        $this->assertSame(2, User::where('documento', '1017000999')->sole()->dependencias()->count());
    }
}
