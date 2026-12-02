{{-- DOC-27 (IYE-08): una estadía con su ingreso, su egreso y su historial. Sin foto. --}}
@extends('layouts.app')

@section('contenido')
@php
    $zona = config('repositorio.horario.zona');
    // Marcas del sistema: UTC en la base, hora de Colombia en pantalla. ingreso_en y egreso_en ya vienen en hora de pared.
    $sistema = fn ($hora) => $hora?->copy()->setTimezone($zona)->fechaHora();
    $persona = $estadia->usuarioHc;
    $colorEstado = match ($estadia->estado) {
        App\Models\Estadia::ACTIVA => 'text-[var(--success)] ring-[var(--success)]/40',
        App\Models\Estadia::EGRESADA => 'text-[var(--muted)] ring-[var(--border)]',
        default => 'text-[var(--danger)] ring-[var(--danger)]/40',
    };
    $campos = [
        'ingreso_en' => 'Fecha y hora de ingreso', 'sede' => 'Sede', 'procedencia' => 'Procedencia', 'comuna' => 'Comuna o corregimiento',
        'proyeccion' => 'Proyección de egreso', 'orientacion' => 'Orientación', 'condiciones' => 'Condiciones',
        'observacion_ingreso' => 'Observación del ingreso', 'egreso_en' => 'Fecha y hora de egreso', 'motivo_egreso' => 'Motivo de egreso',
        'destino' => 'Componente destino', 'observacion_egreso' => 'Observación del egreso',
        // IYE-10: al reabrir, el egreso que se quita queda completo en el historial, también quién y cuándo lo registró.
        'egreso_registrado_por' => 'Egreso registrado por', 'egreso_registrado_en' => 'Egreso registrado el',
    ];
    $acciones = [
        'corregir_ingreso' => 'Corrección del ingreso', 'corregir_egreso' => 'Corrección del egreso',
        'reabrir' => 'Reapertura', 'anular' => 'Anulación',
    ];
    $vacio = fn ($valor) => filled($valor) ? $valor : 'No informado';
    $ingreso = [
        'Fecha y hora' => $estadia->ingreso_en->fechaHora(),
        'Procedencia' => $estadia->procedencia_texto,
        'Comuna o corregimiento' => $estadia->comuna_texto,
        'Proyección de egreso' => $estadia->proyeccion_texto,
        'Orientación' => $estadia->orientacion_texto,
    ];
    if (blank($estadia->comuna_texto)) {
        unset($ingreso['Comuna o corregimiento']);
    }
    $egreso = [
        'Fecha y hora' => $estadia->egreso_en?->fechaHora(),
        'Motivo' => $estadia->motivo_egreso_texto,
        'Componente destino' => $estadia->destino_texto,
        'Observación' => $estadia->observacion_egreso,
    ];
    if (blank($estadia->destino_texto)) {
        unset($egreso['Componente destino']);
    }
@endphp

