@extends('layouts.app')
@section('titulo', 'Reporte de Seguridad CCTV')

@section('contenido')

@php($campo = 'liquid-input mt-1 text-sm')
@php($tabla = 'w-full text-sm')

{{-- DOC-33 v1.4 (§12): los mismos filtros para las cifras, el Excel y el ZIP. --}}
@php($consulta = array_filter($filtros, fn ($v) => $v !== null && $v !== ''))
@php($boton = 'rounded-md px-3 py-1.5 text-sm font-medium text-[var(--text)] ring-1 ring-[var(--border)] hover:bg-[var(--card-soft)]')

<div class="mb-4 flex flex-wrap items-center gap-3">
    <div>
        <h1 class="text-lg font-semibold text-[var(--text)]">Reporte de Seguridad CCTV</h1>
        <p class="text-sm text-[var(--muted)]">Los casos cuyo requerimiento cae en el rango y los filtros. Las cifras no cuentan los anulados.</p>
    </div>
    <div class="ml-auto flex flex-wrap gap-2">
        <a href="{{ route('admin.turnos.cctv.exportar', $consulta) }}" download
           class="liquid-button-primary rounded-md px-3 py-1.5 text-sm font-medium">Descargar Excel</a>
        @can('descargarImagenes', \App\Models\CasoCctv::class)
            <a href="{{ route('admin.turnos.cctv.imagenes', $consulta) }}" data-zip data-descarga class="{{ $boton }}">Excel + imágenes (ZIP)</a>
        @endcan
        <a href="{{ route('admin.turnos.cctv.index') }}" class="{{ $boton }}">Ver los casos</a>
    </div>
</div>

@push('scripts')
<script>
    // El ZIP puede tardar unos minutos con muchas imágenes: se avisa para que no le den otra vez.
    document.querySelectorAll('[data-zip]').forEach((enlace) => enlace.addEventListener('click', () => {
        const texto = enlace.textContent;
        enlace.textContent = 'Preparando el ZIP…';
        enlace.classList.add('pointer-events-none', 'opacity-60');
        setTimeout(() => {
            enlace.textContent = texto;
            enlace.classList.remove('pointer-events-none', 'opacity-60');
        }, 20000);
    }));
</script>
@endpush

