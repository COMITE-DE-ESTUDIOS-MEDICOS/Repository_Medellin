@extends('layouts.app')
@section('titulo', 'Cambiar mi contraseña')

@php
    // Con la marca no hay a dónde más ir: sin menú, solo «Cerrar sesión».
    $obligatorio = (bool) auth()->user()->debe_cambiar_password;
    $campo = 'liquid-input mt-1 w-full text-sm';
    $etiqueta = 'block text-sm font-medium text-[var(--text)]';
@endphp

@if($obligatorio)
    @section('sin_menu', '1')
@endif

@section('contenido')
<div class="mx-auto max-w-md">
    @if($obligatorio)
        <div class="mb-4 flex justify-end">
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="text-sm font-semibold text-[var(--muted)] hover:text-[var(--text)] hover:underline">Cerrar sesión</button>
            </form>
        </div>
        <h1 class="mb-2 text-lg font-semibold text-[var(--text)]">Antes de seguir, ponte una contraseña propia.</h1>
        <p class="mb-6 text-sm text-[var(--muted)]">La que tienes es temporal.</p>
    @else
        <a href="{{ route('perfil.edit') }}" class="mb-4 inline-block text-sm font-semibold text-[var(--primary)] hover:underline">&larr; Volver a mi perfil</a>
        <h1 class="mb-6 text-lg font-semibold text-[var(--text)]">Cambiar mi contraseña</h1>
    @endif

    <form method="POST" action="{{ route('perfil.contrasena.update') }}" class="space-y-4 rounded-xl bg-[var(--card)] p-5 ring-1 ring-[var(--border)]">
        @csrf
        @method('PUT')
        <div>
            <label for="password" class="{{ $etiqueta }}">Contraseña nueva</label>
            <input id="password" name="password" type="password" autocomplete="new-password" required class="{{ $campo }}">
            <p class="mt-1 text-xs text-[var(--muted)]">Mínimo 10 caracteres. No puede ser tu número de cédula.</p>
            @error('password')<p class="mt-1 text-xs font-medium text-[var(--danger)]">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="password_confirmation" class="{{ $etiqueta }}">Confirmar contraseña</label>
            <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required class="{{ $campo }}">
        </div>
        <button class="liquid-button-primary w-full rounded-lg px-4 py-2 text-sm font-semibold sm:w-auto">Cambiar contraseña</button>
    </form>
</div>
@endsection
