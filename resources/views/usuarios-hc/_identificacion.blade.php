{{-- DOC-26: los campos de identificación, comunes a crear (UHC-07/08) y corregir (UHC-12). $tipos y, al corregir, $ficha.
     El número de documento sale oculto desde el servidor con «Sin documento»; resources/js/usuario-hc.js lo mantiene al cambiar el tipo. --}}
@php
    $campo = 'liquid-input mt-1 w-full text-sm';
    $etiqueta = 'block text-sm font-medium text-[var(--text)]';
    $error = 'mt-1 text-xs font-medium text-[var(--danger)]';
    $ficha ??= null;
    $sinDocumento = old('tipo_documento', $ficha?->tipo_documento) === \App\Models\UsuarioHc::SIN_DOCUMENTO;
@endphp

<fieldset class="grid gap-4 sm:grid-cols-2">
    <legend class="mb-2 text-sm font-semibold text-[var(--text)]">Documento y ficha</legend>

    <div>
        <label for="tipo_documento" class="{{ $etiqueta }}">Tipo de documento</label>
        <select id="tipo_documento" name="tipo_documento" class="{{ $campo }}" required>
            @foreach($tipos as $codigo => $texto)
                <option value="{{ $codigo }}" @selected(old('tipo_documento', $ficha?->tipo_documento) === (string) $codigo)>{{ $texto }}</option>
            @endforeach
        </select>
        <p class="mt-1 text-xs text-[var(--muted)]">Si no tiene documento, elige «Sin documento» y escribe un nombre provisional.</p>
        @error('tipo_documento')<p class="{{ $error }}">{{ $message }}</p>@enderror
    </div>

    <div data-numero-documento @class(['hidden' => $sinDocumento])>
        <label for="numero_documento" class="{{ $etiqueta }}">Número de documento</label>
        <input id="numero_documento" name="numero_documento" value="{{ $sinDocumento ? '' : old('numero_documento', $ficha?->numero_documento) }}" maxlength="20" class="{{ $campo }}" autocomplete="off" @disabled($sinDocumento)>
        <p class="mt-1 text-xs text-[var(--muted)]">Solo letras y números, sin puntos, guiones ni espacios.</p>
        @error('numero_documento')<p class="{{ $error }}">{{ $message }}</p>@enderror
    </div>

    <div>
        <label for="numero_ficha" class="{{ $etiqueta }}">Número de ficha (opcional)</label>
        <input id="numero_ficha" name="numero_ficha" value="{{ old('numero_ficha', $ficha?->numero_ficha) }}" maxlength="30" class="{{ $campo }}" autocomplete="off" autocapitalize="characters">
        <p class="mt-1 text-xs text-[var(--muted)]">Letras, números y guiones, por ejemplo F-120.</p>
        @error('numero_ficha')<p class="{{ $error }}">{{ $message }}</p>@enderror
    </div>
</fieldset>

<fieldset class="grid gap-4 sm:grid-cols-2">
    <legend class="mb-2 text-sm font-semibold text-[var(--text)]">Nombre</legend>
    @foreach(['primer_nombre' => 'Primer nombre', 'segundo_nombre' => 'Segundo nombre', 'primer_apellido' => 'Primer apellido', 'segundo_apellido' => 'Segundo apellido', 'alias' => 'Alias (opcional)'] as $nombre => $texto)
        <div>
            <label for="{{ $nombre }}" class="{{ $etiqueta }}">{{ $texto }}</label>
            <input id="{{ $nombre }}" name="{{ $nombre }}" value="{{ old($nombre, $ficha?->{$nombre}) }}" maxlength="100" class="{{ $campo }}" autocomplete="off" @required($nombre === 'primer_nombre')>
            @error($nombre)<p class="{{ $error }}">{{ $message }}</p>@enderror
        </div>
    @endforeach
</fieldset>

{{-- UHC-09: la foto (opcional), sin sello ni ubicación (PA-15). Al corregir, la vigente y la casilla para quitarla. --}}
<fieldset class="space-y-3">
    <legend class="mb-2 text-sm font-semibold text-[var(--text)]">Foto (opcional)</legend>

    @if($ficha?->foto_id && $ficha->foto)
        <div class="flex flex-wrap items-start gap-4 rounded-lg border border-[var(--border)] bg-[var(--card)] p-3">
            <button type="button" data-foto-abrir class="shrink-0 cursor-zoom-in rounded-md transition hover:opacity-90 focus-visible:outline-2 focus-visible:outline-[var(--primary)]" title="Ver en grande">
                <img src="{{ route('usuarios-hc.foto', $ficha) }}" alt="Foto actual de {{ $ficha->nombre_completo }}" class="h-40 w-32 rounded-md object-cover ring-1 ring-[var(--border)]">
            </button>
            <div class="min-w-48 flex-1 space-y-3">
                <p class="text-sm font-medium text-[var(--text)]">Foto actual</p>
                <button type="button" data-foto-abrir class="text-sm text-[var(--primary)] underline">Ver en grande</button>
                <label class="flex items-center gap-2 whitespace-nowrap text-sm text-[var(--text)]">
                    <input type="checkbox" name="quitar_foto" value="1" @checked(old('quitar_foto'))>
                    Quitar la foto
                </label>
                <p class="text-xs text-[var(--muted)]">Para cambiarla, elige otra abajo. La anterior se conserva en el historial.</p>
            </div>
        </div>
        {{-- Visor: la misma foto en grande, sin salir del formulario. Los botones son type="button" para no enviarlo. --}}
        <dialog data-foto-visor aria-label="Foto de {{ $ficha->nombre_completo }}"
            class="m-auto max-h-[92vh] max-w-[92vw] overflow-visible bg-transparent p-0 opacity-0 scale-95 transition-all transition-discrete duration-200 ease-out open:opacity-100 open:scale-100 starting:open:opacity-0 starting:open:scale-95 backdrop:bg-black/0 backdrop:transition-all backdrop:transition-discrete backdrop:duration-200 open:backdrop:bg-black/75 starting:open:backdrop:bg-black/0">
            <figure class="relative">
                <img data-foto-grande alt="Foto de {{ $ficha->nombre_completo }}" data-src="{{ route('usuarios-hc.foto', $ficha) }}"
                    class="max-h-[85vh] max-w-[90vw] rounded-lg object-contain shadow-2xl">
                <figcaption class="mt-2 text-center text-sm text-white/90">{{ $ficha->nombre_completo }}</figcaption>
                <button type="button" data-foto-cerrar aria-label="Cerrar"
                    class="absolute -top-3 -right-3 grid size-9 place-items-center rounded-full bg-[var(--card)] text-lg text-[var(--text)] shadow-lg ring-1 ring-[var(--border)] hover:bg-[var(--border)]">✕</button>
            </figure>
        </dialog>

        <p class="text-sm font-medium text-[var(--text)]">Cambiar por otra</p>
    @endif

    <x-campo-archivo nombre="foto" camara formatos="imagenes" :sello="null" />
    <p class="text-xs text-[var(--muted)]">JPG, PNG o WEBP. Se guarda sin los datos de ubicación de la cámara.</p>
    @error('foto')<p class="{{ $error }}">{{ $message }}</p>@enderror
    @error('quitar_foto')<p class="{{ $error }}">{{ $message }}</p>@enderror
</fieldset>
