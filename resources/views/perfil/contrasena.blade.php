@extends('layouts.app')
@section('titulo', 'Cambiar mi contraseña')

{{-- Formulario mínimo (PWD-05); el diseño final es PWD-09. --}}
@section('contenido')
<div class="mx-auto max-w-md">
    <h1 class="mb-6 text-lg font-semibold text-[var(--text)]">Cambiar mi contraseña</h1>
    <form method="POST" action="{{ route('perfil.contrasena.update') }}" class="space-y-4 rounded-xl bg-[var(--card)] p-5 ring-1 ring-[var(--border)]">
        @csrf
        @method('PUT')
        <div>
            <label for="password" class="block text-sm font-medium text-[var(--text)]">Contraseña nueva</label>
            <input id="password" name="password" type="password" autocomplete="new-password" required class="liquid-input mt-1 w-full text-sm">
            @error('password')<p class="mt-1 text-xs font-medium text-[var(--danger)]">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="password_confirmation" class="block text-sm font-medium text-[var(--text)]">Repite la contraseña nueva</label>
            <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required class="liquid-input mt-1 w-full text-sm">
        </div>
        <button class="liquid-button-primary rounded-lg px-4 py-2 text-sm font-semibold">Cambiar contraseña</button>
    </form>
</div>
@endsection
