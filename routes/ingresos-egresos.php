<?php

use App\Http\Controllers\CierreController;
use App\Http\Controllers\EstadiaController;
use Illuminate\Support\Facades\Route;

/*
| DOC-27 (plan D2): Ingresos y egresos. Cargado desde bootstrap/app.php con prefijo
| «ingresos-egresos», nombres «ingresos-egresos.*» y el módulo «ingresos_egresos».
| IYE-03: la pantalla pide can:viewAny sobre Estadia.
*/

Route::view('/', 'ingresos-egresos.index')->name('index')->middleware('can:viewAny,App\Models\Estadia');

// IYE-08: ver una estadía. El binding pasa por los scopes de dependencia y componente (otro → 404).
Route::get('/estadias/{estadia}', [EstadiaController::class, 'show'])->whereNumber('estadia')->name('estadias.show')->middleware('can:view,estadia');

// CIE-05 (DOC-30): la lista de cierres. Cerrar y reabrir son acciones de la tabla, no direcciones (CA-25).
Route::view('/cierres', 'ingresos-egresos.cierres')->name('cierres')->middleware('can:viewAny,App\Models\Cierre');

// CIE-04 (DOC-30): el archivo guardado de un cierre. El binding pasa por los scopes (otro componente o dependencia: 404).
Route::get('/cierres/{cierre}/descargar', [CierreController::class, 'descargar'])->whereNumber('cierre')->name('cierres.descargar')->middleware('can:descargar,cierre');
