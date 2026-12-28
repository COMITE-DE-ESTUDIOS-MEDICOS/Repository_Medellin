<?php

namespace Tests\Feature\ArchivosS3;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Config;
use League\Flysystem\Filesystem as Flysystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\UnableToCheckFileExistence;
use League\Flysystem\UnableToCopyFile;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToWriteFile;
use LogicException;

/**
 * Un disco `s3` que se porta como S3, sin red. Storage::fake() no sirve
 * para esto: entrega rutas reales y el código que las pide pasaría la prueba.
 *
 * Uso: `use DiscoComoS3;` y llamar `$this->usarDiscoComoS3()` en setUp(), después
 * de parent::setUp(). Desde ahí:
 *
 * - `repositorio.disco` es `s3` y su driver configurado sigue siendo `s3`;
 * - Storage::disk('s3') guarda en una carpeta temporal (se borra al terminar), con
 *   put, get, exists, copy, delete, readStream, download y response normales;
 * - path() devuelve solo la clave: addFile, getimagesize o is_file sobre ella fallan;
 * - url(), temporaryUrl() y temporaryUploadUrl() lanzan LogicException (CA-43);
 * - fallaAlGuardarEnS3() hace que put, putFileAs, storeAs y writeStream devuelvan
 *   false; fallaAlCopiarEnS3(), que copy devuelva false (CA-44);
 * - fallaAlLeerEnS3() hace que get devuelva null y readStream también (la clave existe: es
 *   lo que pasa si se niega la llave de cifrado); con un prefijo, solo esas claves.
 *   fallaAlPreguntarEnS3() hace que exists lance, como sin respuesta o con un 403.
 *
 * No toca el disco `local`: para afirmar que allí no queda nada, Storage::fake('local').
 * No llamar Storage::fake('s3') después: lo reemplazaría por un disco con rutas reales.
 */
trait DiscoComoS3
{
    private object $adaptadorS3;

    protected function usarDiscoComoS3(): void
    {
        $raiz = sys_get_temp_dir().DIRECTORY_SEPARATOR.uniqid('arc-s3-', true);

        $this->adaptadorS3 = new class($raiz) extends LocalFilesystemAdapter
        {
            public bool $fallaAlGuardar = false;

            public bool $fallaAlCopiar = false;

            /** Prefijo de las claves que no se dejan leer ('' = todas); null, ninguna. */
            public ?string $fallaAlLeer = null;

            public bool $fallaAlPreguntar = false;

            public function read(string $path): string
            {
                $this->comprobarLectura($path);

                return parent::read($path);
            }

            public function readStream(string $path)
            {
                $this->comprobarLectura($path);

                return parent::readStream($path);
            }

            public function fileExists(string $location): bool
            {
                if ($this->fallaAlPreguntar) {
                    throw UnableToCheckFileExistence::forLocation($location);
                }

                return parent::fileExists($location);
            }

            private function comprobarLectura(string $path): void
            {
                if ($this->fallaAlLeer !== null && str_starts_with($path, $this->fallaAlLeer)) {
                    throw UnableToReadFile::fromLocation($path, 'fallo simulado');
                }
            }

            public function write(string $path, string $contents, Config $config): void
            {
                $this->comprobarGuardado($path);
                parent::write($path, $contents, $config);
            }

            public function writeStream(string $path, $contents, Config $config): void
            {
                $this->comprobarGuardado($path);
                parent::writeStream($path, $contents, $config);
            }

            public function copy(string $source, string $destination, Config $config): void
            {
                if ($this->fallaAlCopiar) {
                    throw UnableToCopyFile::fromLocationTo($source, $destination);
                }

                parent::copy($source, $destination, $config);
            }

            private function comprobarGuardado(string $path): void
            {
                if ($this->fallaAlGuardar) {
                    throw UnableToWriteFile::atLocation($path, 'fallo simulado');
                }
            }
        };

        $disco = new class(new Flysystem($this->adaptadorS3), $this->adaptadorS3, ['throw' => false]) extends FilesystemAdapter
        {
            public function path($path)
            {
                return $path;
            }

            public function url($path)
            {
                throw new LogicException("Se pidió la dirección de «{$path}» en el bucket.");
            }

            public function temporaryUrl($path, $expiration, array $options = [])
            {
                throw new LogicException("Se pidió una dirección temporal de «{$path}» en el bucket.");
            }

            public function temporaryUploadUrl($path, $expiration, array $options = [])
            {
                throw new LogicException("Se pidió una dirección para subir «{$path}» al bucket.");
            }
        };

        Storage::set('s3', $disco);
        config(['repositorio.disco' => 's3']);

        $this->beforeApplicationDestroyed(fn () => (new Filesystem)->deleteDirectory($raiz));
    }

    protected function fallaAlGuardarEnS3(bool $falla = true): void
    {
        $this->adaptadorS3->fallaAlGuardar = $falla;
    }

    protected function fallaAlCopiarEnS3(bool $falla = true): void
    {
        $this->adaptadorS3->fallaAlCopiar = $falla;
    }

    protected function fallaAlLeerEnS3(?string $prefijo = ''): void
    {
        $this->adaptadorS3->fallaAlLeer = $prefijo;
    }

    protected function fallaAlPreguntarEnS3(bool $falla = true): void
    {
        $this->adaptadorS3->fallaAlPreguntar = $falla;
    }
}
