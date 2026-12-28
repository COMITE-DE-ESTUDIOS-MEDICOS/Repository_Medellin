<?php

namespace App\Services;

use App\Exceptions\ArchivoNoLegible;
use App\Models\Carpeta;
use App\Models\Documento;
use App\Models\DocumentoVersion;
use App\Support\Xlsx;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;
use League\Flysystem\UnableToCheckExistence;
use League\Flysystem\UnableToCreateDirectory;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Única puerta de entrada y salida de los archivos físicos. Todo pasa por el
 * sistema de archivos de Laravel, así que mover el piloto a S3 es cambiar
 * 'disco' en config/repositorio.php.
 */
class AlmacenamientoDocumentos
{
    public function disco(): string
    {
        return config('repositorio.disco');
    }

    /**
     * Guarda el archivo como una versión nueva del documento.
     * Nunca sobrescribe: cada carga es una versión con su propio archivo.
     */
    public function guardarVersion(
        Documento $documento,
        UploadedFile $archivo,
        ?string $comentario = null,
    ): DocumentoVersion {
        $numero = $documento->proximoNumeroVersion();
        $extension = strtolower($archivo->getClientOriginalExtension());

        // El mime se detecta del contenido, no se acepta el que declara el
        // navegador: de él dependen la previsualización y el Content-Type con
        // que se devuelve el archivo.
        $mime = $archivo->getMimeType() ?: $archivo->getClientMimeType();

        $directorio = sprintf('documentos/%d/%d', $documento->dependencia_id, $documento->id);
        $nombreEnDisco = sprintf('v%d-%s.%s', $numero, Str::uuid(), $extension ?: 'bin');

        $ruta = $this->guardarOAvisar(
            fn () => $archivo->storeAs($directorio, $nombreEnDisco, ['disk' => $this->disco()]),
        );

        return $documento->versiones()->create([
            'numero' => $numero,
            'ruta' => $ruta,
            'nombre_original' => $archivo->getClientOriginalName(),
            'extension' => $extension,
            'mime' => $mime,
            'tamano' => $archivo->getSize(),
            'hash' => hash_file('sha256', $archivo->getRealPath()),
            'comentario' => $comentario,
            'subido_por' => auth()->id(),
        ]);
    }

    /**
     * Copia física de una versión como versión 1 de otro documento. Archivo
     * propio y no la misma ruta: inactivar o versionar uno no toca al otro.
     */
    public function copiarVersion(DocumentoVersion $origen, Documento $destino, string $comentario): DocumentoVersion
    {
        $ruta = sprintf(
            'documentos/%d/%d/v1-%s.%s',
            $destino->dependencia_id, $destino->id, Str::uuid(), $origen->extension ?: 'bin',
        );

        $this->guardarOAvisar(fn () => Storage::disk($this->disco())->copy($origen->ruta, $ruta));

        return $destino->versiones()->create([
            'numero' => 1,
            'ruta' => $ruta,
            'comentario' => $comentario,
            'subido_por' => auth()->id(),
        ] + $origen->only(['nombre_original', 'extension', 'mime', 'tamano', 'hash']));
    }

    /**
     * Sin archivo guardado no hay versión (CA-44). El aviso es un error de validación: deshace la
     * transacción de quien llama y se ve en la pantalla. El disco dice false cuando no puede
     * escribir, pero lanza cuando no puede crear la carpeta (disco local sin permisos).
     */
    private function guardarOAvisar(Closure $guardar): string|bool
    {
        try {
            $guardado = $guardar();
        } catch (UnableToCreateDirectory $e) {
            report($e);
            $guardado = false;
        }

        if ($guardado === false) {
            throw $this->avisoNoSeGuardo();
        }

        return $guardado;
    }

    private function avisoNoSeGuardo(): ValidationException
    {
        return ValidationException::withMessages(['archivo' => 'No se pudo guardar el archivo. Inténtalo de nuevo.']);
    }

