@extends('layouts.app')
@section('titulo', 'Caso '.$caso->codigo())

@section('contenido')

@php
    $fila = 'grid gap-1 py-2 sm:grid-cols-3';
    $dt = 'text-xs font-medium uppercase tracking-wide text-[var(--muted)]';
    $dd = 'text-sm text-[var(--text)] sm:col-span-2 whitespace-pre-line';
    $color = ['abierto' => 'var(--warning)', 'atendido' => 'var(--success)', 'cerrado' => 'var(--muted)', 'anulado' => 'var(--danger)'][$caso->estado];
    $nombres = ['soporte' => 'Soporte', 'evidencia1' => 'Evidencia 1', 'evidencia2' => 'Evidencia 2', 'evidencia3' => 'Evidencia 3'];
@endphp

<div class="mb-4 flex flex-wrap items-center gap-3 text-sm text-[var(--muted)]">
    <a href="{{ route('admin.turnos.cctv.index') }}" class="hover:text-[var(--text)]">Seguridad CCTV</a>
    <span>/</span>
    <span class="font-medium text-[var(--text)]">{{ $caso->codigo() }}</span>
    <span class="rounded-full px-2 py-0.5 text-xs font-semibold ring-1" style="color: {{ $color }}; --tw-ring-color: {{ $color }}">{{ $caso->motivo_cierre_sin_enlace ? 'Cerrado sin enlace' : ucfirst($caso->estado) }}</span>

    <div class="ml-auto flex flex-wrap gap-2">
        @can('update', $caso)
            <a href="{{ route('admin.turnos.cctv.edit', $caso) }}" class="liquid-button-primary rounded-md px-3 py-1.5 text-sm font-medium">Corregir</a>
        @endcan
        @can('cerrar', $caso)
            <form method="POST" action="{{ route('admin.turnos.cctv.cerrar', $caso) }}"
                  onsubmit="return confirm('¿Cerrar {{ $caso->codigo() }}? Ya no se podrá corregir.')">
                @csrf @method('PATCH')
                <button class="rounded-md px-3 py-1.5 text-sm font-medium text-[var(--text)] ring-1 ring-[var(--border)]">Cerrar caso</button>
            </form>
        @endcan
    </div>
</div>

@if(session('exito'))
    <div class="liquid-alert liquid-alert-success mb-4 text-sm">{{ session('exito') }}</div>
@endif

