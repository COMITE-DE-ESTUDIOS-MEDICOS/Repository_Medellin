<?php

use App\Enums\AccionAuditoria;
use App\Exceptions\ArchivoNoLegible;
use App\Models\Carpeta;
use App\Models\Dependencia;
use App\Models\Derivacion;
use App\Models\DocumentoVersion;
use App\Models\EnlaceCarga;
use App\Notifications\DerivacionPendiente;
use App\Services\AlmacenamientoDocumentos;
use App\Services\Auditor;
use App\Services\Avisos;
use App\Services\ContextoDependencia;
use App\Services\Turnos\Marcador;
use App\Services\Turnos\RevisorEntradas;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Enlaces de carga
|--------------------------------------------------------------------------
| Atajo de consola. La forma normal de generarlos es el botón «Enlace de
| carga» que hay dentro de cada carpeta del explorador.
*/

Artisan::command(
    'enlace:crear {carpeta : Nombre de la carpeta de destino}
                  {--dependencia= : Slug de la dependencia (por defecto, la primera activa)}
                  {--proposito= : Para qué es el enlace}
                  {--dias= : Días hasta el vencimiento}
                  {--usos= : Número máximo de envíos}',
    function (Auditor $auditor, ContextoDependencia $contexto) {
        $dependencia = $this->option('dependencia')
            ? Dependencia::where('slug', $this->option('dependencia'))->first()
            : Dependencia::where('activa', true)->orderBy('id')->first();

        if ($dependencia === null) {
            $this->error('No encontré esa dependencia. Revisa el slug con --dependencia.');

            return 1;
        }

        // El contexto hace falta para la auditoría y para el global scope:
        // en consola no hay middleware que lo llene.
        $contexto->establecer($dependencia);

        $carpeta = Carpeta::where('dependencia_id', $dependencia->id)
            ->where('nombre', $this->argument('carpeta'))
            ->first();

        if ($carpeta === null) {
            $this->error('No encontré esa carpeta en '.$dependencia->nombre.'. Carpetas disponibles:');

            foreach (Carpeta::where('dependencia_id', $dependencia->id)->orderBy('nombre')->pluck('nombre') as $nombre) {
                $this->line('  · '.$nombre);
            }

            return 1;
        }

        $token = EnlaceCarga::generarToken();

        $enlace = EnlaceCarga::create([
            'token_hash' => EnlaceCarga::hashDe($token),
            'token_cifrado' => $token,
            'dependencia_id' => $dependencia->id,
            'carpeta_id' => $carpeta->id,
            'proposito' => $this->option('proposito'),
            'activo' => true,
            'expira_at' => $this->option('dias') ? now()->addDays((int) $this->option('dias'))->endOfDay() : null,
            'max_usos' => $this->option('usos') ? (int) $this->option('usos') : null,
        ]);

        $auditor->registrar(
            AccionAuditoria::EnlaceCreado,
            $enlace,
            "Creó un enlace de carga hacia «{$carpeta->nombre}» (por consola)",
        );

        $this->newLine();
        $this->line('  Enlace creado.');
        $this->newLine();

        $this->table(['Campo', 'Valor'], [
            ['Dependencia', $dependencia->nombre],
            ['Entrega en', $carpeta->nombre],
            ['Propósito', $enlace->proposito ?: '—'],
            ['Vence', $enlace->expira_at?->format('d/m/Y H:i') ?? 'nunca'],
            ['Usos máximos', $enlace->max_usos ?? 'sin límite'],
        ]);

        $this->newLine();
        $this->line('  '.$enlace->url());
        $this->newLine();
        $this->warn('  Quien tenga esa URL puede subir a esa carpeta: el enlace no lleva identidad.');
        $this->newLine();

        return 0;
    },
)->purpose('Crea un enlace de carga hacia una carpeta y muestra su URL');

/*
|--------------------------------------------------------------------------
| Tareas programadas (DOC-39, CA-12)
|--------------------------------------------------------------------------
| Cada una corre una sola vez y nunca a la vez que ella misma. El candado
| vence a los pocos minutos: si el proceso muere a mitad, la tarea vuelve a
| correr sin esperar un día. Si falla, queda una línea en el registro; si
| termina bien, solo donde hay PROGRAMADOR_SALIDA (en el VPS no la hay).
*/

