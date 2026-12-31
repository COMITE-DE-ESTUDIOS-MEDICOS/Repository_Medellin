<?php

namespace Tests;

use App\Enums\RolDependencia;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\Fixtures\HojasDeCalculo;

abstract class TestCase extends BaseTestCase
{
    /** Un JPEG real de 1x1 en base64. GD no está instalado en este entorno. */
    private const JPEG_1X1 = '/9j/4AAQSkZJRgABAQEAYABgAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0a'
        .'HBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/wAALCAABAAEBAREA/8QAFAABAAAAAAAA'
        .'AAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AKp//2Q==';

    /** @var list<string> archivos temporales que hay que borrar al terminar */
    private array $temporales = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Ninguna prueba sale a internet: una llamada sin Http::fake() revienta en vez de
        // crear cuentas de verdad en Authentik (pasó el 2026-11-12).
        \Illuminate\Support\Facades\Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        foreach ($this->temporales as $ruta) {
            @unlink($ruta);
        }

        $this->temporales = [];

        // Los Excel y ZIP llaman a set_time_limit(300). En Windows ese tope
        // cuenta tiempo de reloj y vale para todo el proceso de PHPUnit: sin esto, la suite muere
        // 300 s después de la primera prueba que descarga un Excel de derivaciones.
        set_time_limit(0);

