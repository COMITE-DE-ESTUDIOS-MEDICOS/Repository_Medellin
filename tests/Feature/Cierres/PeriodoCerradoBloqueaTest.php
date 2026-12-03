<?php

namespace Tests\Feature\Cierres;

use App\Enums\RolDependencia;
use App\Models\Auditoria;
use App\Models\CambioEstadia;
use App\Models\CambioUsuarioHc;
use App\Models\Cierre;
use App\Models\Estadia;
use App\Models\Sede;
use App\Models\UsuarioHc;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\IngresosEgresos\PreparaEstadias;
use Tests\TestCase;

/** DOC-30 (CIE-02, plan D3): RegistroEstadias rechaza lo que toque un mes cerrado de la sede. */
class PeriodoCerradoBloqueaTest extends TestCase
{
    use PreparaEstadias, RefreshDatabase;

    private const CERRADO = 'diciembre de 2026 de San Cristóbal está cerrado. Para cambiarlo, la coordinación tiene que reabrirlo.';

    private Cierre $diciembre;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEstadias();
        Storage::fake(config('repositorio.disco'));
        Carbon::setTestNow(Carbon::parse('2027-01-10 15:00', 'America/Bogota'));
        $this->diciembre = Cierre::factory()->en($this->sede)->create();
        // Coordinación: puede usar fechas de más de un mes atrás (pasarDelMes), así el único freno es el cierre.
        $this->como($this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->basica));
    }

    private function persona(): UsuarioHc
    {
        return UsuarioHc::factory()->en($this->basica)->create();
    }

    /** Estadía de una persona nueva (o la dada) en la sede dada; egresada si trae egreso. */
    private function estadia(string $ingreso, ?string $egreso = null, ?Sede $sede = null): Estadia
    {
        $sede ??= $this->sede;
        $datos = ['usuario_hc_id' => $this->persona()->id, 'sede_id' => $sede->id, 'sede_nombre' => $sede->nombre,
            'ingreso_en' => $ingreso, 'procedencia' => 'estabilizacion', 'procedencia_texto' => 'Estabilización'];
        $fabrica = Estadia::factory()->en($this->basica);

        return $egreso
            ? $fabrica->egresada()->create($datos + ['egreso_en' => $egreso])
            : $fabrica->activa()->create($datos);
    }

    private function otraSede(string $nombre = 'Buenos Aires'): Sede
    {
        return Sede::factory()->en($this->basica)->create(['nombre' => $nombre]);
    }

    /** Rechazo por periodo cerrado, y la estadía, el historial, la auditoría y la ficha quedan como estaban. */
    private function assertCerrado(\Closure $accion, ?Estadia $estadia = null, string $mensaje = self::CERRADO): void
    {
        $antes = [Auditoria::withoutGlobalScopes()->count(), CambioEstadia::withoutGlobalScopes()->count(),
            CambioUsuarioHc::withoutGlobalScopes()->count(), Estadia::withoutGlobalScopes()->count()];
        $fila = $estadia ? Estadia::withoutGlobalScopes()->find($estadia->id)->getAttributes() : null;

        $this->assertRechazo($accion, 'periodo', 'No se guardó: '.$mensaje);

        $this->assertSame($antes, [Auditoria::withoutGlobalScopes()->count(), CambioEstadia::withoutGlobalScopes()->count(),
            CambioUsuarioHc::withoutGlobalScopes()->count(), Estadia::withoutGlobalScopes()->count()]);
        if ($estadia) {
            $this->assertSame($fila, Estadia::withoutGlobalScopes()->find($estadia->id)->getAttributes());
        }
    }

    private function egresar(Estadia $estadia, string $egreso, array $mas = []): Estadia
    {
        return $this->servicio()->registrarEgreso($estadia->id, 0, $mas + ['egreso_en' => $egreso, 'motivo_egreso' => 'evasion']);
    }

    private function corregirIngreso(Estadia $estadia, array $datos, int $revision = 0): array
    {
        return $this->servicio()->corregirIngreso($estadia->id, $revision, 'Corrección', $datos);
    }

    private function corregirEgreso(Estadia $estadia, array $datos, int $revision = 0): Estadia
    {
        return $this->servicio()->corregirEgreso($estadia->id, $revision, 'Corrección', $datos);
    }

    public function test_doc30_ca04_ingreso_y_egreso_en_un_mes_cerrado_se_rechazan_sin_guardar_nada(): void
    {
        $this->assertCerrado(fn () => $this->ingresar(['ingreso_en' => '2026-12-20T10:00']));

        $activa = $this->estadia('2026-12-20 08:00');
        $persona = UsuarioHc::withoutGlobalScopes()->find($activa->usuario_hc_id);
        $this->assertCerrado(fn () => $this->egresar($activa, '2026-12-28T10:00',
            ['motivo_egreso' => 'fallecimiento', 'fecha_fallecimiento' => '2026-12-28']), $activa);
        // Nada a medias: la ficha sigue viva (el cambio por fallecimiento se deshizo).
        $this->assertSame(UsuarioHc::VIVA, UsuarioHc::withoutGlobalScopes()->find($persona->id)->estado_vital);

        // Otra sede y otro mes no se ven afectados.
        $this->ingresar(['ingreso_en' => '2026-12-20T10:00', 'sede_id' => $this->otraSede()->id]);
        $this->egresar($activa, '2027-01-03T10:00');
        $this->assertSame(Estadia::EGRESADA, Estadia::withoutGlobalScopes()->find($activa->id)->estado);
    }

    public function test_doc30_ca05_corregir_fecha_o_sede_reabrir_y_anular_que_tocan_un_mes_cerrado_se_rechazan(): void
    {
        $fecha = $this->estadia('2026-12-05 10:00', '2026-12-10 10:00');
        $this->assertCerrado(fn () => $this->corregirIngreso($fecha, ['ingreso_en' => '2026-12-03T10:00']), $fecha);
        $this->assertCerrado(fn () => $this->corregirEgreso($fecha, ['egreso_en' => '2026-12-12T10:00']), $fecha);

        // Sede A (cerrada) -> B abierta, y C abierta -> A cerrada: rechaza si cualquiera de las dos está cerrada.
        $b = $this->otraSede();
        $this->assertCerrado(fn () => $this->corregirIngreso($fecha, ['sede_id' => $b->id]), $fecha);
        $enB = $this->estadia('2026-12-05 10:00', '2026-12-10 10:00', $b);
        $this->assertCerrado(fn () => $this->corregirIngreso($enB, ['sede_id' => $this->sede->id]), $enB);

        $reabrir = $this->estadia('2026-12-20 10:00', '2026-12-25 10:00');
        $this->assertCerrado(fn () => $this->servicio()->reabrir($reabrir->id, 0, 'Error'), $reabrir);

        $anular = $this->estadia('2026-12-20 10:00', '2026-12-25 10:00');
        $this->assertCerrado(fn () => $this->servicio()->anular($anular->id, 0, 'Error'), $anular);
        $activa = $this->estadia('2026-12-20 10:00');
        $this->assertCerrado(fn () => $this->servicio()->anular($activa->id, 0, 'Error'), $activa);

        // En un mes abierto, las mismas acciones pasan.
        $enero = $this->estadia('2027-01-02 10:00', '2027-01-05 10:00');
        $this->corregirIngreso($enero, ['ingreso_en' => '2027-01-03T10:00']);
        $this->servicio()->anular($enero->id, 1, 'Error');
        $this->assertSame(Estadia::ANULADA, Estadia::withoutGlobalScopes()->find($enero->id)->estado);
        $this->assertSame(Estadia::ACTIVA, $this->servicio()->reabrir($this->estadia('2027-01-02 10:00', '2027-01-05 10:00')->id, 0, 'Error')[0]->estado);
    }

    public function test_doc30_ca06_nadie_salta_el_bloqueo_ni_coordinacion_ni_lider_ni_superadministrador(): void
    {
        $superadmin = $this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica);
        $superadmin->forceFill(['es_superadmin' => true])->save();
        $usuarios = [
            $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->basica),
            $this->usuarioCon(RolDependencia::Administracion, $this->dependencia), // coordinador líder: sin componente, lo elige por sesión
            $superadmin,
        ];

        foreach ($usuarios as $usuario) {
            $this->como($usuario);
            $estadia = $this->estadia('2026-12-20 10:00', '2026-12-25 10:00');
            $this->assertCerrado(fn () => $this->servicio()->anular($estadia->id, 0, 'Error'), $estadia);
            $this->assertCerrado(fn () => $this->corregirEgreso($estadia, ['egreso_en' => '2026-12-26T10:00']), $estadia);
        }
    }

    public function test_doc30_ca07_los_bordes_de_las_doce_de_la_noche_con_diciembre_cerrado(): void
    {
        // Entró el 20 de diciembre y sigue dentro: su egreso del 3 de enero y el del 1 de enero a las 12:00 a. m. se aceptan.
        $this->egresar($this->estadia('2026-12-20 08:00'), '2027-01-03T10:00');
        $this->egresar($this->estadia('2026-12-20 08:00'), '2027-01-01T00:00');
        // El 31 de diciembre a las 11:00 p. m. se rechaza; un minuto antes de las 12:00 a. m. también.
        $activa = $this->estadia('2026-12-20 08:00');
        $this->assertCerrado(fn () => $this->egresar($activa, '2026-12-31T23:00'), $activa);
        $this->assertCerrado(fn () => $this->egresar($activa, '2026-12-31T23:59'), $activa);

        // Un ingreso el 1 de enero a las 12:00 a. m. se acepta.
        $this->ingresar(['ingreso_en' => '2027-01-01T00:00']);

        // Corregir un egreso del 5 de enero al 28 de diciembre se rechaza; del 5 al 8 de enero se acepta.
        $egreso = $this->estadia('2026-12-20 08:00', '2027-01-05 10:00');
        $this->assertCerrado(fn () => $this->corregirEgreso($egreso, ['egreso_en' => '2026-12-28T10:00']), $egreso);
        $this->corregirEgreso($egreso, ['egreso_en' => '2027-01-08T10:00']);

        // Corregir un ingreso del 3 al 5 de diciembre se rechaza, y del 30 de noviembre al 2 de diciembre también.
        $ingreso = $this->estadia('2026-12-03 10:00', '2026-12-10 10:00');
        $this->assertCerrado(fn () => $this->corregirIngreso($ingreso, ['ingreso_en' => '2026-12-05T10:00']), $ingreso);
        $noviembre = $this->estadia('2026-11-30 10:00', '2026-12-10 10:00');
        $this->assertCerrado(fn () => $this->corregirIngreso($noviembre, ['ingreso_en' => '2026-12-02T10:00']), $noviembre);
    }

    public function test_doc30_ca08_motivo_destino_y_proyeccion_se_bloquean_y_los_demas_datos_no(): void
    {
        $estadia = $this->estadia('2026-12-20 08:00', '2026-12-25 12:00');

        $this->assertCerrado(fn () => $this->corregirEgreso($estadia, ['motivo_egreso' => 'expulsion']), $estadia);
        $this->assertCerrado(fn () => $this->corregirEgreso($estadia, ['motivo_egreso' => 'derivacion', 'destino' => 'albergue']), $estadia);
        $this->assertCerrado(fn () => $this->corregirIngreso($estadia, ['proyeccion' => 'albergue']), $estadia);

        $this->corregirIngreso($estadia, ['procedencia' => 'albergue', 'orientacion' => 'orientada',
            'condiciones' => ['consumo_activo'], 'observacion_ingreso' => 'Llegó con acompañante']);
        $this->corregirIngreso($estadia, ['procedencia' => Estadia::PROCEDENCIA_CALLE, 'comuna' => array_key_first(config('repositorio.comunas'))], revision: 1);
        $this->corregirEgreso($estadia, ['observacion_egreso' => 'Salió con su familia'], revision: 2);

        $fila = Estadia::withoutGlobalScopes()->find($estadia->id);
        $this->assertSame('orientada', $fila->orientacion);
        $this->assertSame('Salió con su familia', $fila->observacion_egreso);
        $this->assertSame('egreso_voluntario', $fila->motivo_egreso);
    }

    public function test_doc30_ca09_un_cambio_que_toca_dos_periodos_cerrados_los_nombra_a_los_dos(): void
    {
        Cierre::factory()->en($this->sede)->create(['periodo' => '2027-01']);
        $estadia = $this->estadia('2026-12-20 08:00', '2027-01-05 12:00');
        $this->assertCerrado(fn () => $this->servicio()->anular($estadia->id, 0, 'Error'), $estadia,
            'diciembre de 2026 de San Cristóbal y enero de 2027 de San Cristóbal están cerrados. Para cambiarlos, la coordinación tiene que reabrirlos.');

        // Al cambiar de sede cuentan la de antes y la nueva.
        $b = $this->otraSede();
        Cierre::factory()->en($b)->create();
        $enA = $this->estadia('2026-12-05 10:00', '2026-12-10 10:00');
        $this->assertCerrado(fn () => $this->corregirIngreso($enA, ['sede_id' => $b->id]), $enA,
            'diciembre de 2026 de San Cristóbal y diciembre de 2026 de Buenos Aires están cerrados. Para cambiarlos, la coordinación tiene que reabrirlos.');
    }

    public function test_doc30_ca14_lo_guardado_antes_de_cerrar_esta_en_el_archivo_y_lo_de_despues_se_rechaza(): void
    {
        // En secuencia: un mes reabierto vuelve a aceptar, y volver a cerrarlo (otra versión) vuelve a rechazar.
        $estadia = $this->estadia('2026-12-20 08:00', '2026-12-25 12:00');
        $this->assertCerrado(fn () => $this->corregirEgreso($estadia, ['egreso_en' => '2026-12-26T10:00']), $estadia);

        Cierre::withoutGlobalScopes()->whereKey($this->diciembre->id)->update(['reabierto_en' => now()]);
        $this->corregirEgreso($estadia, ['egreso_en' => '2026-12-26T10:00']);
        $this->assertSame('2026-12-26 10:00', Estadia::withoutGlobalScopes()->find($estadia->id)->egreso_en->format('Y-m-d H:i'));

        Cierre::factory()->en($this->sede)->create(['version' => 2]);
        $this->assertCerrado(fn () => $this->corregirEgreso($estadia, ['egreso_en' => '2026-12-27T10:00'], 1), $estadia);
    }
}
