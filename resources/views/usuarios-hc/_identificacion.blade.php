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
