{{-- DOC-26 (UHC-12, UHC-13): corregir una ficha. Aviso de «otra persona cambió la ficha» (CA-15), estado vital con la fecha solo si es «Fallecida» y motivo obligatorio (CA-14). Los errores y los avisos generales los pinta partials/alertas del layout, salvo el de la revisión, que va solo en el recuadro de arriba. --}}
@extends('layouts.app')
@section('titulo', 'Corregir ficha')
@section('errores_propios', 'revision')

@section('contenido')
@php
    $campo = 'liquid-input mt-1 w-full text-sm';
    $etiqueta = 'block text-sm font-medium text-[var(--text)]';
    $error = 'mt-1 text-xs font-medium text-[var(--danger)]';
    $fallecida = old('estado_vital', $ficha->estado_vital) === \App\Models\UsuarioHc::FALLECIDA;
@endphp

<div class="mx-auto max-w-2xl">
    <h1 class="text-lg font-semibold text-[var(--text)]">Corregir la ficha de {{ $ficha->nombre_completo }}</h1>
    <p class="text-sm text-[var(--muted)]">Toda corrección pide un motivo y queda en el historial de la ficha.</p>
    <p class="mb-4 mt-1 text-xs text-[var(--muted)]">
        Registrada en {{ $ficha->componenteRegistro?->nombre ?? '—' }}@if($ficha->updated_at) · Última actualización: {{ $ficha->updated_at->fechaHora() }}@endif
    </p>

    @error('revision')
        <div role="alert" class="mb-4 rounded-xl border-2 border-[var(--danger)] bg-[var(--card)] p-4">
            {{-- El título sirve para todos los errores de la revisión; el mensaje del servidor dice cuál fue
                 (otra persona la cambió, o el formulario llegó incompleto). --}}
            <p class="text-sm font-semibold text-[var(--danger)]">No se guardó: recarga la ficha</p>
            <p class="mt-1 text-sm text-[var(--text)]">{{ $message }}</p>
            <p class="mt-1 text-xs text-[var(--muted)]">Al recargar verás la ficha como está guardada ahora y se pierde lo que escribiste aquí.</p>
            <a href="{{ route('usuarios-hc.edit', $ficha) }}" class="liquid-button-primary mt-3 inline-block rounded-lg px-4 py-2 text-sm font-semibold">Recargar la ficha</a>
        </div>
    @enderror

    <form method="POST" action="{{ route('usuarios-hc.update', $ficha) }}" enctype="multipart/form-data" data-usuario-hc-form class="space-y-5 rounded-xl bg-[var(--card)] p-4 ring-1 ring-[var(--border)] sm:p-5">
        @csrf
        @method('PUT')
        {{-- La revisión con que se ABRIÓ el formulario: al volver con un error (también el de «otra
             persona cambió la ficha») se conserva la enviada, no la actual. Si no, reenviar sin
             recargar pisaría el cambio ajeno (CA-15). Recargar la página trae la actual. --}}
        <input type="hidden" name="revision" value="{{ old('revision', $ficha->revision) }}">

        @include('usuarios-hc._identificacion')

        <fieldset class="grid gap-4 sm:grid-cols-2">
            <legend class="mb-2 text-sm font-semibold text-[var(--text)]">Estado vital</legend>

            <div>
                <label for="estado_vital" class="{{ $etiqueta }}">Estado</label>
                <select id="estado_vital" name="estado_vital" class="{{ $campo }}" required @error('estado_vital') aria-invalid="true" aria-describedby="estado_vital-error" @enderror>
                    @foreach([\App\Models\UsuarioHc::VIVA => 'Viva', \App\Models\UsuarioHc::FALLECIDA => 'Fallecida'] as $codigo => $texto)
                        <option value="{{ $codigo }}" @selected(old('estado_vital', $ficha->estado_vital) === $codigo)>{{ $texto }}</option>
                    @endforeach
                </select>
                @error('estado_vital')<p id="estado_vital-error" class="{{ $error }}">{{ $message }}</p>@enderror
            </div>

            {{-- Con «Viva» el servidor borra la fecha de todos modos; por eso aquí se oculta y no viaja. --}}
            <div data-fecha-fallecimiento @class(['hidden' => ! $fallecida])>
                <label for="fecha_fallecimiento" class="{{ $etiqueta }}">Fecha de fallecimiento</label>
                <input id="fecha_fallecimiento" type="date" name="fecha_fallecimiento" value="{{ old('fecha_fallecimiento', $ficha->fecha_fallecimiento?->format('Y-m-d')) }}" class="{{ $campo }}" @disabled(! $fallecida) @error('fecha_fallecimiento') aria-invalid="true" aria-describedby="fecha_fallecimiento-error" @enderror>
                <p class="mt-1 text-xs text-[var(--muted)]">Si no se conoce, déjala vacía.</p>
                @error('fecha_fallecimiento')<p id="fecha_fallecimiento-error" class="{{ $error }}">{{ $message }}</p>@enderror
            </div>

            {{-- v1.3 (UHC-24): la causa, debajo de estado y fecha y a todo el ancho; el JS la muestra con «Fallecida».
                 Es dato de salud: sale solo con el permiso de la caracterización. Sin required: la obligación la decide el servidor. --}}
            @can('verCaracterizacion', $ficha)
                <div data-causa-fallecimiento @class(['sm:col-span-2', 'hidden' => ! $fallecida])>
                    <label for="causa_fallecimiento" class="{{ $etiqueta }}">Causa de fallecimiento</label>
                    <textarea id="causa_fallecimiento" name="causa_fallecimiento" rows="3" maxlength="{{ \App\Services\FichasUsuariosHc::CAUSA_MAXIMO }}" aria-describedby="causa_fallecimiento-ayuda @error('causa_fallecimiento') causa_fallecimiento-error @enderror" @error('causa_fallecimiento') aria-invalid="true" @enderror @if($ficha->estaFallecida()) placeholder="No informada" @endif class="{{ $campo }}">{{ old('causa_fallecimiento', $ficha->caracterizacion?->causa_fallecimiento) }}</textarea>
                    <p id="causa_fallecimiento-ayuda" class="mt-1 text-xs text-[var(--muted)]">Obligatoria al pasar de Viva a Fallecida. Si no se conoce, escribe «No se conoce».</p>
                    @error('causa_fallecimiento')<p id="causa_fallecimiento-error" class="{{ $error }}">{{ $message }}</p>@enderror
                </div>
            @endcan
        </fieldset>

        <fieldset>
            <legend class="mb-2 text-sm font-semibold text-[var(--text)]">Motivo de la corrección</legend>
            <label for="motivo" class="sr-only">Motivo de la corrección</label>
            <textarea id="motivo" name="motivo" rows="3" maxlength="{{ \App\Services\FichasUsuariosHc::MOTIVO_MAXIMO }}" required aria-describedby="motivo-ayuda @error('motivo') motivo-error @enderror" @error('motivo') aria-invalid="true" @enderror class="{{ $campo }}">{{ old('motivo') }}</textarea>
            <p id="motivo-ayuda" class="mt-1 text-xs text-[var(--muted)]">Escribe por qué corriges la ficha. Queda en el historial y en la auditoría (sin los valores): no escribas aquí la causa de fallecimiento ni otros datos de salud.</p>
            @error('motivo')<p id="motivo-error" class="{{ $error }}">{{ $message }}</p>@enderror
        </fieldset>

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center">
            <a href="{{ route('usuarios-hc.index') }}" class="rounded-lg px-4 py-2 text-center text-sm text-[var(--muted)]">Cancelar</a>
            <button type="submit" class="liquid-button-primary rounded-lg px-4 py-2 text-sm font-semibold">Guardar corrección</button>
        </div>
    </form>
</div>
@endsection
