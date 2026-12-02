{{-- DOC-27 (IYE-08): una estadía con su ingreso, su egreso y su historial. Sin foto (llega con IYE-13). Boceto A (José 2026-12-02). --}}
@extends('layouts.app')

@section('contenido')
@php
    $zona = config('repositorio.horario.zona');
    // Marcas del sistema: UTC en la base, hora de Colombia en pantalla. ingreso_en y egreso_en ya vienen en hora de pared.
    $sistema = fn ($hora) => $hora?->copy()->setTimezone($zona)->fechaHora();
    $persona = $estadia->usuarioHc;
    $colorEstado = match ($estadia->estado) {
        App\Models\Estadia::ACTIVA => 'text-[var(--success)] ring-[var(--success)]/40',
        App\Models\Estadia::EGRESADA => 'text-[var(--muted)] ring-[var(--border)]',
        default => 'text-[var(--danger)] ring-[var(--danger)]/40',
    };
    $campos = [
        'ingreso_en' => 'Fecha y hora de ingreso', 'sede' => 'Sede', 'procedencia' => 'Procedencia', 'comuna' => 'Comuna o corregimiento',
        'proyeccion' => 'Proyección de egreso', 'orientacion' => 'Orientación', 'condiciones' => 'Condiciones',
        'observacion_ingreso' => 'Observación del ingreso', 'egreso_en' => 'Fecha y hora de egreso', 'motivo_egreso' => 'Motivo de egreso',
        'destino' => 'Componente destino', 'observacion_egreso' => 'Observación del egreso',
        // IYE-10: al reabrir, el egreso que se quita queda completo en el historial, también quién y cuándo lo registró.
        'egreso_registrado_por' => 'Egreso registrado por', 'egreso_registrado_en' => 'Egreso registrado el',
    ];
    $acciones = [
        'corregir_ingreso' => 'Corrección del ingreso', 'corregir_egreso' => 'Corrección del egreso',
        'reabrir' => 'Reapertura', 'anular' => 'Anulación',
    ];
    $vacio = fn ($valor) => filled($valor) ? $valor : 'No informado';
    $iniciales = Illuminate\Support\Str::upper(
        Illuminate\Support\Str::substr((string) $persona?->primer_nombre, 0, 1).Illuminate\Support\Str::substr((string) $persona?->primer_apellido, 0, 1)
    );
    $activa = $estadia->estado === App\Models\Estadia::ACTIVA;
    $anulada = $estadia->estado === App\Models\Estadia::ANULADA;
    $condiciones = $estadia->respuestas->pluck('texto');
    // Los datos informados van en columnas; los que faltan, juntos en una sola línea gris.
    $ingreso = [
        'Procedencia' => $estadia->procedencia_texto,
        'Comuna o corregimiento' => $estadia->comuna_texto,
        'Proyección de egreso' => $estadia->proyeccion_texto,
        'Orientación' => $estadia->orientacion_texto,
    ];
    if (blank($estadia->comuna_texto)) {
        unset($ingreso['Comuna o corregimiento']);
    }
    $egreso = [
        'Fecha y hora' => $estadia->egreso_en?->fechaHora(),
        'Motivo' => $estadia->motivo_egreso_texto,
        'Componente destino' => $estadia->destino_texto,
    ];
    if (blank($estadia->destino_texto)) {
        unset($egreso['Componente destino']);
    }
    $faltanIngreso = collect($ingreso)->filter(fn ($v) => blank($v))->keys()
        ->when($condiciones->isEmpty(), fn ($c) => $c->push('Condiciones'))
        ->when(blank($estadia->observacion_ingreso), fn ($c) => $c->push('Observación'))
        ->map(fn ($e) => mb_strtolower($e))->implode(', ');
    $faltanEgreso = collect($egreso)->filter(fn ($v) => blank($v))->keys()
        ->when(blank($estadia->observacion_egreso), fn ($c) => $c->push('Observación'))
        ->map(fn ($e) => mb_strtolower($e))->implode(', ');
    $cifra = 'rounded-xl bg-[var(--card)] p-4 ring-1 ring-[var(--border)]';
    $etiqueta = 'text-xs font-semibold uppercase tracking-wide text-[var(--muted)]';
@endphp

