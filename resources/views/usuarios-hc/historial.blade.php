{{-- DOC-26 (UHC-11): el historial de cambios de la ficha, lo más reciente primero. Solo con verCaracterizacion; cada apertura se audita. --}}
@extends('layouts.app')
@section('titulo', 'Historial')

@section('contenido')
@php
    $vacio = fn ($valor) => filled($valor) ? $valor : 'No informado';
    $secciones = ['identificacion' => 'Identificación', 'caracterizacion' => 'Caracterización', 'foto' => 'Foto'];
    // Un guardado = filas con la misma hora, persona, componente, sección y motivo.
    $guardados = $cambios->getCollection()->groupBy(fn ($c) => implode('|', [$c->created_at, $c->user_id, $c->componente_id, $c->seccion, $c->motivo]));
@endphp

<div class="mx-auto max-w-3xl">
    <h1 class="text-lg font-semibold text-[var(--text)]">Historial de {{ $ficha->nombre_completo }}</h1>
    <p class="mb-4 text-sm text-[var(--muted)]">Cada guardado de la ficha: qué era, qué quedó, quién lo hizo, cuándo y por qué. Toca uno para ver el detalle.</p>

    <ul class="space-y-3">
        @forelse($guardados as $filas)
            @php $primero = $filas->first(); $n = $filas->count(); @endphp
            <li>
                <details class="group rounded-xl bg-[var(--card)] text-sm ring-1 ring-[var(--border)]">
                    <summary class="flex cursor-pointer list-none items-start gap-3 p-4 [&::-webkit-details-marker]:hidden">
                        <svg class="mt-1 h-4 w-4 shrink-0 text-[var(--muted)] transition-transform group-open:rotate-90" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 0 1 .02-1.06L11.168 10 7.23 6.29a.75.75 0 1 1 1.04-1.08l4.5 4.25a.75.75 0 0 1 0 1.08l-4.5 4.25a.75.75 0 0 1-1.06-.02Z" clip-rule="evenodd"/></svg>
                        <span class="min-w-0 flex-1">
                            <span class="block font-medium text-[var(--text)]">
                                {{ $primero->created_at->fechaHora() }} · {{ $primero->usuario?->name ?? 'Sin dato' }}
                            </span>
                            <span class="block text-xs text-[var(--muted)]">
                                {{ $primero->componente?->nombre ?? 'Sin dato' }} · {{ $secciones[$primero->seccion] ?? ucfirst($primero->seccion) }} · {{ $n }} {{ $n === 1 ? 'cambio' : 'cambios' }}
                            </span>
                            @if($primero->motivo)
                                <span class="block truncate text-xs text-[var(--muted)]">Motivo: {{ $primero->motivo }}</span>
                            @endif
                        </span>
                    </summary>
                    <div class="border-t border-[var(--border)] px-4 pb-4 pt-3">
                        @if($primero->motivo)
                            <p class="mb-3 whitespace-pre-line break-words text-xs text-[var(--muted)]">Motivo: {{ $primero->motivo }}</p>
                        @endif
                        <dl class="space-y-3">
                            @foreach($filas as $cambio)
                                <div>
                                    <dt class="font-medium text-[var(--text)]">{{ $cambio->etiqueta }}</dt>
                                    {{-- Una causa o una observación larga se corta dentro de la tarjeta y conserva sus saltos de línea (DOC-26 v1.3). --}}
                                    <dd class="mt-0.5 flex flex-col gap-0.5 text-[var(--text)] sm:flex-row sm:gap-2">
                                        <span class="min-w-0 whitespace-pre-line break-words text-[var(--muted)]">{{ $vacio($cambio->antes) }}</span>
                                        <span aria-hidden="true" class="hidden sm:inline">→</span><span class="sr-only">cambió a</span>
                                        <span class="min-w-0 whitespace-pre-line break-words">{{ $vacio($cambio->despues) }}</span>
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                    </div>
                </details>
            </li>
        @empty
            <li class="rounded-xl bg-[var(--card)] p-4 text-sm text-[var(--muted)] ring-1 ring-[var(--border)]">Esta ficha todavía no tiene cambios.</li>
        @endforelse
    </ul>

    <div class="mt-4">{{ $cambios->links() }}</div>
    <a href="{{ route('usuarios-hc.show', $ficha) }}" class="mt-4 inline-block text-sm text-[var(--muted)]">Volver a la ficha</a>
</div>
@endsection