    /**
     * Documento nuevo en otra carpeta con los mismos datos, etiquetas y un
     * archivo propio. Null si el original no tiene archivo en disco.
     */
    public function copiarDocumento(Documento $documento, ?int $carpetaId): ?Documento
    {
        $origen = $documento->versionActual;

        // Sin respuesta del disco, preguntar si existe lanza: es un fallo de la copia, no un
        // original sin archivo.
        try {
            if ($origen === null || ! $this->existe($origen)) {
                return null;
            }
        } catch (ArchivoNoLegible $e) {
            report($e);
            throw $this->avisoNoSeGuardo();
        }

        $copia = Documento::create([
            'carpeta_id' => $carpetaId,
            'creado_por' => auth()->id(),
            'actualizado_por' => auth()->id(),
        ] + $documento->only(['dependencia_id', 'tipo_documento_id', 'nombre', 'descripcion', 'fecha_documento']));

        $copia->etiquetas()->sync($documento->etiquetas()->pluck('etiquetas.id'));

        $this->copiarVersion($origen, $copia, "Copia de «{$documento->nombre}»");

        return $copia;
    }

    /**
     * Copia una carpeta con sus subcarpetas y documentos activos dentro de
     * otra (o en la raíz). Lo inactivo no se copia: copiar no resucita lo que
     * alguien retiró. Devuelve la carpeta nueva y cuántos documentos copió.
     *
     * Quien llama abre la transacción y comprueba que el destino no sea la
     * carpeta misma ni una de sus subcarpetas.
     *
     * @return array{0: Carpeta, 1: int}
     */
    public function copiarCarpeta(Carpeta $carpeta, ?int $padreId): array
    {
        $documentos = 0;
        $raiz = null;
        $pendientes = [[$carpeta, $padreId]];

        while ($pendientes) {
            [$original, $padre] = array_shift($pendientes);

            $nueva = Carpeta::create([
                'dependencia_id' => $original->dependencia_id,
                'carpeta_id' => $padre,
                'nombre' => $original->nombre,
                'descripcion' => $original->descripcion,
                'creado_por' => auth()->id(),
            ]);
            $raiz ??= $nueva;

            foreach ($original->documentos()->activos()->with('versionActual', 'etiquetas')->get() as $documento) {
                $documentos += $this->copiarDocumento($documento, $nueva->id) ? 1 : 0;
            }

            foreach ($original->hijas()->activas()->get() as $hija) {
                $pendientes[] = [$hija, $nueva->id];
            }
        }

        return [$raiz, $documentos];
    }

    /** Ruta absoluta en disco, para armar el ZIP sin cargar el archivo en memoria. */
    public function rutaLocal(DocumentoVersion $version): string
    {
        return $this->rutaLocalDeRuta($version->ruta);
    }

    /**
     * Con un disco que no es local (S3) el archivo se baja a un temporal, que se borra al
     * terminar la petición: ZipArchive lo lee al cerrar. Nunca devuelve una ruta a medias:
     * si no llega completo, lanza ArchivoNoLegible.
     */
    private function rutaLocalDeRuta(string $ruta): string
    {
        $disco = Storage::disk($this->disco());

        if (config("filesystems.disks.{$this->disco()}.driver") === 'local') {
            return $disco->path($ruta);
        }

        $temporal = tempnam(sys_get_temp_dir(), 'disco');
        app()->terminating(fn () => @unlink($temporal));

        // El tamaño se compara porque una conexión cortada entrega menos bytes sin avisar.
        try {
            $origen = $disco->readStream($ruta);
            $completo = $origen && file_put_contents($temporal, $origen) === $disco->size($ruta);
        } catch (Throwable $e) {
            throw new ArchivoNoLegible("No se pudo traer el archivo «{$ruta}».", $e);
        }

        if (! $completo) {
            throw new ArchivoNoLegible("No se pudo traer el archivo «{$ruta}».");
        }

        return $temporal;
    }

    public function eliminar(string $ruta): void
    {
        Storage::disk($this->disco())->delete($ruta);
    }

    public function existe(DocumentoVersion $version): bool
    {
        return $this->existeRuta($version->ruta);
    }

    /** False solo si de verdad no está: sin respuesta del disco, lanza ArchivoNoLegible. */
    public function existeRuta(string $ruta): bool
    {
        try {
            return Storage::disk($this->disco())->exists($ruta);
        } catch (UnableToCheckExistence $e) {
            throw new ArchivoNoLegible("No se pudo saber si está el archivo «{$ruta}».", $e);
        }
    }