$programar = function (string $comando, int $venceEnMinutos) {
    $tarea = Schedule::command($comando)
        ->onOneServer()
        ->withoutOverlapping($venceEnMinutos)
        ->onFailure(fn () => Log::error("Tarea programada {$comando}: falló."));

    if ($salida = config('repositorio.programador_salida')) {
        $tarea->appendOutputTo($salida)
            ->onSuccess(fn () => Log::info("Tarea programada {$comando}: terminó bien."));
    }

    return $tarea;
};

/*
|--------------------------------------------------------------------------
| Turnos
|--------------------------------------------------------------------------
| Cierra las entradas que pasaron de la duración máxima de su componente.
| Necesita el cron del servidor llamando a `php artisan schedule:run` cada
| minuto (ver docs/turnos/PLAN.md).
*/

Artisan::command('turnos:cerrar-abiertas', function (Marcador $marcador) {
    $cerradas = $marcador->cerrarAbiertas();
    $this->info("Turnos cerrados sin salida: {$cerradas}");
})->purpose('Cierra las entradas de turno que pasaron su tope (por cargo o fin del turno corto); marcar también las cierra');

$programar('turnos:cerrar-abiertas', 30)->hourly();

// Quien tenía turno (su turno habitual) y no marcó entrada: novedad y aviso.
Artisan::command('turnos:revisar-entradas', function (RevisorEntradas $revisor) {
    $this->info('Novedades «no registró entrada»: '.$revisor->revisar());
})->purpose('Anota a quien se esperaba en turno y no marcó entrada');

$programar('turnos:revisar-entradas', 10)->everyFifteenMinutes();

// DOC-20: un solo aviso cuando un caso pasa la meta sin atención (ultimo_aviso_at = ya se avisó).
Artisan::command('derivaciones:recordar', function () {
    $vencidas = Derivacion::vencidasSinAviso();

    $vencidas->each(fn ($d) => DerivacionPendiente::enviar($d));
    $this->info("Avisos de casos vencidos: {$vencidas->count()}");
})->purpose('Avisa una vez a Edición y Coordinación los casos que vencieron sin atención');

$programar('derivaciones:recordar', 10)->everyMinute();

// Las miniaturas de los Excel, hechas de antemano: el reporte solo las lee del disco.
Artisan::command('miniaturas:generar', function (AlmacenamientoDocumentos $almacenamiento) {
    $hechas = $nuevas = $fallidas = 0;
    // Se lista una vez: de las que ya están no se baja ni la foto ni la miniatura.
    $yaEstan = $almacenamiento->miniaturasHechas();
    DocumentoVersion::withoutGlobalScopes()->where('mime', 'like', 'image/%')
        ->lazyById()->each(function ($version) use ($almacenamiento, $yaEstan, &$hechas, &$nuevas, &$fallidas) {
            if (isset($yaEstan[$almacenamiento->rutaMiniatura($version)])) {
                $hechas++;

                return;
            }

            // Una foto que no se puede leer no detiene las demás.
            try {
                $nuevas += $almacenamiento->generarMiniatura($version) ? 1 : 0;
            } catch (ArchivoNoLegible $e) {
                $fallidas++;
                report($e);
            }
        });
    $this->info('Fotos con miniatura: '.($hechas + $nuevas));

    // Si ninguna de las intentadas se pudo leer, la pasada falló (CA-12): que salte la alarma.
    return $fallidas > 0 && $nuevas === 0 ? 1 : 0;
})->purpose('Genera las miniaturas que faltan para las fotos de los Excel (derivaciones, supervisión, CCTV)');

$programar('miniaturas:generar', 60)->everyTenMinutes();

/*
|--------------------------------------------------------------------------
| Avisos de versión
|--------------------------------------------------------------------------
| Lo corre bin/deploy.sh después de cada despliegue. Si CHANGELOG.md tiene
| la sección de la versión desplegada y aún no se anunció, avisa una vez a
| todos los usuarios activos por la campana.
*/

Artisan::command('avisos:version', function (Avisos $avisos) {
    $version = (string) config('app.version');
    $changelog = is_file(base_path('CHANGELOG.md')) ? file_get_contents(base_path('CHANGELOG.md')) : '';
    $aviso = $avisos->anunciarVersion($version, $changelog);

    $this->info($aviso
        ? "Aviso de {$version} enviado a {$aviso->destinatarios} personas."
        : "Nada que anunciar para {$version}.");
})->purpose('Anuncia por la campana los cambios de la versión desplegada');
