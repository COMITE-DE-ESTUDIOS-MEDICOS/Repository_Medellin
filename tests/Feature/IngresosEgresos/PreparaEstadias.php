<?php

namespace Tests\Feature\IngresosEgresos;

use App\Enums\RolDependencia;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Sede;
use App\Models\User;
use App\Models\UsuarioHc;
use App\Services\ContextoDependencia;
use App\Services\RegistroEstadias;
use Carbon\Carbon;
use Closure;
use Illuminate\Validation\ValidationException;

/**
 * Lo común de las pruebas de RegistroEstadias (DOC-27, IYE-04): Básica y Estabilización de una
 * dependencia, una sede en Básica, una persona de Básica y el reloj fijo al 10/12/2026 3:00 p. m.
 */
trait PreparaEstadias
{
    protected Dependencia $dependencia;

    protected Componente $basica;

    protected Componente $estabilizacion;

    protected Sede $sede;

    protected UsuarioHc $persona;

    protected User $edicion;

    protected function prepararEstadias(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-10 15:00', 'America/Bogota'));

        $this->dependencia = Dependencia::factory()->create();
        $this->basica = $this->componente('Básica', 'basica');
        $this->estabilizacion = $this->componente('Estabilización', 'estabilizacion');
        $this->sede = Sede::factory()->en($this->basica)->create(['nombre' => 'San Cristóbal']);
        $this->persona = UsuarioHc::factory()->en($this->basica)->create();
        $this->edicion = $this->como($this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->basica));
    }

    private function componente(string $nombre, string $slug): Componente
    {
        return Componente::factory()->create([
            'dependencia_id' => $this->dependencia->id, 'nombre' => $nombre, 'slug' => $slug,
            'modulos' => ['usuarios_hc', 'ingresos_egresos'],
        ]);
    }

    /** Inicia sesión y fija dependencia y componente a mano, como el middleware. */
    protected function como(User $usuario, ?Componente $componente = null): User
    {
        $componente ??= $this->basica;
        $contexto = app(ContextoDependencia::class);
        $contexto->establecer($this->dependencia);
        $contexto->establecerComponente($componente);
        $this->actingAs($usuario);

        return $usuario;
    }

    /** Crea datos de prueba en otro componente: el guardado de un registro exige estar parado en el suyo. */
    protected function dentroDe(Componente $componente, Closure $crear): mixed
    {
        $contexto = app(ContextoDependencia::class);
        $anterior = $contexto->componente();
        $contexto->establecerComponente($componente);

        try {
            return $crear();
        } finally {
            $contexto->establecerComponente($anterior);
        }
    }

    protected function servicio(): RegistroEstadias
    {
        return app(RegistroEstadias::class);
    }

    /** Ingreso válido a las 10:00 del 9/12; $cambios pisa lo que se quiera. */
    protected function datosIngreso(array $cambios = []): array
    {
        return $cambios + [
            'usuario_hc_id' => $this->persona->id,
            'sede_id' => $this->sede->id,
            'ingreso_en' => '2026-12-09T10:00',
            'procedencia' => 'estabilizacion',
        ];
    }

    protected function ingresar(array $cambios = []): array
    {
        return $this->servicio()->registrarIngreso($this->datosIngreso($cambios));
    }

    /** Comprueba que la acción se rechace con ese mensaje en ese campo. */
    protected function assertRechazo(Closure $accion, string $campo, string $fragmento): void
    {
        try {
            $accion();
        } catch (ValidationException $e) {
            $this->assertStringContainsString($fragmento, $e->errors()[$campo][0] ?? '', 'Campo '.$campo.': '.json_encode($e->errors()));

            return;
        }

        $this->fail("Se esperaba el rechazo «{$fragmento}».");
    }
}