<div class="mx-auto max-w-4xl">
    <nav class="mb-3 text-xs text-[var(--muted)]" aria-label="Ruta">
        <a href="{{ route('ingresos-egresos.index') }}" class="hover:text-[var(--text)]">Ingresos y egresos</a>
        <span aria-hidden="true">›</span>
        <span class="font-medium text-[var(--text)]">{{ $persona?->nombre_completo }}</span>
    </nav>

    <div class="flex flex-wrap items-start gap-4 rounded-xl bg-[var(--card)] p-5 ring-1 ring-[var(--border)]">
        <div class="grid size-16 shrink-0 place-items-center rounded-lg bg-[var(--card-soft)] text-2xl font-bold text-[var(--primary)] ring-1 ring-[var(--border)]" aria-hidden="true">{{ $iniciales ?: '?' }}</div>
        <div class="min-w-0 flex-1 basis-56">
            <h1 class="text-xl font-bold leading-tight text-[var(--text)] break-words">{{ $persona?->nombre_completo }}</h1>
            <div class="mt-2 flex flex-wrap items-center gap-1.5">
                <span class="text-sm text-[var(--muted)]">{{ $persona?->documentoLegible() }}</span>
                <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 {{ $colorEstado }}">
                    <span class="size-1.5 rounded-full bg-current"></span>{{ ucfirst($estadia->estado) }}
                </span>
            </div>
        </div>
        @if($persona && auth()->user()->can('view', $persona))
            <a href="{{ route('usuarios-hc.show', $persona) }}" class="inline-flex items-center gap-2 rounded-lg bg-[var(--primary)] px-4 py-2 text-sm font-semibold text-white shadow-sm hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--primary)]">
                <svg class="size-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 8a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM3.465 14.493a1.23 1.23 0 0 0 .41 1.412A9.957 9.957 0 0 0 10 18c2.31 0 4.438-.784 6.131-2.1.43-.333.604-.903.408-1.41a7.002 7.002 0 0 0-13.074.003Z"/></svg>
                Ver usuario HC
            </a>
        @endif
    </div>

    @if($anulada)
        <section class="mt-4 rounded-xl bg-[var(--card)] p-5 ring-1 ring-[var(--danger)]/40">
            <h2 class="mb-2 text-sm font-bold text-[var(--danger)]">Estadía anulada</h2>
            <p class="whitespace-pre-line text-sm text-[var(--text)] break-words">Motivo: {{ $vacio($estadia->motivo_anulacion) }}</p>
            <p class="mt-1 text-xs text-[var(--muted)]">{{ $quien[$estadia->anulada_por] ?? 'Sin dato' }} · {{ $sistema($estadia->anulada_en) ?? 'Sin dato' }}</p>
        </section>
    @endif

    <div class="mt-4 grid grid-cols-2 gap-3 md:grid-cols-4">
        <div class="{{ $cifra }}">
            <p class="{{ $etiqueta }}">Ingresó</p>
            <p class="mt-1 text-sm font-semibold text-[var(--text)]">{{ $estadia->ingreso_en->fechaHora() }}</p>
        </div>
        <div class="{{ $cifra }}">
            <p class="{{ $etiqueta }}">Días</p>
            <p class="mt-1 text-sm font-semibold text-[var(--text)]">{{ $estadia->dias ?? '—' }}</p>
            @unless($anulada)
                <p class="text-xs text-[var(--muted)]">{{ $activa ? 'dentro' : 'de estadía' }}</p>
            @endunless
        </div>
        <div class="{{ $cifra }}">
            <p class="{{ $etiqueta }}">Sede</p>
            <p class="mt-1 text-sm font-semibold text-[var(--text)] break-words">{{ $estadia->sede_nombre }}</p>
        </div>
        <div class="{{ $cifra }}">
            <p class="{{ $etiqueta }}">Estado</p>
            <p class="mt-1 text-sm font-semibold text-[var(--text)]">
                @if($anulada)
                    Anulada
                @elseif($activa)
                    Dentro ahora
                @else
                    Egresó el {{ $estadia->egreso_en?->format('d/m/Y') ?? 'sin fecha' }}
                @endif
            </p>
        </div>
    </div>

    <section class="mt-4 rounded-xl bg-[var(--card)] p-5 ring-1 ring-[var(--border)]">
        <h2 class="mb-4 text-sm font-bold text-[var(--text)]">Ingreso</h2>
        <dl class="grid gap-x-6 gap-y-4 sm:grid-cols-2">
            @foreach(collect($ingreso)->filter(fn ($v) => filled($v)) as $nombre => $valor)
                <div>
                    <dt class="{{ $etiqueta }}">{{ $nombre }}</dt>
                    <dd class="mt-0.5 text-sm font-medium text-[var(--text)] break-words">{{ $valor }}</dd>
                </div>
            @endforeach
            @if($condiciones->isNotEmpty())
                <div class="col-span-full">
                    <dt class="{{ $etiqueta }}">Condiciones identificadas</dt>
                    <dd class="mt-1 flex flex-wrap gap-1.5">
                        @foreach($condiciones as $texto)
                            <span class="inline-flex items-center rounded-full bg-[var(--card-soft)] px-2.5 py-0.5 text-xs font-medium text-[var(--text)] ring-1 ring-[var(--border)] break-words">{{ $texto }}</span>
                        @endforeach
                    </dd>
                </div>
            @endif
            @if(filled($estadia->observacion_ingreso))
                <div class="col-span-full">
                    <dt class="{{ $etiqueta }}">Observación</dt>
                    <dd class="mt-0.5 whitespace-pre-line break-words text-sm font-medium text-[var(--text)]">{{ $estadia->observacion_ingreso }}</dd>
                </div>
            @endif
        </dl>
        @if($faltanIngreso !== '')
            <p class="mt-4 text-sm italic text-[var(--muted)]">Sin informar: {{ $faltanIngreso }}</p>
        @endif
        <p class="mt-4 text-xs text-[var(--muted)]">Registró: {{ $quien[$estadia->registrado_por] ?? 'Sin dato' }} · {{ $sistema($estadia->created_at) }}</p>
    </section>

    @if($estadia->egreso_en)
        <section class="mt-4 rounded-xl bg-[var(--card)] p-5 ring-1 ring-[var(--border)]">
            <h2 class="mb-4 text-sm font-bold text-[var(--text)]">Egreso</h2>
            <dl class="grid gap-x-6 gap-y-4 sm:grid-cols-2">
                @foreach(collect($egreso)->filter(fn ($v) => filled($v)) as $nombre => $valor)
                    <div>
                        <dt class="{{ $etiqueta }}">{{ $nombre }}</dt>
                        <dd class="mt-0.5 text-sm font-medium text-[var(--text)] break-words">{{ $valor }}</dd>
                    </div>
                @endforeach
                @if(filled($estadia->observacion_egreso))
                    <div class="col-span-full">
                        <dt class="{{ $etiqueta }}">Observación</dt>
                        <dd class="mt-0.5 whitespace-pre-line break-words text-sm font-medium text-[var(--text)]">{{ $estadia->observacion_egreso }}</dd>
                    </div>
                @endif
            </dl>
            @if($faltanEgreso !== '')
                <p class="mt-4 text-sm italic text-[var(--muted)]">Sin informar: {{ $faltanEgreso }}</p>
            @endif
            <p class="mt-4 text-xs text-[var(--muted)]">Registró: {{ $quien[$estadia->egreso_registrado_por] ?? 'Sin dato' }} · {{ $sistema($estadia->egreso_registrado_en) ?? 'Sin dato' }}</p>
        </section>
    @else
        <section class="mt-4 rounded-xl bg-[var(--card)] px-5 py-3 ring-1 ring-[var(--border)]">
            <p class="text-sm text-[var(--muted)]"><span class="font-bold text-[var(--text)]">Egreso</span> · {{ $anulada ? 'Sin egreso: la estadía fue anulada.' : 'Sigue dentro: todavía no tiene egreso.' }}</p>
        </section>
    @endif

    <section class="mt-4">
        @if($cambios->isEmpty())
            <p class="text-sm text-[var(--muted)]">Historial · Sin cambios</p>
        @else
            <h2 class="mb-3 text-sm font-bold text-[var(--text)]">Historial</h2>
            <ul class="space-y-3">
                @foreach($cambios as $cambio)
                    {{-- Una observación larga sin espacios se corta dentro de la tarjeta (celular). --}}
                    <li class="rounded-xl bg-[var(--card)] p-4 text-sm ring-1 ring-[var(--border)] break-words">
                        <p class="font-medium text-[var(--text)]">
                            {{ $acciones[$cambio->accion] ?? ucfirst(str_replace('_', ' ', $cambio->accion)) }}@if($cambio->campo) · {{ $campos[$cambio->campo] ?? $cambio->campo }}@endif
                        </p>
                        <p class="mt-1 text-[var(--text)]">
                            <span class="text-[var(--muted)]">{{ $vacio($cambio->antes) }}</span>
                            <span aria-hidden="true">→</span><span class="sr-only">cambió a</span>
                            {{ $cambio->accion === 'reabrir' && blank($cambio->despues) ? 'Se quitó al reabrir' : $vacio($cambio->despues) }}
                        </p>
                        <p class="mt-1 text-xs text-[var(--muted)]">{{ $sistema($cambio->created_at) }} · {{ $cambio->usuario?->name ?? 'Sin dato' }}</p>
                        @if($cambio->motivo)
                            <p class="mt-1 text-xs text-[var(--muted)]">Motivo: {{ $cambio->motivo }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $cambios->links() }}</div>
        @endif
    </section>

    <a href="{{ route('ingresos-egresos.index') }}" class="mt-6 inline-flex items-center gap-2 rounded-lg bg-[var(--card)] px-4 py-2 text-sm font-semibold text-[var(--text)] shadow-sm ring-1 ring-[var(--border)] hover:bg-[var(--card-soft)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--primary)]">
        <svg class="size-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M17 10a.75.75 0 0 1-.75.75H5.612l4.158 3.96a.75.75 0 1 1-1.04 1.08l-5.5-5.25a.75.75 0 0 1 0-1.08l5.5-5.25a.75.75 0 1 1 1.04 1.08L5.612 9.25H16.25A.75.75 0 0 1 17 10Z" clip-rule="evenodd"/></svg>
        Volver a la lista
    </a>
</div>
@endsection
