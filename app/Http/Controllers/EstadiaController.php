<?php

namespace App\Http\Controllers;

use App\Enums\AccionAuditoria;
use App\Models\Estadia;
use App\Models\User;
use App\Services\Auditor;

/** DOC-27 (IYE-08): ver una estadía. La ruta lleva `can:view`; cada apertura queda auditada, sin datos personales. */
class EstadiaController extends Controller
{
    public function show(Estadia $estadia, Auditor $auditor)
    {
        $estadia->load([
            'usuarioHc:id,dependencia_id,nombre_completo,tipo_documento_texto,numero_documento,tipo_documento',
            'respuestas' => fn ($q) => $q->where('campo', 'condiciones')->orderBy('id'),
        ]);
        // El historial por páginas de 50, del más nuevo al más viejo, como el de Usuarios HC.
        $cambios = $estadia->cambios()->with('usuario:id,name')->latest()->latest('id')->paginate(50);
        $quien = User::whereKey(array_filter([$estadia->registrado_por, $estadia->egreso_registrado_por, $estadia->anulada_por]))
            ->pluck('name', 'id');

        $auditor->registrar(AccionAuditoria::EstadiaConsultada, $estadia, "Abrió la estadía n.º {$estadia->id}");

        return view('ingresos-egresos.ver', ['estadia' => $estadia, 'cambios' => $cambios, 'quien' => $quien]);
    }
}