<div class="grid gap-6 lg:grid-cols-3">
    <dl class="divide-y divide-[var(--border)] rounded-lg bg-[var(--card)] px-4 py-2 ring-1 ring-[var(--border)] sm:px-6 lg:col-span-2">
        <div class="{{ $fila }}"><dt class="{{ $dt }}">Registrado por</dt><dd class="{{ $dd }}">{{ $caso->creador?->name ?? '—' }} · {{ $caso->created_at->fechaHora() }}</dd></div>
        <div class="{{ $fila }}"><dt class="{{ $dt }}">Quién lo pide</dt><dd class="{{ $dd }}">{{ $caso->entidadLegible() }}</dd></div>
        <div class="{{ $fila }}"><dt class="{{ $dt }}">Inicio del tiempo</dt><dd class="{{ $dd }}">{{ $caso->requerido_at->fechaHora() }}</dd></div>
        <div class="{{ $fila }}"><dt class="{{ $dt }}">Descripción</dt><dd class="{{ $dd }}">{{ $caso->descripcion }}</dd></div>
        <div class="{{ $fila }}"><dt class="{{ $dt }}">Ubicación</dt><dd class="{{ $dd }}">{{ $caso->ubicacion }}</dd></div>
        <div class="{{ $fila }}"><dt class="{{ $dt }}">Punto crítico</dt><dd class="{{ $dd }}">{{ $caso->puntoLegible() }}</dd></div>
        <div class="{{ $fila }}"><dt class="{{ $dt }}">Comuna</dt><dd class="{{ $dd }}">{{ $caso->nombreComuna() }}</dd></div>
        <div class="{{ $fila }}"><dt class="{{ $dt }}">Se le pasó a</dt><dd class="{{ $dd }}">{{ $caso->asignado?->nombre ?? 'Sin asignar' }}</dd></div>
        <div class="{{ $fila }}"><dt class="{{ $dt }}">Nodo</dt><dd class="{{ $dd }}">{{ $caso->nodo?->nombre ?? 'Sin nodo' }}</dd></div>
        <div class="{{ $fila }}">
            <dt class="{{ $dt }}">Quién lo atendió</dt>
            <dd class="{{ $dd }}">
                @if($caso->nombre)
                    {{ $caso->nombre }} · CC {{ $caso->cedula }}{{ $caso->cargo ? ' · '.$caso->cargo : '' }}
                    <span class="block text-xs text-[var(--muted)]">{{ $caso->nodo?->nombre }}</span>
                @elseif($caso->atendido_at)
                    Atendido desde la oficina
                @else
                    <span class="text-[var(--muted)]">Todavía nadie: el caso está abierto.</span>
                @endif
            </dd>
        </div>
        <div class="{{ $fila }}">
            <dt class="{{ $dt }}">Tiempo de respuesta</dt>
            <dd class="{{ $dd }}">
                @if($caso->atendido_at)
                    Atendido el {{ $caso->atendido_at->fechaHora() }} ·
                @else
                    Lleva
                @endif
                <span class="font-semibold">{{ $caso->tiempoLegible() }}</span>
            </dd>
        </div>
        <div class="{{ $fila }}"><dt class="{{ $dt }}">¿Se hizo la derivación?</dt><dd class="{{ $dd }}">{{ $caso->derivacionLegible() }}</dd></div>
        @if($caso->justificacion)
            <div class="{{ $fila }}"><dt class="{{ $dt }}">Justificación</dt><dd class="{{ $dd }}">{{ $caso->justificacion }}</dd></div>
        @endif
        @if($caso->cerrado_at)
            <div class="{{ $fila }}"><dt class="{{ $dt }}">Cerrado por</dt><dd class="{{ $dd }}">{{ $caso->cerrador?->name ?? '—' }} · {{ $caso->cerrado_at->fechaHora() }}</dd></div>
        @endif
        @if($caso->motivo_cierre_sin_enlace)
            <div class="{{ $fila }}"><dt class="{{ $dt }}">Cerrado sin enlace</dt><dd class="{{ $dd }}">{{ $caso->motivo_cierre_sin_enlace }}</dd></div>
        @endif
        @if($caso->anulado_at)
            <div class="{{ $fila }}"><dt class="{{ $dt }}">Anulado por</dt><dd class="{{ $dd }}">{{ $caso->anulador?->name ?? '—' }} · {{ $caso->anulado_at->fechaHora() }}<span class="mt-1 block text-xs text-[var(--muted)]">Motivo: {{ $caso->motivo_anulacion }}</span></dd></div>
        @endif
    </dl>

    <div class="space-y-4">
        @can('verImagenes', $caso)
            <section class="space-y-3">
                <h2 class="text-sm font-semibold text-[var(--text)]">Imágenes</h2>
                @foreach($archivos as $campo => $documento)
                    @php($n = $campo === 'soporte' ? null : (int) substr($campo, -1))
                    <x-tarjeta-evidencia :nombre="$nombres[$campo]" :documento="$documento" :n="$n"
                        :ver="$documento ? route('admin.turnos.cctv.archivo', [$caso, $campo]) : null"
                        :accion="$n && ! $documento && auth()->user()->can('cargarEvidencia', $caso) ? route('admin.turnos.cctv.evidencia', [$caso, $n]) : null"
                        sello="Seguridad CCTV" />
                @endforeach
            </section>
        @endcan

        @can('cerrarSinEnlace', $caso)
            <details class="rounded-lg bg-[var(--card)] ring-1 ring-[var(--border)]" @if($errors->cierreSinEnlace->any()) open @endif>
                <summary class="cursor-pointer px-4 py-3 text-sm font-semibold text-[var(--text)]">Cerrar sin enlace</summary>
                <form method="POST" action="{{ route('admin.turnos.cctv.cerrar-sin-enlace', $caso) }}" class="space-y-3 border-t border-[var(--border)] p-4"
                      onsubmit="return confirm('¿Cerrar {{ $caso->codigo() }} sin enlace? Ya no se podrá corregir.')">
                    @csrf @method('PATCH')
                    <p class="text-xs text-[var(--muted)]">Para un caso que se resolvió sin que nadie enviara la atención por el enlace. Pasa directo a Cerrado y queda en la auditoría.</p>

                    <div>
                        <label for="atendido_at" class="block text-sm font-medium text-[var(--text)]">Hora de respuesta *</label>
                        <input id="atendido_at" name="atendido_at" type="datetime-local" required class="liquid-input w-full text-sm"
                               max="{{ now()->format('Y-m-d\TH:i') }}" min="{{ $caso->requerido_at->format('Y-m-d\TH:i') }}" value="{{ old('atendido_at', now()->format('Y-m-d\TH:i')) }}">
                        @error('atendido_at', 'cierreSinEnlace')<p class="text-xs text-[var(--danger)]">{{ $message }}</p>@enderror
                    </div>

                    <div data-asignado data-consulta="{{ route('admin.turnos.cctv.persona') }}" data-csrf="{{ csrf_token() }}">
                        <label for="cedula" class="block text-sm font-medium text-[var(--text)]">Cédula de quien lo atendió (opcional)</label>
                        <input id="cedula" name="cedula" type="text" inputmode="numeric" maxlength="20" autocomplete="off"
                               value="{{ old('cedula', $caso->asignado?->documento) }}" class="liquid-input w-full text-sm">
                        <p data-asignado-nombre aria-live="polite" class="mt-1 text-sm font-medium text-[var(--text)]">{{ $caso->asignado?->nombre }}</p>
                        <p class="text-xs text-[var(--muted)]">Persona de campo activa de este componente; no tiene que estar en turno. Vacía: «Atendido desde la oficina».</p>
                        @error('cedula', 'cierreSinEnlace')<p class="text-xs text-[var(--danger)]">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="motivo_cierre" class="block text-sm font-medium text-[var(--text)]">Motivo *</label>
                        <textarea id="motivo_cierre" name="motivo_cierre_sin_enlace" rows="3" required maxlength="1000" class="liquid-input w-full text-sm">{{ old('motivo_cierre_sin_enlace') }}</textarea>
                        <p class="text-xs text-[var(--muted)]">Por qué se cierra sin el enlace.</p>
                        @error('motivo_cierre_sin_enlace', 'cierreSinEnlace')<p class="text-xs text-[var(--danger)]">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="derivacion_realizada" class="block text-sm font-medium text-[var(--text)]">¿Se hizo la derivación? *</label>
                        <select id="derivacion_realizada" name="derivacion_realizada" required class="liquid-input w-full text-sm">
                            <option value="">Elige una respuesta…</option>
                            <option value="si" @selected(old('derivacion_realizada') === 'si')>Sí</option>
                            <option value="no" @selected(old('derivacion_realizada') === 'no')>No</option>
                        </select>
                        @error('derivacion_realizada', 'cierreSinEnlace')<p class="text-xs text-[var(--danger)]">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="justificacion" class="block text-sm font-medium text-[var(--text)]">Justificación en caso de no cumplir (opcional)</label>
                        <textarea id="justificacion" name="justificacion" rows="2" maxlength="5000" class="liquid-input w-full text-sm">{{ old('justificacion') }}</textarea>
                        @error('justificacion', 'cierreSinEnlace')<p class="text-xs text-[var(--danger)]">{{ $message }}</p>@enderror
                    </div>

                    <button class="liquid-button-primary rounded-md px-3 py-1.5 text-sm font-medium">Cerrar sin enlace</button>
                </form>
            </details>
            @include('admin.seguridad-cctv._buscar-persona')
        @endcan

        @can('anular', $caso)
            <details class="rounded-lg bg-[var(--card)] ring-1 ring-[var(--danger)]" @if($errors->has('motivo')) open @endif>
                <summary class="cursor-pointer px-4 py-3 text-sm font-semibold text-[var(--danger)]">Anular el caso</summary>
                <form method="POST" action="{{ route('admin.turnos.cctv.anular', $caso) }}" class="space-y-3 border-t border-[var(--border)] p-4">
                    @csrf @method('PATCH')
                    <p class="text-xs text-[var(--muted)]">El caso no se borra: queda anulado, sale de los reportes y la acción queda en la auditoría.</p>
                    <label for="motivo" class="block text-sm font-medium text-[var(--text)]">Motivo *</label>
                    <textarea id="motivo" name="motivo" rows="3" required maxlength="500" class="liquid-input w-full text-sm">{{ old('motivo') }}</textarea>
                    @error('motivo')<p class="text-xs text-[var(--danger)]">{{ $message }}</p>@enderror
                    <button class="rounded-md px-3 py-1.5 text-sm font-medium text-[var(--danger)] ring-1 ring-[var(--danger)]">Anular</button>
                </form>
            </details>
        @endcan
    </div>
</div>
@endsection
