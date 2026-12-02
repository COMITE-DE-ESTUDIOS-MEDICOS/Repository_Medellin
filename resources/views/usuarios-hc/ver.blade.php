{{-- DOC-26 (UHC-11): la ficha. Identificación, foto y estado vital para todo rol; edad, caracterización e historial solo con verCaracterizacion (CA-16).
     Arriba la persona (foto o iniciales, nombre, estado en chips); abajo «Identificación» y «Atención» (boceto A, José 2026-12-01). --}}
@extends('layouts.app')
@section('titulo', 'Ficha de '.$ficha->nombre_completo)

@section('contenido')
@php
    $vacio = fn ($valor) => filled($valor) ? $valor : null;
    $sinDocumento = $ficha->tipo_documento === App\Models\UsuarioHc::SIN_DOCUMENTO || $ficha->numero_documento === null;
    $iniciales = Illuminate\Support\Str::upper(
        Illuminate\Support\Str::substr((string) $ficha->primer_nombre, 0, 1).Illuminate\Support\Str::substr((string) $ficha->primer_apellido, 0, 1)
    );
    // DOC-27 (plan D1): de la estadía activa solo sale el nombre del componente.
    $activaEn = $ficha->relationLoaded('estadiaActiva') ? $ficha->estadiaActiva?->componente?->nombre : null;
    $puedeVerCaracterizacion = auth()->user()?->can('verCaracterizacion', $ficha);
    $identificacion = [
        'Tipo de documento' => $ficha->tipo_documento_texto,
        'Número de documento' => $sinDocumento ? null : $ficha->numero_documento,
        'Número de ficha' => $ficha->numero_ficha,
        'Alias' => $ficha->alias,
    ];
@endphp