<form method="GET" class="mb-4 flex flex-wrap items-end gap-3 rounded-lg bg-[var(--card)] p-3 ring-1 ring-[var(--border)]">
    <div>
        <label for="q" class="block text-xs font-medium text-[var(--muted)]">Buscar</label>
        <input type="search" id="q" name="q" value="{{ $filtros['q'] }}" placeholder="CCTV-12, CC, nombre, texto…" class="{{ $campo }}">
    </div>
    <div>
        <label for="estado" class="block text-xs font-medium text-[var(--muted)]">Estado</label>
        <select id="estado" name="estado" class="{{ $campo }}">
            <option value="">Todos menos anulados</option>
            @foreach($estados as $valor => $nombre)
                <option value="{{ $valor }}" @selected($filtros['estado'] === $valor)>{{ $nombre }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label for="entidad" class="block text-xs font-medium text-[var(--muted)]">Entidad</label>
        <select id="entidad" name="entidad" class="{{ $campo }}">
            <option value="">Todas</option>
            @foreach(\App\Models\CasoCctv::ENTIDADES as $valor => $nombre)
                <option value="{{ $valor }}" @selected($filtros['entidad'] === $valor)>{{ $nombre }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label for="comuna" class="block text-xs font-medium text-[var(--muted)]">Comuna</label>
        <select id="comuna" name="comuna" class="{{ $campo }}">
            <option value="">Todas</option>
            <option value="sin" @selected($filtros['comuna'] === 'sin')>Sin comuna</option>
            @foreach(config('repositorio.comunas') as $numero => $nombre)
                <option value="{{ $numero }}" @selected((string) $filtros['comuna'] === (string) $numero)>{{ $numero }} · {{ $nombre }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label for="nodo" class="block text-xs font-medium text-[var(--muted)]">Nodo</label>
        <select id="nodo" name="nodo" class="{{ $campo }}">
            <option value="">Todos</option>
            @foreach($nodos as $id => $nombre)
                <option value="{{ $id }}" @selected($filtros['nodo'] === $id)>{{ $nombre }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label for="creador" class="block text-xs font-medium text-[var(--muted)]">Registró</label>
        <select id="creador" name="creador" class="{{ $campo }}">
            <option value="">Todos</option>
            @foreach($opcionesCreador as $clave => $nombre)
                <option value="{{ $clave }}" @selected((string) request('creador') === (string) $clave)>{{ $nombre }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label for="desde" class="block text-xs font-medium text-[var(--muted)]">Desde</label>
        <input type="date" id="desde" name="desde" value="{{ $desde }}" class="{{ $campo }}">
    </div>
    <div>
        <label for="hasta" class="block text-xs font-medium text-[var(--muted)]">Hasta</label>
        <input type="date" id="hasta" name="hasta" value="{{ $hasta }}" class="{{ $campo }}">
    </div>
    <button class="liquid-button-primary rounded-md px-3 py-1.5 text-sm font-medium">Filtrar</button>
    <a href="{{ route('admin.turnos.cctv.reporte') }}" class="text-sm text-[var(--muted)] hover:text-[var(--text)]">Limpiar</a>
</form>

@error('hasta')<p class="mb-3 text-sm text-red-600">La fecha «Hasta» no puede ser anterior a «Desde».</p>@enderror
@error('zip')<div class="liquid-alert liquid-alert-error mb-4 text-sm">{{ $message }}</div>@enderror

<div class="mb-4 grid grid-cols-2 gap-3 md:grid-cols-4">
    <div class="rounded-lg bg-[var(--card)] p-3 ring-1 ring-[var(--border)]">
        <p class="text-xs text-[var(--muted)]">Casos del rango</p>
        <p class="text-2xl font-semibold text-[var(--text)]">{{ $resumen['total'] }}</p>
    </div>
    @foreach($resumen['estados'] as $nombre => $cantidad)
        <div class="rounded-lg bg-[var(--card)] p-3 ring-1 ring-[var(--border)]">
            <p class="text-xs text-[var(--muted)]">{{ $nombre }}</p>
            <p class="text-2xl font-semibold text-[var(--text)]">{{ $cantidad }}</p>
        </div>
    @endforeach
</div>

<div class="mb-4 rounded-lg bg-[var(--card)] p-4 ring-1 ring-[var(--border)]">
    <h2 class="mb-2 text-sm font-semibold text-[var(--text)]">Tiempo de respuesta</h2>
    @if($resumen['tiempos'])
        <table class="{{ $tabla }}">
            @foreach($resumen['tiempos'] as $nombre => $valor)
                <tr class="border-t border-[var(--border)] first:border-0">
                    <td class="py-1.5 text-[var(--muted)]">{{ $nombre }}</td>
                    <td class="py-1.5 text-right font-medium text-[var(--text)]">{{ $valor }}</td>
                </tr>
            @endforeach
        </table>
        <p class="mt-2 text-xs text-[var(--muted)]">Solo cuentan los casos ya atendidos; un caso abierto sigue corriendo.</p>
    @else
        <p class="text-sm text-[var(--muted)]">Ningún caso del rango se ha atendido todavía.</p>
    @endif
</div>

<div class="grid gap-4 md:grid-cols-2">
    @foreach(['Por entidad' => $resumen['entidades'], 'Por comuna' => $resumen['comunas']] as $titulo => $cifras)
        <div class="rounded-lg bg-[var(--card)] p-4 ring-1 ring-[var(--border)]">
            <h2 class="mb-2 text-sm font-semibold text-[var(--text)]">{{ $titulo }}</h2>
            <table class="{{ $tabla }}">
                @forelse($cifras as $nombre => $cantidad)
                    <tr class="border-t border-[var(--border)] first:border-0">
                        <td class="py-1.5 text-[var(--text)]">{{ $nombre }}</td>
                        <td class="py-1.5 text-right font-medium text-[var(--text)]">{{ $cantidad }}</td>
                    </tr>
                @empty
                    <tr><td class="py-1.5 text-[var(--muted)]">Sin casos en el rango.</td></tr>
                @endforelse
            </table>
        </div>
    @endforeach
</div>

@endsection
