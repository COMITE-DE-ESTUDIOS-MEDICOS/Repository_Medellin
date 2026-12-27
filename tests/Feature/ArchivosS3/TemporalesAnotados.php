<?php

/*
 * Anota los temporales que crea la aplicación y los lleva a una carpeta propia de este proceso.
 * PHP busca primero una función con el nombre en el espacio de quien la llama, así que estas
 * reciben sus `tempnam()` sin tocar su código. Hace falta porque el temporal del sistema lo
 * comparten otros procesos, y Windows vuelve a dar enseguida un nombre que se acaba de borrar.
 */

namespace Tests\Feature\ArchivosS3 {
    final class TemporalesAnotados
    {
        /** @var list<string> */
        public static array $rutas = [];

        private static ?string $propia = null;

        public static function crear(string $prefijo): string
        {
            return self::$rutas[] = \tempnam(self::carpeta(), $prefijo);
        }

        private static function carpeta(): string
        {
            if (self::$propia === null) {
                self::$propia = \sys_get_temp_dir().DIRECTORY_SEPARATOR.\uniqid('arc-temporales-', true);
                \mkdir(self::$propia);
                \register_shutdown_function(function (): void {
                    \array_map(fn (string $ruta) => @\unlink($ruta), \glob(self::$propia.DIRECTORY_SEPARATOR.'*'));
                    @\rmdir(self::$propia);
                });
            }

            return self::$propia;
        }
    }
}

namespace App\Http\Controllers {
    use Tests\Feature\ArchivosS3\TemporalesAnotados;

    function tempnam(string $carpeta, string $prefijo): string|false
    {
        return TemporalesAnotados::crear($prefijo);
    }
}

namespace App\Http\Controllers\Admin\Turnos {
    use Tests\Feature\ArchivosS3\TemporalesAnotados;

    function tempnam(string $carpeta, string $prefijo): string|false
    {
        return TemporalesAnotados::crear($prefijo);
    }
}

namespace App\Http\Controllers\Admin\SeguridadCctv {
    use Tests\Feature\ArchivosS3\TemporalesAnotados;

    function tempnam(string $carpeta, string $prefijo): string|false
    {
        return TemporalesAnotados::crear($prefijo);
    }
}

namespace App\Services {
    use Tests\Feature\ArchivosS3\TemporalesAnotados;

    function tempnam(string $carpeta, string $prefijo): string|false
    {
        return TemporalesAnotados::crear($prefijo);
    }
}
