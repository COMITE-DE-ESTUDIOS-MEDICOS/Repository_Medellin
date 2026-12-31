<?php

namespace Tests\Feature\Compatibilidad;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Models\Auditoria;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * QA DOC-39 (CMP-07, CA-03): variantes de dos altas a la vez, con dos procesos. Se audita una sola
 * vez, no queda nada a medias y no se pisa el rol que dio la primera persona.
 */
class QaAltaSimultaneaVariantesTest extends DosProcesosTestCase
{
    public static function casos(): array
    {
        return [
            // cuenta previa, la primera es de la misma dependencia, correo, respuesta, dependencias
            'otra dependencia, con el mismo correo' => [false, false, 'ana@correo.test', '302 ', 2],
            'misma dependencia, persona nueva' => [false, true, null, '302 Esa persona ya tiene acceso aquí; edítala desde la lista.', 1],
            'misma dependencia, cuenta que ya existía' => [true, true, null, '302 Esa persona ya tiene acceso aquí; edítala desde la lista.', 2],
        ];
    }

    #[DataProvider('casos')]
    public function test_ca03_variantes_de_alta_a_la_vez(bool $existia, bool $misma, ?string $correo, string $respuesta, int $dependencias): void
    {
        $una = Dependencia::factory()->create();
        $otra = Dependencia::factory()->create();
        $componente = Componente::factory()->create(['dependencia_id' => $una->id]);
        $componenteDeOtra = Componente::factory()->create(['dependencia_id' => $otra->id]);
        $administra = $this->usuarioCon(RolDependencia::Administracion, $una, $componente);

        $nueva = fn () => User::factory()->create(['documento' => '1017000999', 'email' => $correo]);
        if ($existia) {
            $nueva()->dependencias()->attach($otra->id, ['rol' => RolDependencia::Edicion->value, 'componente_id' => $componenteDeOtra->id]);
        }

        DB::beginTransaction();
        $persona = $existia ? User::where('documento', '1017000999')->sole() : $nueva();
        $persona->dependencias()->attach($misma ? $una->id : $otra->id, [
            'rol' => RolDependencia::Lectura->value, 'componente_id' => $misma ? $componente->id : $componenteDeOtra->id,
        ]);

        $rol = RolDependencia::Edicion->value;
        $email = var_export((string) $correo, true);
        $esperaba = $this->lanzar(<<<PHP
            auth()->setUser(App\Models\User::find({$administra->id}));
            \$respuesta = app(Illuminate\Contracts\Http\Kernel::class)->handle(Illuminate\Http\Request::create(
                route('admin.usuarios.store'), 'POST',
                ['name' => 'Ana', 'documento' => '1017000999', 'email' => {$email}, 'rol' => '{$rol}', 'componente_id' => {$componente->id}, 'activo' => 1],
            ));
            return \$respuesta->getStatusCode().' '.(session('errors')?->first() ?? '');
        PHP);
        DB::commit();

        $this->assertTrue($esperaba, 'El segundo alta no llegó a chocar con el primero.');
        $this->assertSame(trim($respuesta), trim($this->resultado()));

        $persona = User::where('documento', '1017000999')->sole();
        $this->assertSame($dependencias, $persona->dependencias()->count());
        $this->assertSame($misma ? RolDependencia::Lectura : RolDependencia::Edicion, $persona->rolEn($una->id));
        $this->assertSame($misma ? 0 : 1, Auditoria::withoutGlobalScopes()->where('accion', AccionAuditoria::UsuarioCreado)->count());
    }
}
