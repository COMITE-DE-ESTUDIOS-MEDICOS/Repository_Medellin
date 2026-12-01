{{-- DOC-26 (UHC-11): la ficha. Identificación, foto y estado vital para todo rol; edad, caracterización e historial solo con verCaracterizacion (CA-16). --}}
@extends('layouts.app')
@section('titulo', 'Ficha de '.$ficha->nombre_completo)

@section('contenido')
@php
    $vacio = fn ($valor) => filled($valor) ? $valor : 'No informado';
    $datos = [
        'Documento' => $ficha->documentoLegible(),
        'Número de ficha' => $ficha->numero_ficha,
        'Alias' => $ficha->alias,
        'Registrada en' => $ficha->componenteRegistro?->nombre,
    ];
@endphp

<div class="mx-auto max-w-2xl">
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-lg font-semibold text-[var(--text)]">{{ $ficha->nombre_completo }}</h1>
            @if($ficha->updated_at)
                <p class="text-xs text-[var(--muted)]">Última actualización: {{ $ficha->updated_at->fechaHora() }}</p>
            @endif
        </div>
        <div class="flex flex-wrap gap-2">
            @can('verCaracterizacion', $ficha)
                <a href="{{ route('usuarios-hc.caracterizacion', $ficha) }}" class="rounded-lg px-4 py-2 text-sm font-semibold text-[var(--text)] ring-1 ring-[var(--border)]">Caracterización</a>
                <a href="{{ route('usuarios-hc.historial', $ficha) }}" class="rounded-lg px-4 py-2 text-sm font-semibold text-[var(--text)] ring-1 ring-[var(--border)]">Historial</a>
            @endcan
            @can('update', $ficha)
                <a href="{{ route('usuarios-hc.edit', $ficha) }}" class="liquid-button-primary rounded-lg px-4 py-2 text-sm font-semibold">Corregir</a>
            @endcan
        </div>
    </div>

    <div class="flex flex-col gap-4 rounded-xl bg-[var(--card)] p-4 ring-1 ring-[var(--border)] sm:flex-row sm:p-5">
        @if($ficha->foto_id && $ficha->foto)
            <img src="{{ route('usuarios-hc.foto', $ficha) }}" alt="Foto de {{ $ficha->nombre_completo }}" class="h-40 w-32 shrink-0 rounded-md object-cover ring-1 ring-[var(--border)]">
        @endif
        <dl class="grid flex-1 gap-x-4 gap-y-3 sm:grid-cols-2">
            @foreach($datos as $etiqueta => $valor)
                <div>
                    <dt class="text-xs text-[var(--muted)]">{{ $etiqueta }}</dt>
                    <dd class="text-sm text-[var(--text)]">{{ $vacio($valor) }}</dd>
                </div>
            @endforeach
            <div>
                <dt class="text-xs text-[var(--muted)]">Estado vital</dt>
                <dd class="text-sm text-[var(--text)]">
                    @if($ficha->estaFallecida())
                        Fallecida @if($ficha->fecha_fallecimiento)· {{ $ficha->fecha_fallecimiento->format('d/m/Y') }}@endif
                    @else
                        Viva
                    @endif
                </dd>
            </div>
            @can('verCaracterizacion', $ficha)
                <div>
                    <dt class="text-xs text-[var(--muted)]">Edad</dt>
                    <dd class="text-sm text-[var(--text)]">{{ $ficha->edad }}</dd>
                </div>
            @endcan
        </dl>
    </div>

    <a href="{{ route('usuarios-hc.index') }}" class="mt-4 inline-block text-sm text-[var(--muted)]">Volver a la lista</a>
</div>
@endsection
