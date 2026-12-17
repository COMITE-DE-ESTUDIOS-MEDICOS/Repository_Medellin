<?php

namespace Tests\Feature;

use App\Enums\RolDependencia;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Derivacion;
use App\Models\UsuarioHc;
use App\Notifications\CasoAtendido;
use App\Notifications\DerivacionPendiente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** DOC-39 (CA-07, CA-10, CA-30): consultas y errores que PostgreSQL rechaza y MySQL dejaba pasar. */
class ConsultasEnPostgresqlTest extends TestCase
{
    use RefreshDatabase;

    public function test_ca30_atender_retira_los_avisos_del_caso_en_postgresql(): void
    {
        $dependencia = Dependencia::factory()->create();
        $a = $this->usuarioCon(RolDependencia::Edicion, $dependencia);
        $b = $this->usuarioCon(RolDependencia::Coordinacion, $dependencia);

        $aviso = fn ($usuario, string $tipo, int $caso) => DB::table('notifications')->insert([
            'id' => (string) Str::uuid(), 'type' => $tipo, 'notifiable_type' => $usuario::class, 'notifiable_id' => $usuario->id,
            'data' => json_encode(['derivacion_id' => $caso, 'mensaje' => "DC-{$caso} venció", 'url' => "/admin/turnos/derivaciones/{$caso}"]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([$a, $b] as $u) {
            $aviso($u, DerivacionPendiente::class, 12);
            $aviso($u, DerivacionPendiente::class, 1);
            $aviso($u, DerivacionPendiente::class, 123);
        }
        $aviso($a, CasoAtendido::class, 12);

        $caso = new Derivacion;
        $caso->id = 12;
        DerivacionPendiente::retirar($caso);

        // Salen los del caso 12 de todos (no los del 1 ni 123, ni otro tipo de aviso).
        foreach ([$a, $b] as $u) {
            $this->assertSame([1, 123], $u->notifications()->where('type', DerivacionPendiente::class)
                ->get()->map(fn ($n) => $n->data['derivacion_id'])->sort()->values()->all());
        }
        $this->assertSame(1, $a->notifications()->where('type', CasoAtendido::class)->count());
    }

    public function test_ca07_una_direccion_mal_escrita_da_no_encontrado(): void
    {
        $dependencia = Dependencia::factory()->create();
        Componente::factory()->create(['dependencia_id' => $dependencia->id]);
        $admin = $this->usuarioCon(RolDependencia::Administracion, $dependencia);

        $uuid = (string) Str::uuid();
        $largo = '99999999999999999999999';
        $rutas = [
            ['get', '/documentos/abc'], ['get', '/documentos/'.substr($uuid, 0, 20)], ['get', "/documentos/{$uuid}"],
            ['get', '/documentos/456/editar'], ['get', '/carpetas/xx/editar'], ['patch', '/carpetas/123/inactivar'],
            ['patch', '/notificaciones/no-es-uuid'],
            ['get', '/admin/turnos/colaboradores/abc'], ['get', '/admin/turnos/colaboradores/'.$largo],
            ['get', '/admin/turnos/derivaciones/1abc'], ['get', '/admin/turnos/derivaciones/carga-masiva'],
            ['get', '/admin/turnos/cctv/persona'], ['get', '/admin/turnos/cctv/'.$largo],
            ['get', '/ingresos-egresos/estadias/abc'], ['get', '/ingresos-egresos/estadias/'.$largo],
            ['get', '/usuarios-hc/abc'], ['get', '/usuarios-hc/'.$largo],
        ];

        foreach ($rutas as [$metodo, $url]) {
            $this->assertSame(404, $this->actingAs($admin)->{$metodo}($url)->status(), strtoupper($metodo).' '.$url);
        }
    }

    public function test_ca10_ficha_repetida_a_la_vez_da_el_mensaje(): void
    {
        $dependencia = Dependencia::factory()->create();
        $basica = Componente::factory()->create(['dependencia_id' => $dependencia->id, 'slug' => 'basica', 'modulos' => ['usuarios_hc']]);
        $editor = $this->usuarioCon(RolDependencia::Edicion, $dependencia, $basica);

        // Otra persona guarda lo mismo entre la validación y el insert: gana el índice único (23000 o 23505).
        $hecho = false;
        UsuarioHc::creating(function (UsuarioHc $f) use (&$hecho, $basica) {
            if ($f->numero_documento === '5555' && ! $hecho) {
                $hecho = true;
                DB::table('usuarios_hc')->insert([
                    'dependencia_id' => $f->dependencia_id, 'componente_registro_id' => $basica->id,
                    'tipo_documento' => 'CC', 'tipo_documento_texto' => 'Cédula de ciudadanía', 'numero_documento' => '5555',
                    'documento_normalizado' => '5555', 'primer_nombre' => 'Rosa', 'nombre_completo' => 'Rosa',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });

        $this->actingAs($editor)->post(route('usuarios-hc.store'), [
            'tipo_documento' => 'CC', 'numero_documento' => '5555', 'primer_nombre' => 'Ana', 'primer_apellido' => 'Gómez',
        ])->assertSessionHasErrors(['numero_documento' => 'Ya existe una ficha con ese documento o ese número de ficha.']);

        $this->assertTrue($hecho);
        $this->assertSame(0, UsuarioHc::where('documento_normalizado', '5555')->count());
    }
}
