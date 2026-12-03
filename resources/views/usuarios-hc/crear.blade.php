{{-- DOC-26 (UHC-08): crear una ficha. El aviso de coincidencias lo pone resources/js/usuario-hc.js. --}}
@extends('layouts.app')
@section('titulo', 'Nueva ficha')

@section('contenido')
<div class="mx-auto max-w-2xl">
    <h1 class="text-lg font-semibold text-[var(--text)]">Nueva ficha de Usuario HC</h1>
    <p class="mb-4 text-sm text-[var(--muted)]">Registra a la persona una sola vez. Mientras escribes, te avisamos si ya hay una ficha parecida.</p>

    <form method="POST" action="{{ route('usuarios-hc.store') }}" enctype="multipart/form-data" data-usuario-hc-form data-coincidencias-url="{{ route('usuarios-hc.coincidencias') }}" class="space-y-5 rounded-xl bg-[var(--card)] p-4 ring-1 ring-[var(--border)] sm:p-5">
        @csrf

        @include('usuarios-hc._identificacion')

        <div data-coincidencias aria-live="polite"></div>

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center">
            <a href="{{ route('usuarios-hc.index') }}" class="rounded-lg px-4 py-2 text-center text-sm text-[var(--muted)]">Cancelar</a>
            <button type="submit" class="liquid-button-primary rounded-lg px-4 py-2 text-sm font-semibold">Crear ficha</button>
        </div>
    </form>
</div>
@endsection
