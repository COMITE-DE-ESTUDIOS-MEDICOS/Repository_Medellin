{{-- DOC-26 (UHC-12): formulario mínimo para probar el servidor. UHC-13 lo completa (aviso de «otra persona cambió la ficha», números de documento que se ocultan con «Sin documento», estilos). --}}
@extends('layouts.app')
@section('titulo', 'Corregir ficha')

@section('contenido')
@php
    $campo = 'liquid-input mt-1 w-full text-sm';
    $etiqueta = 'block text-sm font-medium text-[var(--text)]';
    $error = 'mt-1 text-xs font-medium text-[var(--danger)]';
@endphp

<div class="mx-auto max-w-2xl">
    <h1 class="mb-4 text-lg font-semibold text-[var(--text)]">Corregir la ficha de {{ $ficha->nombre_completo }}</h1>

    <form method="POST" action="{{ route('usuarios-hc.update', $ficha) }}" enctype="multipart/form-data" data-usuario-hc-form class="space-y-4 rounded-xl bg-[var(--card)] p-5 ring-1 ring-[var(--border)]">
        @csrf
        @method('PUT')
        {{-- La revisión con que se ABRIÓ el formulario: al volver con un error (también el de «otra
             persona cambió la ficha») se conserva la enviada, no la actual. Si no, reenviar sin
             recargar pisaría el cambio ajeno (CA-15). Recargar la página trae la actual. --}}
        <input type="hidden" name="revision" value="{{ old('revision', $ficha->revision) }}">
        @error('revision')<p class="{{ $error }}">{{ $message }}</p>@enderror

        @include('usuarios-hc._identificacion')

        <div>
            <label for="estado_vital" class="{{ $etiqueta }}">Estado vital</label>
            <select id="estado_vital" name="estado_vital" class="{{ $campo }}" required>
                @foreach([\App\Models\UsuarioHc::VIVA => 'Viva', \App\Models\UsuarioHc::FALLECIDA => 'Fallecida'] as $codigo => $texto)
                    <option value="{{ $codigo }}" @selected(old('estado_vital', $ficha->estado_vital) === $codigo)>{{ $texto }}</option>
                @endforeach
            </select>
            @error('estado_vital')<p class="{{ $error }}">{{ $message }}</p>@enderror
        </div>

        <div>
            <label for="fecha_fallecimiento" class="{{ $etiqueta }}">Fecha de fallecimiento (si se conoce)</label>
            <input id="fecha_fallecimiento" type="date" name="fecha_fallecimiento" value="{{ old('fecha_fallecimiento', $ficha->fecha_fallecimiento?->format('Y-m-d')) }}" class="{{ $campo }}">
            @error('fecha_fallecimiento')<p class="{{ $error }}">{{ $message }}</p>@enderror
        </div>

        <div>
            <label for="motivo" class="{{ $etiqueta }}">Motivo de la corrección</label>
            <textarea id="motivo" name="motivo" rows="2" maxlength="1000" class="{{ $campo }}">{{ old('motivo') }}</textarea>
            @error('motivo')<p class="{{ $error }}">{{ $message }}</p>@enderror
        </div>

        <div class="flex gap-3">
            <button type="submit" class="liquid-button-primary rounded-lg px-4 py-2 text-sm font-semibold">Guardar corrección</button>
            <a href="{{ route('usuarios-hc.index') }}" class="rounded-lg px-4 py-2 text-sm text-[var(--muted)]">Cancelar</a>
        </div>
    </form>
</div>
@endsection