        parent::tearDown();
    }

    /*
    |--------------------------------------------------------------------------
    | Usuarios y roles
    |--------------------------------------------------------------------------
    */

    /**
     * Usuario con un rol dentro de una dependencia. El rol vive en la pivote,
     * así que la misma persona puede tener otro distinto en otra dependencia.
     */
    protected function usuarioCon(RolDependencia $rol, ?Dependencia $dependencia = null, ?Componente $componente = null): User
    {
        $dependencia ??= Dependencia::factory()->create();

        $usuario = User::factory()->create();

        return $this->darRol($usuario, $rol, $dependencia, $componente);
    }

    /**
     * Añade (o cambia) el rol de alguien en otra dependencia. DOC-25: Lectura,
     * Edición y Coordinación quedan en $componente o en el primero de la
     * dependencia (si no hay, se crea «Calle» con todos los módulos).
     * Administración queda sin componente (lo elige por sesión), pero la
     * dependencia también recibe «Calle» si no tiene ninguno: sin componente
     * no abriría ningún módulo (ACC-04).
     */
    protected function darRol(User $usuario, RolDependencia $rol, Dependencia $dependencia, ?Componente $componente = null): User
    {
        $primero = Componente::withoutGlobalScopes()->where('dependencia_id', $dependencia->id)->orderBy('id')->first()
            ?? Componente::factory()->create(['dependencia_id' => $dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle']);

        if ($rol !== RolDependencia::Administracion) {
            $componente ??= $primero;
        }

        $usuario->dependencias()->syncWithoutDetaching([
            $dependencia->id => ['rol' => $rol->value, 'componente_id' => $componente?->id],
        ]);

        // rolEn() lee la relación cargada: si quedara la de antes del attach,
        // el usuario parecería no pertenecer a ninguna parte.
        return $usuario->unsetRelation('dependencias');
    }

    /*
    |--------------------------------------------------------------------------
    | Archivos
    |--------------------------------------------------------------------------
    | Se devuelven UploadedFile reales, no UploadedFile::fake(): el falso
    | deduce el mime del NOMBRE del archivo, con lo que un HTML renombrado a
    | .jpg pasaría la validación en la prueba y la reventaría en producción.
    | Con archivos de verdad, finfo lee el contenido igual que en el servidor.
    */

    /** Archivo real en disco temporal, con el nombre y el contenido dados. */
    protected function archivo(string $nombre, string $contenido, ?string $mimeDeclarado = null): UploadedFile
    {
        $ruta = tempnam(sys_get_temp_dir(), 'repo');
        file_put_contents($ruta, $contenido);

        $this->temporales[] = $ruta;

        // El tercer argumento es el mime que declara el navegador: puede mentir.
        // El cuarto ($test) permite moverlo sin pasar por is_uploaded_file().
        return new UploadedFile($ruta, $nombre, $mimeDeclarado, null, true);
    }

    /**
     * Las filas de una hoja de un .xlsx descargado (App\Support\Xlsx), por
     * nombre de pestaña: listas de valores en orden de columna (texto o número).
     *
     * @return list<list<string|float|null>>
     */
    protected function hojaXlsx(TestResponse $respuesta, string $hoja): array
    {
        $zip = new \ZipArchive();
        $zip->open($respuesta->baseResponse->getFile()->getPathname());

        $libro = simplexml_load_string($zip->getFromName('xl/workbook.xml'));
        $numero = null;
        foreach ($libro->sheets->sheet as $i => $s) {
            $numero ??= (string) $s['name'] === $hoja ? (int) $s['sheetId'] : null;
        }
        $this->assertNotNull($numero, "No hay una pestaña «{$hoja}».");

        $filas = [];
        foreach (simplexml_load_string($zip->getFromName("xl/worksheets/sheet{$numero}.xml"))->sheetData->row as $row) {
            $fila = [];
            foreach ($row->c as $c) {
                preg_match('/^[A-Z]+/', (string) $c['r'], $col);
                $indice = array_reduce(str_split($col[0]), fn ($n, $l) => $n * 26 + ord($l) - 64, 0) - 1;
                $fila[$indice] = isset($c->is) ? (string) $c->is->t : (isset($c->v) ? ((string) $c['t'] === 'str' ? (string) $c->v : (float) $c->v) : null);
            }
            $filas[] = $fila === [] ? [] : array_replace(array_fill(0, max(array_keys($fila)) + 1, null), $fila);
        }
        $zip->close();

        return $filas;
    }

    protected function archivoPdf(string $nombre = 'acta.pdf', string $contenido = 'Acta de prueba'): UploadedFile
    {
        return $this->archivo($nombre, "%PDF-1.4\n% {$contenido}\n%%EOF\n", 'application/pdf');
    }

    protected function archivoJpg(string $nombre = 'foto.jpg'): UploadedFile
    {
        return $this->archivo($nombre, base64_decode(self::JPEG_1X1), 'image/jpeg');
    }

    /**
     * Los dos Excel que acepta la aplicación por dentro (nunca la puerta
     * pública). Van armados de verdad, byte a byte, porque la validación
     * mira el contenido: ver Tests\Fixtures\HojasDeCalculo.
     */
    protected function archivoXlsx(string $nombre = 'inventario.xlsx'): UploadedFile
    {
        return $this->archivo(
            $nombre,
            HojasDeCalculo::xlsx(),
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        );
    }

    protected function archivoXls(string $nombre = 'inventario.xls'): UploadedFile
    {
        return $this->archivo($nombre, HojasDeCalculo::xls(), 'application/vnd.ms-excel');
    }

    /*
    |--------------------------------------------------------------------------
    | Aserciones propias
    |--------------------------------------------------------------------------
    */

    /**
     * Igual que assertSame, pero sin depender del orden de las claves de un objeto JSON:
     * MySQL las reordena al guardar una columna json y PostgreSQL no. El orden de las
     * listas sí cuenta, y los tipos y valores se comparan estrictos (null solo es igual a null).
     */
    protected function assertMismosDatos(?array $esperado, ?array $real, string $mensaje = ''): void
    {
        $ordenar = function ($x) use (&$ordenar) {
            if (! is_array($x)) {
                return $x;
            }
            $x = array_map($ordenar, $x);
            if (! array_is_list($x)) {
                ksort($x, SORT_STRING);
            }

            return $x;
        };

        $this->assertSame($ordenar($esperado), $ordenar($real), $mensaje);
    }

    /**
     * La garantía del aislamiento no es un código concreto sino que el
     * contenido no salga. 403 y 404 valen los dos; 200 no.
     */
    protected function assertNoDejaVer(TestResponse $respuesta, string $textoProhibido, string $que): void
    {
        $this->assertContains(
            $respuesta->status(),
            [403, 404],
            "$que debía negarse con 403 o 404 y devolvió {$respuesta->status()}.",
        );

        $this->assertStringNotContainsString(
            $textoProhibido,
            $respuesta->getContent(),
            "$que filtró contenido de otra dependencia.",
        );
    }
}
