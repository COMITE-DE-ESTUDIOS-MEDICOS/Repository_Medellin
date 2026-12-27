<?php

namespace App\Http\Controllers\Admin\SeguridadCctv;

use App\Enums\AccionAuditoria;
use App\Models\CasoCctv;
use App\Models\Colaborador;
use App\Models\Documento;
use App\Models\User;
use App\Services\AlmacenamientoDocumentos;
use App\Services\Auditor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** DOC-33: la ficha del caso, cerrar, anular y abrir sus imágenes (con permiso y auditoría). */
class FichaController
{
    public function __construct(
        protected Auditor $auditor,
        protected AlmacenamientoDocumentos $almacenamiento,
    ) {}

    public function show(CasoCctv $caso): View
    {
        Gate::authorize('view', $caso);

        return view('admin.seguridad-cctv.show', [
            'caso' => $caso->load(['asignado', 'colaborador', 'nodo', 'puntoCritico', 'creador', 'cerrador', 'anulador',
                ...Documento::conAutoria('soporte', 'evidencia1', 'evidencia2', 'evidencia3')]),
            'archivos' => $caso->archivos(),
        ]);
    }

    public function cerrar(CasoCctv $caso): RedirectResponse
    {
        Gate::authorize('cerrar', $caso);

        $caso->update(['estado' => CasoCctv::CERRADO, 'cerrado_por' => auth()->id(), 'cerrado_at' => now()]);
        $this->auditor->registrar(AccionAuditoria::CasoCctvCerrado, $caso, "Cerró {$caso->codigo()}");

        return back()->with('exito', "{$caso->codigo()} quedó cerrado.");
    }

    /** Cierra un caso Abierto sin que nadie lo atienda por el enlace (spec v1.2, sección 7). */
    public function cerrarSinEnlace(Request $request, CasoCctv $caso): RedirectResponse
    {
        Gate::authorize('cerrarSinEnlace', $caso);

        $datos = $request->validateWithBag('cierreSinEnlace', [
            'atendido_at' => ['required', 'date', 'before_or_equal:now', 'after_or_equal:'.$caso->requerido_at->copy()->startOfMinute()],
            'cedula' => ['nullable', 'string', 'max:20'],
            'motivo_cierre_sin_enlace' => ['required', 'string', 'max:1000'],
            'justificacion' => ['nullable', 'string', 'max:5000'],
            'derivacion_realizada' => ['required', 'in:si,no'],
        ], [
            'atendido_at.before_or_equal' => 'La hora de respuesta no puede ser futura.',
            'atendido_at.after_or_equal' => 'La hora de respuesta no puede ser anterior al requerimiento.',
            'derivacion_realizada.required' => 'Responde si se hizo la derivación.',
            'derivacion_realizada.in' => 'Responde si se hizo la derivación.',
        ], ['atendido_at' => 'hora de respuesta', 'cedula' => 'cédula', 'motivo_cierre_sin_enlace' => 'motivo', 'derivacion_realizada' => '¿se hizo la derivación?']);

        $cedula = User::normalizarDocumento($datos['cedula'] ?? null);
        $persona = $cedula === '' ? null : Colaborador::query()
            ->where('componente_id', $caso->componente_id)->where('documento', $cedula)->where('activo', true)->first();
        if ($cedula !== '' && $persona === null) {
            throw ValidationException::withMessages(['cedula' => 'No hay una persona de campo activa de este componente con esa cédula.'])->errorBag('cierreSinEnlace');
        }

        DB::transaction(function () use ($caso, $datos, $persona): void {
            // Compite con el enlace: gana el primero, el otro lo encuentra ya atendido o cerrado.
            $caso = CasoCctv::query()->lockForUpdate()->findOrFail($caso->id);
            if ($caso->estado !== CasoCctv::ABIERTO) {
                throw ValidationException::withMessages(['atendido_at' => 'Este caso ya fue atendido o cerrado.'])->errorBag('cierreSinEnlace');
            }

            $atendido = Carbon::parse($datos['atendido_at']);
            $caso->update([
                'estado' => CasoCctv::CERRADO,
                'atendido_at' => $atendido,
                'tiempo_respuesta_min' => CasoCctv::minutosEntre($caso->requerido_at, $atendido),
                'colaborador_id' => $persona?->id,
                'cedula' => $persona?->documento,
                'nombre' => $persona?->nombre,
                'cargo' => $persona?->cargo,
                'nodo_id' => $caso->nodo_id ?? $persona?->nodo_id,
                'justificacion' => $datos['justificacion'] ?? null,
                'derivacion_realizada' => $datos['derivacion_realizada'] === 'si',
                'motivo_cierre_sin_enlace' => $datos['motivo_cierre_sin_enlace'],
                'cerrado_por' => auth()->id(),
                'cerrado_at' => now(),
                'actualizado_por' => auth()->id(),
            ]);

            $this->auditor->registrar(AccionAuditoria::CasoCctvCerradoSinEnlace, $caso, "Cerró {$caso->codigo()} sin enlace: {$datos['motivo_cierre_sin_enlace']}", ['motivo' => $datos['motivo_cierre_sin_enlace']]);
        });

        return back()->with('exito', "{$caso->codigo()} quedó cerrado sin enlace.");
    }

    public function anular(Request $request, CasoCctv $caso): RedirectResponse
    {
        Gate::authorize('anular', $caso);

        $motivo = $request->validate(['motivo' => ['required', 'string', 'max:500']], [], ['motivo' => 'motivo'])['motivo'];

        $caso->update([
            'estado' => CasoCctv::ANULADO,
            'anulado_por' => auth()->id(),
            'anulado_at' => now(),
            'motivo_anulacion' => $motivo,
        ]);
        $this->auditor->registrar(AccionAuditoria::CasoCctvAnulado, $caso, "Anuló {$caso->codigo()}: {$motivo}", ['motivo' => $motivo]);

        return back()->with('exito', "{$caso->codigo()} quedó anulado.");
    }

    /** Soporte o evidencia en línea, sin caché; solo quien puede ver imágenes (CA-19). */
    public function archivo(CasoCctv $caso, string $campo): StreamedResponse
    {
        Gate::authorize('verImagenes', $caso);
        abort_unless(array_key_exists($campo, $caso->archivos()), 404);

        $version = $caso->{$campo}()->withoutGlobalScopes()->with('versionActual')->first()?->versionActual;
        abort_if($version === null || ! $this->almacenamiento->existe($version), 404);

        // Primero se abre el archivo: lo que no se entrega no queda auditado (CA-44).
        $respuesta = $this->almacenamiento->respuesta($version->ruta, $version->nombre_original, [
            'Content-Type' => $version->mime,
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);

        $this->auditor->registrar(AccionAuditoria::CasoCctvArchivoAbierto, $caso, "Abrió {$campo} de {$caso->codigo()}", ['campo' => $campo]);

        return $respuesta;
    }
}