    /** El archivo entero, o ArchivoNoLegible: una lectura fallida o cortada no se entrega. */
    public function contenidoDeRuta(string $ruta): string
    {
        $disco = Storage::disk($this->disco());

        try {
            $contenido = $disco->get($ruta);
            $completo = $contenido !== null && strlen($contenido) === $disco->size($ruta);
        } catch (FilesystemException $e) {
            throw new ArchivoNoLegible("No se pudo leer el archivo «{$ruta}».", $e);
        }

        if (! $completo) {
            throw new ArchivoNoLegible("No se pudo leer el archivo «{$ruta}».");
        }

        return $contenido;
    }

    /**
     * La respuesta de Storage::response(), con el archivo ya abierto: Laravel lo abre cuando
     * las cabeceras ya salieron, y entonces no queda forma de avisar.
     */
    public function respuesta(string $ruta, string $nombre, array $cabeceras = [], string $disposicion = 'inline'): StreamedResponse
    {
        $disco = Storage::disk($this->disco());

        try {
            $flujo = $disco->readStream($ruta);
            $respuesta = $flujo ? $disco->response($ruta, $nombre, $cabeceras, $disposicion) : null;
        } catch (FilesystemException $e) {
            throw new ArchivoNoLegible("No se pudo abrir el archivo «{$ruta}».", $e);
        }

        if ($respuesta === null) {
            throw new ArchivoNoLegible("No se pudo abrir el archivo «{$ruta}».");
        }

        return $respuesta->setCallback(function () use ($flujo) {
            fpassthru($flujo);
            fclose($flujo);
        });
    }

    public function descargar(DocumentoVersion $version)
    {
        abort_unless($this->existe($version), 404, 'El archivo ya no está disponible en el servidor.');

        return $this->respuesta($version->ruta, $version->nombre_original, disposicion: 'attachment');
    }

    public function contenido(DocumentoVersion $version): string
    {
        return $this->contenidoDeRuta($version->ruta);
    }

    /**
     * La miniatura de una foto para los Excel, como celda de Xlsx. Se hace una sola vez por
     * versión (una versión no cambia) y queda en miniaturas/: los reportes siguientes no
     * vuelven a abrir la foto. Null si no es foto, falta el archivo o GD no la puede abrir;
     * ArchivoNoLegible si el disco no la deja leer o no deja guardar la miniatura: un Excel
     * no sale sin fotos sin avisar.
     *
     * @return array{archivo: string, ancho: int, alto: int}|null
     */
    public function miniatura(DocumentoVersion $version): ?array
    {
        $ruta = $this->rutaMiniatura($version);

        if (! $this->existeRuta($ruta) && ! $this->generarMiniatura($version)) {
            return null;
        }

        $local = $this->rutaLocalDeRuta($ruta);
        [$ancho, $alto] = getimagesize($local);

        return ['archivo' => $local, 'ancho' => $ancho, 'alto' => $alto];
    }

    /**
     * Hace y guarda la miniatura de una foto que todavía no la tiene: quien llama ya lo
     * comprobó. No baja nada a temporales. False y ArchivoNoLegible, como en miniatura().
     */
    public function generarMiniatura(DocumentoVersion $version): bool
    {
        if (! $this->existe($version) || ! ($miniatura = Xlsx::miniatura($this->contenido($version)))) {
            return false;
        }

        $ruta = $this->rutaMiniatura($version);

        if (! Storage::disk($this->disco())->put($ruta, $miniatura['imagen'])) {
            throw new ArchivoNoLegible("No se pudo guardar la miniatura «{$ruta}».");
        }

        return true;
    }

    public function rutaMiniatura(DocumentoVersion $version): string
    {
        return "miniaturas/{$version->id}.jpg";
    }

    /**
     * Las miniaturas que ya existen, con una sola consulta al disco (CA-46).
     *
     * @return array<string, int> la ruta de cada una como clave
     */
    public function miniaturasHechas(): array
    {
        return array_flip(Storage::disk($this->disco())->files('miniaturas'));
    }
}
