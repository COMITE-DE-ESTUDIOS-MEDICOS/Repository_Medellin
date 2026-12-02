{{-- DOC-27 (IYE-05): la lista de estadías, tabla de Filament dentro de Documenta. --}}
@extends('layouts.app')
@section('titulo', 'Ingresos y egresos')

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
    <h1 class="text-lg font-semibold text-[var(--text)]">Ingresos y egresos</h1>
    <p class="text-sm text-[var(--muted)]">Quién está dentro de cada sede, desde cuándo y cuándo salió.</p>
</div>

@livewire(\App\Livewire\IngresosEgresos\Estadias::class)

@can('viewAny', \App\Models\Sede::class)
    <div class="mt-6">@livewire(\App\Livewire\IngresosEgresos\Sedes::class)</div>
@endcan

@endsection