<div class="mx-auto max-w-4xl">
    <nav class="mb-3 text-xs text-[var(--muted)]" aria-label="Ruta">
        <a href="{{ route('usuarios-hc.index') }}" class="hover:text-[var(--text)]">Usuarios HC</a>
        <span aria-hidden="true">›</span>
        <span class="font-medium text-[var(--text)]">{{ $ficha->nombre_completo }}</span>
    </nav>

    {{-- La persona --}}
    <div class="flex flex-wrap items-start gap-5 rounded-xl bg-[var(--card)] p-5 ring-1 ring-[var(--border)]">
        @if($ficha->foto_id && $ficha->foto)
            <img src="{{ route('usuarios-hc.foto', $ficha) }}" alt="Foto de {{ $ficha->nombre_completo }}" class="h-28 w-24 shrink-0 rounded-lg object-cover ring-1 ring-[var(--border)]">
        @else
            <div class="grid h-28 w-24 shrink-0 place-items-center rounded-lg bg-[var(--card-soft)] text-3xl font-bold text-[var(--primary)] ring-1 ring-[var(--border)]" aria-hidden="true">{{ $iniciales ?: '?' }}</div>
        @endif

        <div class="flex min-w-0 flex-1 basis-64 flex-col gap-2">
            <div>
                <h1 class="text-xl font-bold leading-tight text-[var(--text)]">{{ $ficha->nombre_completo }}</h1>
                <p class="text-sm text-[var(--muted)]">{{ filled($ficha->alias) ? '«'.$ficha->alias.'»' : 'Sin alias' }}</p>
            </div>

            <div class="flex flex-wrap gap-1.5">
                @if($ficha->estaFallecida())
                    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold text-[var(--danger)] ring-1 ring-[var(--danger)]/40">
                        <span class="size-1.5 rounded-full bg-current"></span>Fallecida @if($ficha->fecha_fallecimiento)· {{ $ficha->fecha_fallecimiento->format('d/m/Y') }}@endif
                    </span>
                @else
                    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold text-[var(--success)] ring-1 ring-[var(--success)]/40">
                        <span class="size-1.5 rounded-full bg-current"></span>Viva
                    </span>
                @endif
                @if($activaEn)
                    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold text-[var(--primary)] ring-1 ring-[var(--primary)]/40">
                        <span class="size-1.5 rounded-full bg-current"></span>Activa en {{ $activaEn }}
                    </span>
                @endif
                <span class="inline-flex items-center rounded-full bg-[var(--card-soft)] px-2.5 py-0.5 text-xs font-medium text-[var(--text)] ring-1 ring-[var(--border)]">{{ $ficha->documentoLegible() }}</span>
            </div>

            <p class="text-xs text-[var(--muted)]">
                Registrada en {{ $ficha->componenteRegistro?->nombre ?? 'No informado' }}
                @if($ficha->updated_at) · Última actualización: {{ $ficha->updated_at->fechaHora() }}@endif
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            @if($puedeVerCaracterizacion)
                <a href="{{ route('usuarios-hc.caracterizacion', $ficha) }}" class="rounded-lg px-4 py-2 text-sm font-semibold text-[var(--text)] ring-1 ring-[var(--border)] hover:bg-[var(--card-soft)]">Caracterización</a>
                <a href="{{ route('usuarios-hc.historial', $ficha) }}" class="rounded-lg px-4 py-2 text-sm font-semibold text-[var(--text)] ring-1 ring-[var(--border)] hover:bg-[var(--card-soft)]">Historial</a>
            @endif
            @can('update', $ficha)
                <a href="{{ route('usuarios-hc.edit', $ficha) }}" class="liquid-button-primary rounded-lg px-4 py-2 text-sm font-semibold">Corregir</a>
            @endcan
        </div>
    </div>

    <div class="mt-4 grid gap-4 md:grid-cols-5">
        <section class="rounded-xl bg-[var(--card)] p-5 ring-1 ring-[var(--border)] md:col-span-3">
            <h2 class="mb-4 text-sm font-bold text-[var(--text)]">Identificación</h2>
            <dl class="grid gap-x-6 gap-y-4 sm:grid-cols-2">
                @foreach($identificacion as $etiqueta => $valor)
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-[var(--muted)]">{{ $etiqueta }}</dt>
                        <dd class="mt-0.5 text-sm {{ $vacio($valor) ? 'font-medium text-[var(--text)]' : 'italic text-[var(--muted)]' }}">{{ $vacio($valor) ?? 'No informado' }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>

        <section class="rounded-xl bg-[var(--card)] p-5 ring-1 ring-[var(--border)] md:col-span-2">
            <h2 class="mb-4 text-sm font-bold text-[var(--text)]">Atención</h2>
            <dl class="grid gap-x-6 gap-y-4 sm:grid-cols-2 md:grid-cols-1 lg:grid-cols-2">
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-[var(--muted)]">Estado vital</dt>
                    <dd class="mt-0.5 text-sm font-medium text-[var(--text)]">
                        @if($ficha->estaFallecida())
                            Fallecida @if($ficha->fecha_fallecimiento)· {{ $ficha->fecha_fallecimiento->format('d/m/Y') }}@endif
                        @else
                            Viva
                        @endif
                    </dd>
                </div>
                @if($puedeVerCaracterizacion)
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-[var(--muted)]">Edad</dt>
                        <dd class="mt-0.5 text-sm {{ $ficha->edad === App\Models\CaracterizacionUsuarioHc::SIN_INFORMACION ? 'italic text-[var(--muted)]' : 'font-medium text-[var(--text)]' }}">{{ $ficha->edad }}</dd>
                    </div>
                @endif
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-[var(--muted)]">Registrada en</dt>
                    <dd class="mt-0.5 text-sm font-medium text-[var(--text)]">{{ $ficha->componenteRegistro?->nombre ?? 'No informado' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-[var(--muted)]">Ahora está en</dt>
                    <dd class="mt-0.5 text-sm {{ $activaEn ? 'font-medium text-[var(--text)]' : 'italic text-[var(--muted)]' }}">{{ $activaEn ?? 'Sin estadía activa' }}</dd>
                </div>
                {{-- v1.3: la causa al final, a todo el ancho y separada, para no dejar huecos en la cuadrícula. Dato de salud: solo con permiso. --}}
                @if($puedeVerCaracterizacion && $ficha->estaFallecida())
                    @php($causa = $ficha->caracterizacion?->causa_fallecimiento)
                    <div class="col-span-full border-t border-[var(--border)] pt-4">
                        <dt class="text-xs font-semibold uppercase tracking-wide text-[var(--muted)]">Causa de fallecimiento</dt>
                        <dd class="mt-0.5 whitespace-pre-line break-words text-sm {{ filled($causa) ? 'font-medium text-[var(--text)]' : 'italic text-[var(--muted)]' }}">{{ filled($causa) ? $causa : 'No informada' }}</dd>
                    </div>
                @endif
            </dl>
        </section>
    </div>

    <a href="{{ route('usuarios-hc.index') }}" class="mt-4 inline-block text-sm text-[var(--muted)] hover:text-[var(--text)]">Volver a la lista</a>
</div>
@endsection
