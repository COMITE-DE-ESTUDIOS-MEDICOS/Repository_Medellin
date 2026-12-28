<?php

namespace Tests\Feature\Aws;

use App\Models\DocumentoVersion;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule as Programacion;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\ArchivosS3\DiscoComoS3;
use Tests\TestCase;

/**
 * DOC-39 (CA-12): las cuatro tareas programadas corren una sola vez, su candado vence pronto,
 * dejan señal y la de miniaturas falla si no pudo leer ninguna foto.
 */
class ProgramadorTest extends TestCase
{
    use DiscoComoS3;
    use RefreshDatabase;

    /** Tarea => [cuándo, minutos en que vence su candado] */
    private const TAREAS = [
        'derivaciones:recordar' => ['* * * * *', 10],
        'turnos:revisar-entradas' => ['*/15 * * * *', 10],
        'turnos:cerrar-abiertas' => ['0 * * * *', 30],
        'miniaturas:generar' => ['*/10 * * * *', 60],
    ];

    public function test_ca12_las_cuatro_corren_una_sola_vez_y_su_candado_vence_pronto(): void
    {
        $tareas = $this->tareas('');

        $this->assertCount(4, $tareas);

        foreach (self::TAREAS as $comando => [$cuando, $vence]) {
            $this->assertSame($cuando, $tareas[$comando]->expression, $comando);
            $this->assertTrue($tareas[$comando]->onOneServer, $comando);
            $this->assertTrue($tareas[$comando]->withoutOverlapping, $comando);
            $this->assertSame($vence, $tareas[$comando]->expiresAt, $comando);
        }
    }

    public function test_ca12_toda_tarea_programada_pasa_por_programar(): void
    {
        $consola = File::get(base_path('routes/console.php'));

        // La única llamada al programador es la de dentro de $programar: una tarea puesta por fuera
        // no tendría candado, señal ni alarma, aunque repita el nombre de otra.
        $this->assertSame(1, preg_match_all('/\bSchedule::|\$schedule\b|\bwithSchedule\b/i', $consola.File::get(base_path('bootstrap/app.php'))));

        $this->tareas('');
        $this->assertCount(preg_match_all('/^\$programar\(/m', $consola), $this->app->make(Schedule::class)->events());
    }

    public function test_ca12_sin_salida_solo_queda_señal_cuando_una_tarea_falla(): void
    {
        $tareas = $this->tareas('');
        Log::spy();

        foreach ($tareas as $comando => $tarea) {
            $this->assertSame($tarea->getDefaultOutput(), $tarea->output, $comando);

            $tarea->finish($this->app, 0);
            $tarea->finish($this->app, 1);

            Log::shouldHaveReceived('error')->with("Tarea programada {$comando}: falló.")->once();
        }

        Log::shouldNotHaveReceived('info');
    }

    public function test_ca12_con_salida_queda_señal_tambien_cuando_termina_bien(): void
    {
        $tareas = $this->tareas('/proc/1/fd/1');
        Log::spy();

        foreach ($tareas as $comando => $tarea) {
            $this->assertSame('/proc/1/fd/1', $tarea->output, $comando);
            $this->assertTrue($tarea->shouldAppendOutput, $comando);

            $tarea->finish($this->app, 0);
            Log::shouldHaveReceived('info')->with("Tarea programada {$comando}: terminó bien.")->once();
            Log::shouldNotHaveReceived('error');
        }

        foreach ($tareas as $comando => $tarea) {
            $tarea->finish($this->app, 1);
            Log::shouldHaveReceived('error')->with("Tarea programada {$comando}: falló.")->once();
        }
    }

    public function test_ca12_miniaturas_sale_con_error_si_no_pudo_leer_ninguna(): void
    {
        Exceptions::fake();
        $this->usarDiscoComoS3();
        $hecha = $this->foto();
        Storage::disk('s3')->put("miniaturas/{$hecha->id}.jpg", 'ya estaba');
        $this->fallaAlLeerEnS3($this->foto()->ruta);

        // La que ya tenía miniatura no cuenta como leída: no se intentó.
        $this->artisan('miniaturas:generar')->expectsOutput('Fotos con miniatura: 1')->assertFailed();
    }

    public function test_ca12_miniaturas_sale_bien_si_pudo_leer_alguna_o_no_tenia_que_intentar(): void
    {
        Exceptions::fake();
        $this->usarDiscoComoS3();

        $this->artisan('miniaturas:generar')->assertSuccessful();

        // Una foto que no está en el disco no es un fallo de lectura: no deja la alarma fija.
        $sinArchivo = $this->foto();
        Storage::disk('s3')->delete($sinArchivo->ruta);
        $this->artisan('miniaturas:generar')->assertSuccessful();

        $mala = $this->foto();
        $this->foto();
        $this->fallaAlLeerEnS3($mala->ruta);
        $this->artisan('miniaturas:generar')->expectsOutput('Fotos con miniatura: 1')->assertSuccessful();
    }

    /**
     * Las tareas como quedan programadas en un servidor con ese PROGRAMADOR_SALIDA.
     *
     * @return array<string, Event> cada una por su nombre
     */
    private function tareas(string $salida): array
    {
        $this->app[Kernel::class]->bootstrap();
        config(['repositorio.programador_salida' => $salida]);
        $this->app->forgetInstance(Schedule::class);
        Programacion::clearResolvedInstance(Schedule::class);
        require base_path('routes/console.php');

        $tareas = [];

        foreach ($this->app->make(Schedule::class)->events() as $tarea) {
            $tareas[substr($tarea->command, strrpos($tarea->command, ' ') + 1)] = $tarea;
        }

        return $tareas;
    }

    private function foto(): DocumentoVersion
    {
        return DocumentoVersion::factory()->tipo('image/jpeg', 'jpg')
            ->conArchivoEnDisco(UploadedFile::fake()->image('foto.jpg', 400, 300)->getContent())->create();
    }
}
