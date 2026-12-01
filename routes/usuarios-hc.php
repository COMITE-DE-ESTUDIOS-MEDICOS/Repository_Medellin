<?php

use App\Http\Controllers\UsuarioHcCaracterizacionController;
use App\Http\Controllers\UsuarioHcController;
use App\Http\Controllers\UsuarioHcFotoController;
use App\Models\UsuarioHc;
use Illuminate\Support\Facades\Route;

/*
| DOC-26 (plan D2): Usuarios HC. Cargado desde bootstrap/app.php con prefijo
| «usuarios-hc», nombres «usuarios-hc.*» y el módulo «usuarios_hc».
| UHC-01: solo la lista, vacía. La tabla y su Policy llegan con UHC-04 y UHC-06.
*/

Route::view('/', 'usuarios-hc.index')->middleware('can:viewAny,'.UsuarioHc::class)->name('index');

// UHC-07: crear. Antes de {usuarioHc} (UHC-11) para que «nueva» no se lea como una ficha.
Route::get('nueva', [UsuarioHcController::class, 'create'])->middleware('can:create,'.UsuarioHc::class)->name('create');
Route::post('/', [UsuarioHcController::class, 'store'])->middleware('can:create,'.UsuarioHc::class)->name('store');
Route::post('coincidencias', [UsuarioHcController::class, 'coincidencias'])
    ->middleware(['can:create,'.UsuarioHc::class, 'throttle:60,1'])->name('coincidencias');

// UHC-12: corregir. {usuarioHc} se resuelve con el scope de dependencia (bootstrap/app.php pone
// «dependencia» antes de SubstituteBindings): una ficha de otra dependencia da 404 (CA-31).
Route::get('{usuarioHc}/editar', [UsuarioHcController::class, 'edit'])->whereNumber('usuarioHc')
    ->middleware('can:update,usuarioHc')->name('edit');
// UHC-09: la foto vigente. Cada apertura queda en la auditoría; ficha de otra dependencia, 404.
Route::get('{usuarioHc}/foto', [UsuarioHcFotoController::class, 'ver'])->whereNumber('usuarioHc')
    ->middleware('can:view,usuarioHc')->name('foto');
// UHC-14: la caracterización (sensible: Edición en adelante y el componente que conoce la ficha).
Route::get('{usuarioHc}/caracterizacion', [UsuarioHcCaracterizacionController::class, 'ver'])->whereNumber('usuarioHc')
    ->middleware('can:verCaracterizacion,usuarioHc')->name('caracterizacion');
// UHC-11: la ficha (identificación y foto: todo rol) y su historial (como la caracterización, auditado).
Route::get('{usuarioHc}', [UsuarioHcController::class, 'show'])->whereNumber('usuarioHc')
    ->middleware('can:view,usuarioHc')->name('show');
Route::get('{usuarioHc}/historial', [UsuarioHcController::class, 'historial'])->whereNumber('usuarioHc')
    ->middleware('can:verCaracterizacion,usuarioHc')->name('historial');
Route::put('{usuarioHc}', [UsuarioHcController::class, 'update'])->whereNumber('usuarioHc')
    ->middleware('can:update,usuarioHc')->name('update');
