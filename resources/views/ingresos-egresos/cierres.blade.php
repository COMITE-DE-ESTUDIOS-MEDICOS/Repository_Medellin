{{-- DOC-30 (CIE-05): los cierres de mes del componente, tabla de Filament dentro de Documenta. --}}
@extends('layouts.app')
@section('titulo', 'Cierres')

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

<div class="mb-4">
    <h1 class="text-lg font-semibold text-[var(--text)]">Cierres</h1>
    <p class="text-sm text-[var(--muted)]">Los meses que se cerraron en cada sede, con su archivo guardado.</p>
</div>

@livewire(\App\Livewire\IngresosEgresos\Cierres::class)

@endsection
