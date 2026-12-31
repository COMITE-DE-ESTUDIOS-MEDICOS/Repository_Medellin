{{-- DOC-30 (CIE-05, CA-24): el historial de un mes de una sede, solo lectura y sin valores. --}}
<ol class="space-y-3 text-sm">
    @foreach ($eventos as $evento)
        <li class="rounded-lg border border-[var(--border)] bg-[var(--card)] p-3">
            <p class="text-xs text-[var(--muted)]">{{ $evento['cuando'] }}</p>
            <p class="font-medium text-[var(--text)]">{{ $evento['titulo'] }}</p>
            @if ($evento['detalle'])
                <p class="text-[var(--muted)]">{{ $evento['detalle'] }}</p>
            @endif
        </li>
    @endforeach
</ol>
