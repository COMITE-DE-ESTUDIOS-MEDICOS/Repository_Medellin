{{-- DOC-26 (UHC-14): el formulario de la caracterización. Los estilos y scripts de Filament los carga la página. --}}
<div class="space-y-4">
    @if($avisoRevision !== '')
        <div role="alert" class="rounded-xl border-2 border-[var(--danger)] bg-[var(--card)] p-4">
            <p class="text-sm font-semibold text-[var(--danger)]">No se guardó: recarga la caracterización</p>
            <p class="mt-1 text-sm text-[var(--text)]">{{ $avisoRevision }}</p>
            <p class="mt-1 text-xs text-[var(--muted)]">Al recargar verás los datos como están guardados ahora y se pierde lo que escribiste aquí.</p>
            <a href="{{ route('usuarios-hc.caracterizacion', $ficha) }}" class="liquid-button-primary mt-3 inline-block rounded-lg px-4 py-2 text-sm font-semibold">Recargar la caracterización</a>
        </div>
    @endif

    @unless($puedeEditar)
        <p class="rounded-lg bg-[var(--card)] p-3 text-sm text-[var(--muted)] ring-1 ring-[var(--border)]">Puedes ver estos datos, pero no cambiarlos.</p>
    @endunless

    {{ $this->form }}

    @if($puedeEditar)
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
            {{ $this->guardarAction }}
            <a href="{{ route('usuarios-hc.index') }}" class="rounded-lg px-4 py-2 text-center text-sm text-[var(--muted)]">Volver a la lista</a>
        </div>
    @endif

    <x-filament-actions::modals />
</div>
