{{-- DOC-26 (UHC-11): el historial de cambios de la ficha, lo más reciente primero. Solo con verCaracterizacion; cada apertura se audita. --}}
@extends('layouts.app')
@section('titulo', 'Historial')

@section('contenido')
@php $vacio = fn ($valor) => filled($valor) ? $valor : 'No informado'; @endphp

<div class="mx-auto max-w-3xl">
    <h1 class="text-lg font-semibold text-[var(--text)]">Historial de {{ $ficha->nombre_completo }}</h1>
    <p class="mb-4 text-sm text-[var(--muted)]">Cada cambio de la ficha: qué era, qué quedó, quién lo hizo, cuándo y por qué.</p>

    <ul class="space-y-3">
        @forelse($cambios as $cambio)
            {{-- Una causa o una observación larga se corta dentro de la tarjeta y conserva sus saltos de línea. --}}
            <li class="rounded-xl bg-[var(--card)] p-4 text-sm ring-1 ring-[var(--border)] break-words">
                <p class="font-medium text-[var(--text)]">{{ $cambio->etiqueta }}</p>
                <p class="mt-1 text-[var(--text)]">
                    <span class="whitespace-pre-line text-[var(--muted)]">{{ $vacio($cambio->antes) }}</span>
                    <span aria-hidden="true">→</span><span class="sr-only">cambió a</span>
                    <span class="whitespace-pre-line">{{ $vacio($cambio->despues) }}</span>
                </p>
                <p class="mt-1 text-xs text-[var(--muted)]">
                    {{ $cambio->created_at->fechaHora() }} · {{ $cambio->usuario?->name ?? 'Sin dato' }} · {{ $cambio->componente?->nombre ?? 'Sin dato' }}
                </p>
                @if($cambio->motivo)
                    <p class="mt-1 text-xs text-[var(--muted)]">Motivo: {{ $cambio->motivo }}</p>
                @endif
            </li>
        @empty
            <li class="rounded-xl bg-[var(--card)] p-4 text-sm text-[var(--muted)] ring-1 ring-[var(--border)]">Esta ficha todavía no tiene cambios.</li>
        @endforelse
    </ul>

    <div class="mt-4">{{ $cambios->links() }}</div>
    <a href="{{ route('usuarios-hc.show', $ficha) }}" class="mt-4 inline-block text-sm text-[var(--muted)]">Volver a la ficha</a>
</div>
@endsection
