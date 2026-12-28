<?php

use App\Http\Controllers\SaludController;
use App\Http\Middleware\EstablecerDependencia;
use App\Http\Middleware\ExigirContrasenaPropia;
use App\Http\Middleware\ValidarLlavesDeRuta;
use App\Http\Middleware\VerificarUsuarioActivo;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // Turnos en dos archivos, uno por dueño, para que no choquen en git.
        then: function () {
            // DOC-39 (CA-48): sin ningún grupo, para que no abra sesión en la base que comprueba.
            Route::get('/health', SaludController::class);

            Route::middleware(['web', 'auth', 'usuario.activo', 'contrasena.propia', 'dependencia'])
                ->prefix('admin/turnos')
                ->name('admin.turnos.')
                ->group(base_path('routes/turnos-admin.php'));

            Route::middleware('web')->group(base_path('routes/turnos-publico.php'));

            // DOC-26 (plan D2): Usuarios HC. La clave del módulo entre comillas.
            Route::middleware(['web', 'auth', 'usuario.activo', 'contrasena.propia', 'dependencia', "can:modulo,'usuarios_hc'"])
                ->prefix('usuarios-hc')
                ->name('usuarios-hc.')
                ->group(base_path('routes/usuarios-hc.php'));

            // DOC-27 (plan D2): Ingresos y egresos de Usuarios HC.
            Route::middleware(['web', 'auth', 'usuario.activo', 'contrasena.propia', 'dependencia', "can:modulo,'ingresos_egresos'"])
                ->prefix('ingresos-egresos')
                ->name('ingresos-egresos.')
                ->group(base_path('routes/ingresos-egresos.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'dependencia' => EstablecerDependencia::class,
            'usuario.activo' => VerificarUsuarioActivo::class,
            'contrasena.propia' => ExigirContrasenaPropia::class,
        ]);

        // La dependencia y el componente se ponen ANTES de resolver el modelo de la
        // ruta: si no, sus filtros (DependenciaScope, ComponenteScope) no actúan ahí
        // y un registro de otro componente se abre por su dirección.
        $middleware->prependToPriorityList(SubstituteBindings::class, EstablecerDependencia::class);

        // Y una dirección mal escrita (uuid o número) da 404 antes de buscar el modelo: PostgreSQL daría
        // error de SQL, y MariaDB abriría el registro 1 con «1abc».
        $middleware->web(append: [ValidarLlavesDeRuta::class]);
        $middleware->prependToPriorityList(SubstituteBindings::class, ValidarLlavesDeRuta::class);

        // `/up` ya queda abierta en mantenimiento; `/health` también, para que la alarma no salte.
        $middleware->preventRequestsDuringMaintenance(except: ['/health']);

        $middleware->redirectGuestsTo(fn () => route('login'));

        // Quien ya inició sesión y abre una página de invitado («/», «ingresar»)
        // va a la llegada. Sin esto Laravel lo mandaba a «/», que es de
        // invitado, y el navegador quedaba en un ciclo de redirecciones.
        $middleware->redirectUsersTo(fn () => route('inicio'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Si la validación falla, Laravel guarda lo escrito para devolverlo al formulario: nunca una contraseña.
        $exceptions->dontFlash(['current_password']);
    })->create();
