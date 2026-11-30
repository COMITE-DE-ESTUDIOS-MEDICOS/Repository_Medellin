{{-- DOC-26: los campos de identificación, comunes a crear (UHC-07) y corregir (UHC-12). $tipos y, al corregir, $ficha. --}}
@php
    $campo = 'liquid-input mt-1 w-full text-sm';
    $etiqueta = 'block text-sm font-medium text-[var(--text)]';
    $error = 'mt-1 text-xs font-medium text-[var(--danger)]';
    $ficha ??= null;
@endphp

<div>
    <label for="tipo_documento" class="{{ $etiqueta }}">Tipo de documento</label>
    <select id="tipo_documento" name="tipo_documento" class="{{ $campo }}" required>
        @foreach($tipos as $codigo => $texto)
            <option value="{{ $codigo }}" @selected(old('tipo_documento', $ficha?->tipo_documento) === (string) $codigo)>{{ $texto }}</option>
        @endforeach
    </select>
    @error('tipo_documento')<p class="{{ $error }}">{{ $message }}</p>@enderror
</div>

<div>
    <label for="numero_documento" class="{{ $etiqueta }}">Número de documento</label>
    <input id="numero_documento" name="numero_documento" value="{{ old('numero_documento', $ficha?->numero_documento) }}" maxlength="20" class="{{ $campo }}">
    @error('numero_documento')<p class="{{ $error }}">{{ $message }}</p>@enderror
</div>

<div>
    <label for="numero_ficha" class="{{ $etiqueta }}">Número de ficha (opcional)</label>
    <input id="numero_ficha" name="numero_ficha" value="{{ old('numero_ficha', $ficha?->numero_ficha) }}" maxlength="30" class="{{ $campo }}">
    @error('numero_ficha')<p class="{{ $error }}">{{ $message }}</p>@enderror
</div>

@foreach(['primer_nombre' => 'Primer nombre', 'segundo_nombre' => 'Segundo nombre', 'primer_apellido' => 'Primer apellido', 'segundo_apellido' => 'Segundo apellido', 'alias' => 'Alias'] as $nombre => $texto)
    <div>
        <label for="{{ $nombre }}" class="{{ $etiqueta }}">{{ $texto }}</label>
        <input id="{{ $nombre }}" name="{{ $nombre }}" value="{{ old($nombre, $ficha?->{$nombre}) }}" maxlength="100" class="{{ $campo }}" @required($nombre === 'primer_nombre')>
        @error($nombre)<p class="{{ $error }}">{{ $message }}</p>@enderror
    </div>
@endforeach
