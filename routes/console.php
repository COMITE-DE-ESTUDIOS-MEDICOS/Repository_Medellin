<?php

use App\Enums\AccionAuditoria;
use App\Models\Aviso;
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
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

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

Schedule::command('turnos:cerrar-abiertas')->hourly()->withoutOverlapping();

// Quien tenía turno (su turno habitual) y no marcó entrada: novedad y aviso.
Artisan::command('turnos:revisar-entradas', function (RevisorEntradas $revisor) {
    $this->info('Novedades «no registró entrada»: '.$revisor->revisar());
})->purpose('Anota a quien se esperaba en turno y no marcó entrada');

Schedule::command('turnos:revisar-entradas')->everyFifteenMinutes()->withoutOverlapping();

// DOC-20: un solo aviso cuando un caso pasa la meta sin atención (ultimo_aviso_at = ya se avisó).
Artisan::command('derivaciones:recordar', function () {
    $vencidas = Derivacion::withoutGlobalScopes()
        ->whereNull('deleted_at')
        ->where('estado', Derivacion::PENDIENTE)
        ->whereNull('ultimo_aviso_at')
        ->get()
        ->reject->cumplio();

    $vencidas->each(fn ($d) => DerivacionPendiente::enviar($d));
    $this->info("Avisos de casos vencidos: {$vencidas->count()}");
})->purpose('Avisa una vez a Edición y Coordinación los casos que vencieron sin atención');

Schedule::command('derivaciones:recordar')->everyMinute()->withoutOverlapping();

// Las miniaturas de los Excel, hechas de antemano: el reporte solo las lee del disco.
Artisan::command('miniaturas:generar', function (AlmacenamientoDocumentos $almacenamiento) {
    $hechas = 0;
    DocumentoVersion::withoutGlobalScopes()->where('mime', 'like', 'image/%')
        ->lazyById()->each(function ($version) use ($almacenamiento, &$hechas) {
            $hechas += $almacenamiento->miniatura($version) ? 1 : 0;
        });
    $this->info("Fotos con miniatura: {$hechas}");
})->purpose('Genera las miniaturas que faltan para las fotos de los Excel (derivaciones, supervisión, CCTV)');

Schedule::command('miniaturas:generar')->everyTenMinutes()->withoutOverlapping();

/*
|--------------------------------------------------------------------------
| Avisos de versión
|--------------------------------------------------------------------------
| Lo corre bin/deploy.sh después de cada despliegue. Si CHANGELOG.md tiene
| la sección de la versión desplegada y aún no se anunció, avisa una vez a
| todos los usuarios activos por la campana.
*/

Artisan::command('avisos:version {--changelog= : CHANGELOG.md a leer (por defecto, el del proyecto)}', function (Avisos $avisos) {
    $version = (string) config('app.version');
    $archivo = $this->option('changelog') ?: base_path('CHANGELOG.md');
    $changelog = is_file($archivo) ? file_get_contents($archivo) : '';

    if (Str::contains($version, ['-dev', '-beta'])) {
        $this->line("{$version} no se anuncia: solo se anuncian las versiones de producción.");

        return 0;
    }

    if (($pendientes = $avisos->sinPublicar($changelog)) > 0) {
        $this->line('::warning::'.($pendientes === 1 ? '1 novedad sigue' : "{$pendientes} novedades siguen").' en «Sin publicar» y no se anunciaron.');
    }

    if (Aviso::where('version', $version)->exists()) {
        $this->line("{$version} ya se había anunciado. Este despliegue no trae una versión nueva.");

        return 0;
    }

    try {
        $aviso = $avisos->anunciarVersion($version, $changelog);
    } catch (Throwable $e) {
        $this->line($e->getMessage());

        return 1;
    }

    if ($aviso === null) {
        $this->line("La sección {$version} de CHANGELOG.md no existe o está vacía: no hay qué anunciar.");

        return 1;
    }

    $this->line("{$version} se anunció a {$aviso->destinatarios} personas.");

    return 0;
})->purpose('Anuncia por la campana los cambios de la versión desplegada');

// DOC-38: lo usa bin/deploy.sh. Imprime solo el número; si no puede, imprime la causa y falla.
Artisan::command('version:calcular {--produccion= : CHANGELOG.md de main (pruebas)} {--k=0 : Pasos de develop que no están en main} {--changelog= : CHANGELOG.md a leer}', function (Avisos $avisos) {
    $archivo = $this->option('changelog') ?: base_path('CHANGELOG.md');
    $changelog = is_file($archivo) ? (string) file_get_contents($archivo) : '';

    if ($this->option('produccion')) {
        $deProduccion = is_file($this->option('produccion')) ? (string) file_get_contents($this->option('produccion')) : '';
        $numero = $avisos->versionDePruebas($changelog, $deProduccion, (int) $this->option('k'));

        if ($numero === null) {
            $this->line('No se pudo leer la versión de producción: el CHANGELOG.md de main no existe o no tiene ninguna sección con número (## vN.N).');

            return 1;
        }
    } else {
        $numero = $avisos->versionDe($changelog);

        if ($numero === null) {
            $this->line('CHANGELOG.md no tiene ninguna sección con número (## vN.N).');

            return 1;
        }

        $ultima = $avisos->ultimaAnunciada();

        if ($ultima !== null && $avisos->comparar($numero, $ultima) < 0) {
            $this->line("La primera sección de CHANGELOG.md ({$numero}) es menor que la última anunciada ({$ultima}).");

            return 1;
        }
    }

    $this->line($numero);

    return 0;
})->purpose('Calcula la versión que muestra el sitio a partir del CHANGELOG.md');
