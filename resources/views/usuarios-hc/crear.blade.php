{{-- DOC-26 (UHC-07): formulario mínimo para probar el servidor. UHC-08 lo completa (aviso de coincidencias, número que se oculta con «Sin documento», foto, estilos). --}}
@extends('layouts.app')
@section('titulo', 'Nueva ficha')

@section('contenido')
<div class="mx-auto max-w-2xl">
    <h1 class="mb-4 text-lg font-semibold text-[var(--text)]">Nueva ficha de Usuario HC</h1>

    <form method="POST" action="{{ route('usuarios-hc.store') }}" class="space-y-4 rounded-xl bg-[var(--card)] p-5 ring-1 ring-[var(--border)]">
        @csrf

        @include('usuarios-hc._identificacion')

        <div class="flex gap-3">
            <button type="submit" class="liquid-button-primary rounded-lg px-4 py-2 text-sm font-semibold">Crear ficha</button>
            <a href="{{ route('usuarios-hc.index') }}" class="rounded-lg px-4 py-2 text-sm text-[var(--muted)]">Cancelar</a>
        </div>
    </form>
</div>
@endsection
