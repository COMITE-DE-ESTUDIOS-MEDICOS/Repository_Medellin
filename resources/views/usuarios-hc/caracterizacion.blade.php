{{-- DOC-26 (UHC-14): la caracterización, una sola pantalla (Livewire + Filament dentro del layout de Documenta). --}}
@extends('layouts.app')
@section('titulo', 'Caracterización')

{{-- Solo en esta página: los estilos y scripts de las piezas de Filament. --}}
@push('estilos')
    @filamentStyles
    @vite('resources/css/filament.css')
@endpush

@push('scripts')
    @filamentScripts
    @livewire('notifications')
@endpush

@section('contenido')
{{-- A todo el ancho del layout: en pantallas grandes las secciones van de a dos (ver Caracterizacion::SECCIONES). --}}
<div>
    <h1 class="text-lg font-semibold text-[var(--text)]">Caracterización de {{ $ficha->nombre_completo }}</h1>
    <p class="text-sm text-[var(--muted)]">Datos sociales y de salud de la persona. Todo es opcional: puedes llenarlo poco a poco.</p>
    <p class="mb-4 mt-1 text-xs text-[var(--muted)]">
        Registrada en {{ $ficha->componenteRegistro?->nombre ?? '—' }}@if($ficha->updated_at) · Última actualización: {{ $ficha->updated_at->fechaHora() }}@endif
    </p>

    <livewire:usuarios-hc.caracterizacion :ficha-id="$ficha->id" />
</div>
@endsection
