{{-- DOC-26 (UHC-07/08): el aviso de coincidencias. Solo identificación, nunca caracterización ni historial (CA-21).
     $bloquean: las fichas con el mismo tipo y número de documento o la misma ficha; con ellas no se puede guardar (CA-06). --}}
@php $bloquean ??= []; @endphp
@if($fichas->isNotEmpty())
    <div @class([
        'rounded-lg p-3 text-sm ring-1',
        'ring-[var(--danger)]' => $bloquean !== [],
        'ring-[var(--border)]' => $bloquean === [],
    ]) role="status">
        @if($bloquean !== [])
            <p class="font-medium text-[var(--danger)]">Ya existe una ficha con ese documento o ese número de ficha, así que no se puede crear otra. Revisa el dato o busca a la persona en la lista.</p>
        @else
            <p class="font-medium text-[var(--text)]">Ya hay fichas parecidas. Revisa que no sea la misma persona; igual puedes crear la ficha.</p>
        @endif
        <ul class="mt-2 space-y-1 text-[var(--muted)]">
            @foreach($fichas as $f)
                <li>
                    <span class="text-[var(--text)]">{{ $f->nombre_completo }}</span>
                    · {{ $f->documentoLegible() }}
                    @if($f->numero_ficha) · ficha {{ $f->numero_ficha }} @endif
                    · registrada en {{ $f->componenteRegistro?->nombre ?? '—' }}
                    @if(in_array($f->id, $bloquean, true))
                        <span class="font-medium text-[var(--danger)]">(mismo dato: no deja guardar)</span>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
@endif