<div class="mx-auto max-w-4xl">
    <nav class="mb-3 text-xs text-[var(--muted)]" aria-label="Ruta">
        <a href="{{ route('ingresos-egresos.index') }}" class="hover:text-[var(--text)]">Ingresos y egresos</a>
        <span aria-hidden="true">›</span>
        <span class="font-medium text-[var(--text)]">{{ $persona?->nombre_completo }}</span>
    </nav>

    <div class="flex flex-wrap items-start gap-4 rounded-xl bg-[var(--card)] p-5 ring-1 ring-[var(--border)]">
        <div class="min-w-0 flex-1 basis-64">
            <h1 class="text-xl font-bold leading-tight text-[var(--text)]">{{ $persona?->nombre_completo }}</h1>
            <p class="text-sm text-[var(--muted)]">{{ $persona?->documentoLegible() }}</p>
            <div class="mt-2 flex flex-wrap gap-1.5">
                <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 {{ $colorEstado }}">
                    <span class="size-1.5 rounded-full bg-current"></span>{{ ucfirst($estadia->estado) }}
                </span>
                <span class="inline-flex items-center rounded-full bg-[var(--card-soft)] px-2.5 py-0.5 text-xs font-medium text-[var(--text)] ring-1 ring-[var(--border)]">Sede: {{ $estadia->sede_nombre }}</span>
            </div>
        </div>
        @if($persona && auth()->user()->can('view', $persona))
            <a href="{{ route('usuarios-hc.show', $persona) }}" class="rounded-lg px-4 py-2 text-sm font-semibold text-[var(--text)] ring-1 ring-[var(--border)] hover:bg-[var(--card-soft)]">Ver usuario HC</a>
        @endif
    </div>

    @if($estadia->estado === App\Models\Estadia::ANULADA)
        <section class="mt-4 rounded-xl bg-[var(--card)] p-5 ring-1 ring-[var(--danger)]/40">
            <h2 class="mb-2 text-sm font-bold text-[var(--danger)]">Estadía anulada</h2>
            <p class="whitespace-pre-line text-sm text-[var(--text)] break-words">Motivo: {{ $vacio($estadia->motivo_anulacion) }}</p>
            <p class="mt-1 text-xs text-[var(--muted)]">{{ $quien[$estadia->anulada_por] ?? 'Sin dato' }} · {{ $sistema($estadia->anulada_en) ?? 'Sin dato' }}</p>
        </section>
    @endif

    <div class="mt-4 grid gap-4 md:grid-cols-2">
        <section class="rounded-xl bg-[var(--card)] p-5 ring-1 ring-[var(--border)]">
            <h2 class="mb-4 text-sm font-bold text-[var(--text)]">Ingreso</h2>
            <dl class="grid gap-y-4">
                @foreach($ingreso as $etiqueta => $valor)
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-[var(--muted)]">{{ $etiqueta }}</dt>
                        <dd class="mt-0.5 text-sm {{ filled($valor) ? 'font-medium text-[var(--text)]' : 'italic text-[var(--muted)]' }}">{{ $vacio($valor) }}</dd>
                    </div>
                @endforeach
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-[var(--muted)]">Condiciones identificadas</dt>
                    <dd class="mt-0.5 text-sm {{ $estadia->respuestas->isNotEmpty() ? 'font-medium text-[var(--text)]' : 'italic text-[var(--muted)]' }}">
                        {{ $estadia->respuestas->isNotEmpty() ? $estadia->respuestas->pluck('texto')->implode(', ') : 'No informado' }}
                    </dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-[var(--muted)]">Observación</dt>
                    <dd class="mt-0.5 whitespace-pre-line text-sm {{ filled($estadia->observacion_ingreso) ? 'font-medium text-[var(--text)]' : 'italic text-[var(--muted)]' }}">{{ $vacio($estadia->observacion_ingreso) }}</dd>
                </div>
            </dl>
            <p class="mt-4 text-xs text-[var(--muted)]">Registrado por {{ $quien[$estadia->registrado_por] ?? 'Sin dato' }} · {{ $sistema($estadia->created_at) }}</p>
        </section>

        <section class="rounded-xl bg-[var(--card)] p-5 ring-1 ring-[var(--border)]">
            <h2 class="mb-4 text-sm font-bold text-[var(--text)]">Egreso</h2>
            @if($estadia->egreso_en)
                <dl class="grid gap-y-4">
                    @foreach($egreso as $etiqueta => $valor)
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-[var(--muted)]">{{ $etiqueta }}</dt>
                            <dd class="mt-0.5 whitespace-pre-line text-sm {{ filled($valor) ? 'font-medium text-[var(--text)]' : 'italic text-[var(--muted)]' }}">{{ $vacio($valor) }}</dd>
                        </div>
                    @endforeach
                </dl>
                <p class="mt-4 text-xs text-[var(--muted)]">Registrado por {{ $quien[$estadia->egreso_registrado_por] ?? 'Sin dato' }} · {{ $sistema($estadia->egreso_registrado_en) ?? 'Sin dato' }}</p>
            @else
                <p class="text-sm italic text-[var(--muted)]">Todavía no tiene egreso.</p>
            @endif
        </section>
    </div>

    <section class="mt-4">
        <h2 class="mb-3 text-sm font-bold text-[var(--text)]">Historial</h2>
        <ul class="space-y-3">
            @forelse($cambios as $cambio)
                {{-- Una observación larga sin espacios se corta dentro de la tarjeta (celular). --}}
                <li class="rounded-xl bg-[var(--card)] p-4 text-sm ring-1 ring-[var(--border)] break-words">
                    <p class="font-medium text-[var(--text)]">
                        {{ $acciones[$cambio->accion] ?? ucfirst(str_replace('_', ' ', $cambio->accion)) }}@if($cambio->campo) · {{ $campos[$cambio->campo] ?? $cambio->campo }}@endif
                    </p>
                    <p class="mt-1 text-[var(--text)]">
                        <span class="text-[var(--muted)]">{{ $vacio($cambio->antes) }}</span>
                        <span aria-hidden="true">→</span><span class="sr-only">cambió a</span>
                        {{ $cambio->accion === 'reabrir' && blank($cambio->despues) ? 'Se quitó al reabrir' : $vacio($cambio->despues) }}
                    </p>
                    <p class="mt-1 text-xs text-[var(--muted)]">{{ $sistema($cambio->created_at) }} · {{ $cambio->usuario?->name ?? 'Sin dato' }}</p>
                    @if($cambio->motivo)
                        <p class="mt-1 text-xs text-[var(--muted)]">Motivo: {{ $cambio->motivo }}</p>
                    @endif
                </li>
            @empty
                <li class="rounded-xl bg-[var(--card)] p-4 text-sm text-[var(--muted)] ring-1 ring-[var(--border)]">Esta estadía todavía no tiene cambios.</li>
            @endforelse
        </ul>
        <div class="mt-4">{{ $cambios->links() }}</div>
    </section>

    <a href="{{ route('ingresos-egresos.index') }}" class="mt-4 inline-block text-sm text-[var(--muted)] hover:text-[var(--text)]">Volver a la lista</a>
</div>
@endsection
