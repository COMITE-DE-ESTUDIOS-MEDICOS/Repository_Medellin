{{--
    Aviso de archivo que no se pudo abrir (CA-44). Sale con sesión y también en
    la vía pública, así que usa el marco público y no muestra datos; solo recibe a dónde volver.
    El tema sigue al del equipo, en claro y oscuro.
--}}
@extends('publico._base')

@section('contenido')
    <div class="text-center">
        <p role="alert" class="text-base font-medium text-[var(--text)]">
            No se pudo abrir el archivo. Inténtalo de nuevo en un momento.
        </p>

        @if ($volver)
            {{-- _top: la vista previa va dentro de un marco y «Volver» no puede
                 meter la ficha dentro de sí misma. --}}
            <a href="{{ $volver }}" target="_top"
               class="mt-6 inline-flex min-h-11 w-full items-center justify-center rounded-lg bg-[var(--primary)] px-5 text-sm font-semibold text-white transition hover:bg-[var(--primary-hover)] sm:w-auto">
                Volver
            </a>
        @else
            <p class="mt-4 text-sm text-[var(--muted)]">Puedes cerrar esta pestaña.</p>
        @endif
    </div>
@endsection
