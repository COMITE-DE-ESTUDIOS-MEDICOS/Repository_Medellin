<?php

namespace App\Services;

use App\Enums\AccionAuditoria;
use App\Models\CambioUsuarioHc;
use App\Models\CaracterizacionUsuarioHc;
use App\Models\Cie10;
use App\Models\FotoUsuarioHc;
use App\Models\IdentidadUsuarioHc;
use App\Models\Pais;
use App\Models\RespuestaUsuarioHc;
use App\Models\UsuarioHc;
use App\Notifications\FallecidaConEstadiaActiva;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

/**
 * DOC-26 (plan D7): los guardados de una ficha, con historial y auditoría.
 * UHC-12 deja la identificación y el estado vital; UHC-09 y UHC-14 agregan la
 * foto y la caracterización con este mismo servicio.
 */
class FichasUsuariosHc
{
    /** Los campos de la identificación que se corrigen, con la etiqueta que va al historial y a la auditoría. */
    /** Largo máximo del motivo, igual que en los formularios (GuardarUsuarioHcRequest y la caracterización). */
    public const MOTIVO_MAXIMO = 1000;

    public const IDENTIFICACION = [
        'tipo_documento' => 'Tipo de documento',
        'numero_documento' => 'Número de documento',
        'numero_ficha' => 'Número de ficha',
        'primer_nombre' => 'Primer nombre',
        'segundo_nombre' => 'Segundo nombre',
        'primer_apellido' => 'Primer apellido',
        'segundo_apellido' => 'Segundo apellido',
        'alias' => 'Alias',
        'estado_vital' => 'Estado vital',
        'fecha_fallecimiento' => 'Fecha de fallecimiento',
        // Se guarda en usuario_hc_caracterizaciones, no en usuarios_hc (plan D13).
        'causa_fallecimiento' => 'Causa de fallecimiento',
    ];

    /** Largo máximo de la causa de fallecimiento, ya recortada (PA-33). */
    public const CAUSA_MAXIMO = 500;

    /** Las columnas de la caracterización que no son listas (usuario_hc_caracterizaciones), con su etiqueta. */
    public const COLUMNAS = [
        'fecha_nacimiento' => 'Fecha de nacimiento',
        'fecha_ingreso_sistema' => 'Fecha de ingreso al Sistema Habitante de Calle',
        'calle_anios' => 'Tiempo en calle: años',
        'calle_meses' => 'Tiempo en calle: meses',
        'calle_semanas' => 'Tiempo en calle: semanas',
    ];

    /** Archivos escritos en el trabajo en curso, para quitarlos si este falla. */
    private array $escritas = [];

    public function __construct(private readonly Auditor $auditor, private readonly ContextoDependencia $contexto) {}

    /**
     * Corrige la identificación y el estado vital desde el formulario. Autoriza, comprueba la
     * revisión, compara, exige el motivo y guarda, todo en una transacción. Devuelve las
     * etiquetas de lo que cambió; sin cambios no escribe nada y devuelve [].
     * El componente de registro no se toca (CA-20).
     *
     * La foto (D10) entra en el mismo guardado: una foto nueva la cambia, $quitarFoto la quita (con
     * una foto nueva, esta manda). Es identificación: lleva motivo, historial y revisión como lo demás.
     *
     * @param  array<string, mixed>  $datos  los campos de IDENTIFICACION que llegaron del formulario
     * @return list<string>
     */
    public function corregir(UsuarioHc $ficha, array $datos, int $revision, ?string $motivo, ?UploadedFile $foto = null, bool $quitarFoto = false): array
    {
        Gate::authorize('update', $ficha);

        $jpeg = $foto !== null ? $this->comoJpeg($foto) : null;
        $quitar = $jpeg === null && $quitarFoto && $ficha->foto_id !== null;

        return $this->protegiendoArchivos(fn () => DB::transaction(function () use ($ficha, $datos, $revision, $motivo, $jpeg, $quitar) {
            $this->exigirRevision($ficha, $revision);

            $nuevos = $this->nuevosValores($ficha, $datos);
            if (array_key_exists('estado_vital', $nuevos)) {
                $this->exigirEstado($nuevos['estado_vital']);
            }
            $filas = $this->comparar($ficha, $nuevos);
            if ($jpeg !== null || $quitar) {
                $filas['foto'] = ['etiqueta' => 'Foto', 'campo' => 'foto', 'seccion' => 'foto', 'codigo_antes' => null,
                    'codigo_despues' => null, 'antes' => $ficha->foto_id ? 'Con foto' : 'Sin foto',
                    'despues' => $jpeg !== null ? 'Foto nueva' : 'Sin foto'];
            }
            if ($filas === []) {
                return [];
            }

            $this->exigirCausa($ficha, $nuevos);
            $motivo = $this->exigirMotivo($motivo);

            // Atómico en cualquier motor: si otra persona guardó entre la apertura y ahora, da 0.
            if (UsuarioHc::whereKey($ficha->getKey())->where('revision', $revision)->increment('revision') === 0) {
                $this->rechazarRevision();
            }

            $antes = ['nombre' => $ficha->nombre_completo, 'documento' => $ficha->numero_documento,
                'tipo' => $ficha->tipo_documento, 'ficha' => $ficha->numero_ficha];

            if (isset($nuevos['tipo_documento']) && $nuevos['tipo_documento'] !== $ficha->tipo_documento) {
                $ficha->tipo_documento_texto = config("repositorio.usuarios_hc.tipos_documento.opciones.{$nuevos['tipo_documento']}");
            }
            if ($jpeg !== null || $quitar) {
                $nuevos['foto_id'] = $jpeg !== null ? $this->guardarFoto($ficha, $jpeg)->getKey() : null;
            }
            // La causa no es columna de usuarios_hc: sale de los datos de la ficha y se escribe aparte.
            $causa = $nuevos['causa_fallecimiento'] ?? null;
            unset($nuevos['causa_fallecimiento']);
            $ficha->forceFill($nuevos + ['revision' => $revision + 1, 'actualizado_por' => auth()->id()])->save();
            if (isset($filas['causa_fallecimiento'])) {
                $this->escribirCausa($ficha, $causa);
            }

            $this->guardarIdentidades($ficha, $antes);
            $this->historial($ficha, $filas, $motivo);

            // CA-26: no se egresa; se avisa para que lo haga quien corresponde.
            if ($ficha->wasChanged('estado_vital') && $ficha->estaFallecida()
                && $estadia = $ficha->estadiaActiva()->first()) {
                FallecidaConEstadiaActiva::enviar($ficha, $estadia);
            }

            return $this->auditar($ficha, array_column($filas, 'etiqueta'), $motivo);
        }));
    }

    /**
     * La foto de una ficha recién creada (no lleva motivo: es la creación). Para quien ya autorizó y
     * corre dentro de su transacción y de protegiendoArchivos().
     */
    public function ponerFotoInicial(UsuarioHc $ficha, string $jpeg): void
    {
        $foto = $this->guardarFoto($ficha, $jpeg);
        $ficha->forceFill(['foto_id' => $foto->getKey()])->save();
    }

    /** La foto lista para guardar, antes de abrir la transacción: decodificarla toma tiempo y memoria. */
    public function prepararFoto(UploadedFile $foto): string
    {
        return $this->comoJpeg($foto);
    }

    /** Si el trabajo falla, los archivos que alcanzó a escribir se quitan: sin fila no hay a qué apuntar. */
    public function protegiendoArchivos(Closure $trabajo): mixed
    {
        $this->escritas = [];
        try {
            return $trabajo();
        } catch (Throwable $e) {
            Storage::disk(config('repositorio.disco'))->delete($this->escritas);
            throw $e;
        }
    }

    /**
     * La foto como JPEG, vuelta a codificar con GD: así se va el EXIF, coordenadas incluidas, aunque no
     * haya pasado por el navegador (CA-32). Sin GD se rechaza, no se guarda con su ubicación (P-18).
     * Lo transparente se pasa a fondo blanco.
     */
    private function comoJpeg(UploadedFile $foto): string
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagejpeg')) {
            throw ValidationException::withMessages(['foto' => 'El servidor no puede procesar fotos en este momento; avisa a soporte.']);
        }

        // GD descomprime la imagen entera y lo que no es JPEG se copia a un lienzo blanco: con una foto
        // de 4096 px no cabe en 128 MB. Se calcula antes, para no caer en un 500. Medido (2026-11-30):
        // JPEG ~5 bytes por píxel (4096 px: 64-74 MB); PNG con el lienzo ~12 (4096 px: 194 MB).
        $medidas = @getimagesize($foto->getRealPath());
        if ($medidas === false) {
            throw ValidationException::withMessages(['foto' => 'No se pudo leer la foto. Prueba con otra imagen.']);
        }
        $porPixel = $foto->getMimeType() === 'image/jpeg' ? 5 : 12;
        $this->asegurarMemoria($medidas[0] * $medidas[1] * $porPixel + 2 * (int) $foto->getSize() + 16 * 1024 * 1024);

        $origen = @imagecreatefromstring((string) file_get_contents($foto->getRealPath()));
        if ($origen === false) {
            throw ValidationException::withMessages(['foto' => 'No se pudo leer la foto. Prueba con otra imagen.']);
        }

        // Un JPEG no tiene transparencia: se codifica tal cual, sin una segunda copia en memoria
        // (una foto de 4096 px son ~64 MB por copia).
        if ($foto->getMimeType() !== 'image/jpeg') {
            $lienzo = imagecreatetruecolor(imagesx($origen), imagesy($origen));
            imagefill($lienzo, 0, 0, imagecolorallocate($lienzo, 255, 255, 255));
            imagecopy($lienzo, $origen, 0, 0, 0, 0, imagesx($origen), imagesy($origen));
            $origen = $lienzo;
            unset($lienzo);
        }

        ob_start();
        imagejpeg($origen, null, 85);

        return (string) ob_get_clean();
    }

    /**
     * Si a esta petición no le alcanza la memoria para la foto, la sube solo para ella, hasta el tope
     * de la configuración. Si ni así alcanza, rechaza con un mensaje claro.
     */
    private function asegurarMemoria(int $bytes): void
    {
        $limite = $this->enBytes((string) ini_get('memory_limit'));
        $necesita = memory_get_usage(true) + $bytes;
        if ($limite < 0 || $necesita <= $limite) {
            return;
        }

        $tope = (int) config('repositorio.memoria_maxima_foto_mb', 512) * 1024 * 1024;
        if ($necesita > $tope || ini_set('memory_limit', (string) (int) ceil($necesita / 1048576).'M') === false) {
            throw ValidationException::withMessages(['foto' => 'La foto es demasiado grande para procesarla. Prueba con una más pequeña o tómala con la cámara desde aquí.']);
        }
    }

    /** «128M», «1G», «-1» → bytes (-1 = sin límite). */
    private function enBytes(string $valor): int
    {
        $valor = trim($valor);
        if ($valor === '' || $valor === '-1') {
            return -1;
        }
        $numero = (int) $valor;

        return match (strtolower(substr($valor, -1))) {
            'g' => $numero * 1024 ** 3,
            'm' => $numero * 1024 ** 2,
            'k' => $numero * 1024,
            default => $numero,
        };
    }

    /** Archivo nuevo y fila nueva: nunca se sobrescribe ni se borra una foto anterior (CA-22). */
    private function guardarFoto(UsuarioHc $ficha, string $jpeg): FotoUsuarioHc
    {
        $ruta = "usuarios-hc/{$ficha->dependencia_id}/{$ficha->getKey()}/".Str::uuid().'.jpg';
        if (! Storage::disk(config('repositorio.disco'))->put($ruta, $jpeg)) {
            throw ValidationException::withMessages(['foto' => 'No se pudo guardar la foto. Inténtalo de nuevo.']);
        }
        $this->escritas[] = $ruta;

        return FotoUsuarioHc::create(['usuario_hc_id' => $ficha->getKey(), 'ruta' => $ruta,
            'tamano' => strlen($jpeg), 'subida_por' => auth()->id()]);
    }

    /**
     * Para quien ya autorizó y ya bloqueó la ficha (DOC-27 al registrar, corregir, reabrir o anular
     * una estadía; plan D7). No autoriza ni compara la revisión del formulario: corre en la
     * transacción de quien llama. «Viva» deja la fecha en nulo. Si nada cambia, no escribe.
     */
    public function cambiarEstadoVital(UsuarioHc $ficha, string $estado, ?CarbonInterface $fecha, string $motivo): void
    {
        DB::transaction(function () use ($ficha, $estado, $fecha, $motivo) {
            $this->exigirEstado($estado);
            $nuevos = ['estado_vital' => $estado,
                'fecha_fallecimiento' => $estado === UsuarioHc::VIVA ? null : $fecha?->format('Y-m-d')];
            // «Viva» quita la causa; «Fallecida» no la pide ni la toca (CA-43, CA-44).
            if ($estado === UsuarioHc::VIVA) {
                $nuevos['causa_fallecimiento'] = null;
            }

            $filas = $this->comparar($ficha, $nuevos);
            if ($filas === []) {
                return;
            }
            $motivo = $this->exigirMotivo($motivo);

            unset($nuevos['causa_fallecimiento']);
            $ficha->forceFill($nuevos + ['actualizado_por' => auth()->id()])->save();
            if (isset($filas['causa_fallecimiento'])) {
                $this->escribirCausa($ficha, null);
            }

            // Atómico, sobre lo que hay en la base y no sobre la instancia en memoria: con una
            // instancia vieja la revisión nunca retrocede y los formularios abiertos quedan viejos (CA-15).
            UsuarioHc::whereKey($ficha->getKey())->increment('revision');
            $ficha->revision = (int) UsuarioHc::whereKey($ficha->getKey())->value('revision');
            $ficha->syncOriginalAttribute('revision');

            $this->historial($ficha, $filas, $motivo);
            $this->auditar($ficha, array_column($filas, 'etiqueta'), $motivo);
        });
    }

    /**
     * Guarda la caracterización (plan D7 y D8): autoriza, comprueba la revisión, valida, compara, pide el
     * motivo solo si cambia o quita un dato que ya tenía (PA-04), guarda y deja una fila de historial por
     * campo (por opción que sale o entra en las de varias, PA-28). Devuelve las etiquetas de lo que
     * cambió; sin cambios no escribe nada y devuelve [].
     *
     * $datos trae solo lo que el formulario manda; lo que no llega no se toca. Formato:
     * - COLUMNAS: 'fecha_nacimiento', 'fecha_ingreso_sistema' ('Y-m-d' o null) y 'calle_anios',
     *   'calle_meses', 'calle_semanas' (entero >= 0 o null).
     * - Cada clave de UsuarioHc::CAMPOS: 'una' → código o null; 'varias' y 'varias_con_principal' → lista
     *   de códigos ([] = vacío).
     * - 'diagnosticos_medicina_general_principal': el código principal, uno de los elegidos.
     * Vacío es «no informado» (null o []). Errores: ValidationException con la clave del campo.
     *
     * @param  array<string, mixed>  $datos
     * @return list<string>
     */
    public function guardarCaracterizacion(UsuarioHc $ficha, array $datos, int $revision, ?string $motivo): array
    {
        Gate::authorize('update', $ficha);

        return DB::transaction(function () use ($ficha, $datos, $revision, $motivo) {
            $this->exigirRevision($ficha, $revision);

            $actual = $this->respuestasActuales($ficha);
            $car = $ficha->caracterizacion;
            $nuevos = $this->validarCaracterizacion($datos, $actual);
            $filas = $this->compararCaracterizacion($car, $actual, $nuevos);
            if ($filas === []) {
                return [];
            }

            $motivo = collect($filas)->contains('pide_motivo', true)
                ? $this->exigirMotivo($motivo)
                : ($this->recortarMotivo($motivo) ?: null);

            // Atómico en cualquier motor (CA-15), como al corregir la identificación.
            if (UsuarioHc::whereKey($ficha->getKey())->where('revision', $revision)->increment('revision') === 0) {
                $this->rechazarRevision();
            }

            $this->escribirCaracterizacion($ficha, $car, $actual, $nuevos, array_column($filas, null, 'campo'));
            $ficha->forceFill(['revision' => $revision + 1, 'actualizado_por' => auth()->id()])->save();
            $ficha->unsetRelation('caracterizacion');

            $this->historial($ficha, $filas, $motivo);

            return $this->auditar($ficha, array_values(array_unique(array_column($filas, 'etiqueta'))), $motivo);
        });
    }

    /**
     * Lo que la pantalla necesita para llenar el formulario, sin conocer las tablas (plan D8).
     * - revision: la que se manda de vuelta al guardar.
     * - edad: años cumplidos o «Sin información» (CA-12).
     * - valores: [campo => código|null] (una), [campo => [códigos]] (varias), las columnas de COLUMNAS
     *   ('Y-m-d' o entero, null si no informado) y 'diagnosticos_medicina_general_principal'.
     * - textos: [campo => [código => texto guardado]] de lo que la ficha ya tiene (CA-18, CA-33).
     * - opciones: [campo => [código => texto]]; las listas con « (retirada)» en las que la ficha ya tiene y
     *   se retiraron. Los campos de catálogo traen solo lo que la ficha ya tiene: lo demás se busca.
     * - ocultos: campos de catálogo que no se muestran porque el catálogo está vacío (PA-06).
     *
     * @return array{revision: int, edad: int|string, valores: array, textos: array, opciones: array, ocultos: list<string>}
     */
    public function caracterizacion(UsuarioHc $ficha): array
    {
        Gate::authorize('verCaracterizacion', $ficha);

        $car = $ficha->caracterizacion;
        $actual = $this->respuestasActuales($ficha);
        $hay = ['cie10' => Cie10::query()->exists(), 'paises' => Pais::query()->exists()];
        $valores = $textos = $opciones = $ocultos = [];

        foreach (array_keys(self::COLUMNAS) as $columna) {
            $valor = $car?->{$columna};
            $valores[$columna] = $valor instanceof CarbonInterface ? $valor->format('Y-m-d') : $valor;
        }

        foreach (UsuarioHc::CAMPOS as $campo => $def) {
            $textos[$campo] = array_map(fn (array $r) => $r['texto'], $actual[$campo] ?? []);
            $codigos = array_map('strval', array_keys($textos[$campo]));
            $valores[$campo] = $def['tipo'] === 'una' ? ($codigos[0] ?? null) : $codigos;
            if ($def['tipo'] === 'varias_con_principal') {
                $valores[$campo.'_principal'] = null;
                foreach ($actual[$campo] ?? [] as $codigo => $r) {
                    if ($r['principal']) {
                        $valores[$campo.'_principal'] = (string) $codigo;
                    }
                }
            }

            if (($catalogo = $this->catalogo($campo)) !== null) {
                $opciones[$campo] = $textos[$campo];
                if (! $hay[$catalogo]) {
                    $ocultos[] = $campo;
                }
            } else {
                $opciones[$campo] = UsuarioHc::opciones($this->lista($campo), $textos[$campo]);
            }
        }

        return ['revision' => (int) $ficha->revision, 'edad' => $car?->edad ?? CaracterizacionUsuarioHc::SIN_INFORMACION,
            'valores' => $valores, 'textos' => $textos, 'opciones' => $opciones, 'ocultos' => $ocultos];
    }

    /**
     * La búsqueda de un selector de catálogo ('cie10' o 'paises'): cada palabra en el nombre, o el código
     * por su comienzo; solo habilitados. Devuelve [código => texto], el mismo texto que se guarda.
     *
     * @return array<string, string>
     */
    public function buscarCatalogo(string $catalogo, ?string $texto, int $limite = 50): array
    {
        $modelo = $this->modeloCatalogo($catalogo);
        $palabras = array_slice(array_filter(explode(' ', UsuarioHc::normalizarTexto($texto))), 0, UsuarioHc::BUSQUEDA_MAX_PALABRAS);
        if ($palabras === []) {
            return [];
        }
        $codigo = substr(UsuarioHc::normalizarCodigo($texto), 0, UsuarioHc::BUSQUEDA_MAX_CARACTERES);

        // Las palabras y el código solo traen [a-z0-9] o [A-Z0-9]: no hay % ni _ que escapar.
        return $modelo::query()->where('habilitado', 1)
            ->where(fn ($q) => $q->where(function ($q) use ($palabras) {
                foreach ($palabras as $palabra) {
                    $q->where('nombre_busqueda', 'like', "%{$palabra}%");
                }
            })->orWhere('codigo', 'like', "{$codigo}%"))
            ->orderBy('codigo')->limit(max(1, min($limite, 100)))->get()
            ->mapWithKeys(fn ($fila) => [(string) $fila->codigo => $this->etiquetaCatalogo($catalogo, $fila)])->all();
    }

    /** [campo => [código => ['texto' => ..., 'principal' => bool]]] de lo que la ficha tiene hoy. */
    private function respuestasActuales(UsuarioHc $ficha): array
    {
        $respuestas = [];
        foreach (RespuestaUsuarioHc::where('usuario_hc_id', $ficha->getKey())->orderBy('id')->get() as $fila) {
            $respuestas[$fila->campo][$fila->opcion] = ['texto' => $fila->texto, 'principal' => $fila->principal];
        }

        return $respuestas;
    }

    /** 'cie10', 'paises' o null si el campo sale de una lista de la configuración. */
    private function catalogo(string $campo): ?string
    {
        $fuente = UsuarioHc::CAMPOS[$campo]['fuente'];

        return str_starts_with($fuente, 'catalogo:') ? substr($fuente, 9) : null;
    }

    /** El bloque de la configuración de un campo que no es de catálogo (opciones, retiradas, excluyentes). */
    private function lista(string $campo): array
    {
        $fuente = UsuarioHc::CAMPOS[$campo]['fuente'];

        return $fuente === 'comunas'
            ? ['opciones' => config('repositorio.comunas')]
            : config('repositorio.usuarios_hc.'.substr($fuente, 7), []);
    }

    private function modeloCatalogo(string $catalogo): string
    {
        return match ($catalogo) {
            'cie10' => Cie10::class,
            'paises' => Pais::class,
            default => throw new InvalidArgumentException("Catálogo desconocido: {$catalogo}"),
        };
    }

    /** El texto que se ofrece y se guarda: código y descripción en el CIE-10, el nombre en países. */
    private function etiquetaCatalogo(string $catalogo, Cie10|Pais $fila): string
    {
        return mb_substr($catalogo === 'cie10' ? "{$fila->codigo} - {$fila->nombre}" : $fila->nombre, 0, 255);
    }

    /** @return array<string, string> [código => texto] de los códigos habilitados que existen. */
    private function catalogoHabilitado(string $catalogo, array $codigos): array
    {
        if ($codigos === []) {
            return [];
        }

        return $this->modeloCatalogo($catalogo)::query()->where('habilitado', 1)->whereIn('codigo', $codigos)->get()
            ->mapWithKeys(fn ($fila) => [(string) $fila->codigo => $this->etiquetaCatalogo($catalogo, $fila)])->all();
    }

    /**
     * Revisa lo que llegó (plan D8) y lo deja listo: ['columnas' => [col => valor|null], 'listas' => [campo
     * => [código => texto a guardar]], 'principales' => [campo => código|null]]. Un código se acepta si
     * está vigente en la lista (o habilitado en el catálogo) o si la ficha ya lo tiene (CA-18); el texto
     * de uno que ya tenía es el guardado (CA-33). Junta todos los errores en una sola excepción.
     */
    private function validarCaracterizacion(array $datos, array $actual): array
    {
        $errores = $columnas = $listas = $principales = [];
        $hoy = Carbon::today(config('repositorio.horario.zona'))->toDateString();

        foreach (self::COLUMNAS as $columna => $etiqueta) {
            if (! array_key_exists($columna, $datos)) {
                continue;
            }
            $valor = $datos[$columna];
            $valor = $valor instanceof CarbonInterface ? $valor->format('Y-m-d') : (is_string($valor) ? trim($valor) : $valor);
            $columnas[$columna] = null;
            if ($valor === null || $valor === '') {
                continue;
            }

            if (str_starts_with($columna, 'fecha')) {
                // Piso técnico: un año de cuatro cifras que ningún motor rechace; no es una regla de negocio.
                $valida = is_string($valor) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valor, $m)
                    && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && (int) $m[1] >= 1900;
                if (! $valida) {
                    $errores[$columna] = "Escribe una fecha válida en «{$etiqueta}».";
                } elseif ($columna === 'fecha_nacimiento' && $valor > $hoy) {
                    $errores[$columna] = 'La fecha de nacimiento no puede ser futura.';
                } else {
                    $columnas[$columna] = $valor;
                }
            } else {
                // Entero desde cero y cabe en la columna (smallint sin signo); nada se convierte ni se rellena (CA-11).
                $entero = is_int($valor) ? $valor : (is_string($valor) && ctype_digit($valor) && strlen($valor) <= 5 ? (int) $valor : -1);
                if ($entero < 0 || $entero > 65535) {
                    $errores[$columna] = "«{$etiqueta}» debe ser un número entero desde 0.";
                } else {
                    $columnas[$columna] = $entero;
                }
            }
        }

        foreach (UsuarioHc::CAMPOS as $campo => $def) {
            if (! array_key_exists($campo, $datos)) {
                continue;
            }
            $etiqueta = $def['etiqueta'];
            $crudo = is_array($datos[$campo]) ? $datos[$campo] : [$datos[$campo]];
            $codigos = array_values(array_unique(array_filter(
                array_map(fn ($c) => is_scalar($c) ? trim((string) $c) : '', $crudo), fn (string $c) => $c !== '')));

            if ($def['tipo'] === 'una' && count($codigos) > 1) {
                $errores[$campo] = "En «{$etiqueta}» elige una sola opción.";

                continue;
            }

            $guardadas = array_map(fn (array $r) => $r['texto'], $actual[$campo] ?? []);
            $catalogo = $this->catalogo($campo);
            $lista = $catalogo === null ? $this->lista($campo) : [];
            $ofrecidas = $catalogo === null ? UsuarioHc::opciones($lista, $guardadas) : [];
            $deCatalogo = $catalogo === null ? [] : $this->catalogoHabilitado($catalogo, array_filter($codigos, fn (string $c) => ! array_key_exists($c, $guardadas)));

            $textos = [];
            foreach ($codigos as $codigo) {
                $texto = match (true) {
                    array_key_exists($codigo, $guardadas) => $guardadas[$codigo],
                    $catalogo !== null => $deCatalogo[$codigo] ?? null,
                    default => isset($ofrecidas[$codigo]) ? ($lista['opciones'][$codigo] ?? null) : null,
                };
                if ($texto === null) {
                    $errores[$campo] = "Elige una opción de la lista en «{$etiqueta}».";

                    continue 2;
                }
                $textos[$codigo] = $texto;
            }

            if ($catalogo === null && UsuarioHc::chocanExcluyentes($lista, $codigos)) {
                $excluyente = array_values(array_intersect($codigos, array_map('strval', $lista['excluyentes'])))[0];
                $errores[$campo] = "En «{$etiqueta}», «{$textos[$excluyente]}» no se puede elegir junto con otras opciones.";

                continue;
            }

            if ($def['tipo'] === 'varias_con_principal') {
                $principal = $datos[$campo.'_principal'] ?? null;
                $principal = is_scalar($principal) ? trim((string) $principal) : '';
                if ($codigos !== [] && ! in_array($principal, $codigos, true)) {
                    $errores[$campo.'_principal'] = 'Marca cuál de los diagnósticos es el principal.';

                    continue;
                }
                $principales[$campo] = $codigos === [] ? null : $principal;
            }

            $listas[$campo] = $textos;
        }

        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }

        return ['columnas' => $columnas, 'listas' => $listas, 'principales' => $principales];
    }

    /**
     * Las filas del historial de lo que de verdad cambia. 'pide_motivo' (PA-04): el campo ya tenía valor
     * (en las de varias, ya tenía alguna opción); llenar uno vacío no lo pide, pero queda igual.
     *
     * @return list<array<string, mixed>>
     */
    private function compararCaracterizacion(?CaracterizacionUsuarioHc $car, array $actual, array $nuevos): array
    {
        $filas = [];
        $fila = fn (string $etiqueta, string $campo, ?string $codigoAntes, ?string $codigoDespues, ?string $antes, ?string $despues, bool $pide) => [
            'seccion' => 'caracterizacion', 'etiqueta' => $etiqueta, 'campo' => $campo, 'codigo_antes' => $codigoAntes,
            'codigo_despues' => $codigoDespues, 'antes' => $antes, 'despues' => $despues, 'pide_motivo' => $pide,
        ];

        foreach ($nuevos['columnas'] as $columna => $despues) {
            $antes = $car?->{$columna};
            $antes = $antes instanceof CarbonInterface ? $antes->format('Y-m-d') : ($antes === null ? null : (string) $antes);
            $despues = $despues === null ? null : (string) $despues;
            if ($antes !== $despues) {
                $filas[] = $fila(self::COLUMNAS[$columna], $columna, null, null, $antes, $despues, $antes !== null);
            }
        }

        foreach ($nuevos['listas'] as $campo => $textos) {
            $def = UsuarioHc::CAMPOS[$campo];
            $antes = array_map(fn (array $r) => $r['texto'], $actual[$campo] ?? []);
            $sale = array_diff_key($antes, $textos);
            $entra = array_diff_key($textos, $antes);
            $tenia = $antes !== [];

            if ($def['tipo'] === 'una') {
                if ($sale !== [] || $entra !== []) {
                    $filas[] = $fila($def['etiqueta'], $campo, ($c = array_key_first($antes)) === null ? null : (string) $c,
                        ($d = array_key_first($textos)) === null ? null : (string) $d, $antes ? reset($antes) : null, $textos ? reset($textos) : null, $tenia);
                }

                continue;
            }

            foreach ($sale as $codigo => $texto) {
                $filas[] = $fila($def['etiqueta'], $campo, (string) $codigo, null, $texto, null, $tenia);
            }
            foreach ($entra as $codigo => $texto) {
                $filas[] = $fila($def['etiqueta'], $campo, null, (string) $codigo, null, $texto, $tenia);
            }

            if ($def['tipo'] === 'varias_con_principal') {
                $antesPrincipal = null;
                foreach ($actual[$campo] ?? [] as $codigo => $r) {
                    $antesPrincipal = $r['principal'] ? (string) $codigo : $antesPrincipal;
                }
                $despuesPrincipal = $nuevos['principales'][$campo];
                if ($antesPrincipal !== $despuesPrincipal) {
                    $filas[] = $fila($def['etiqueta'].' (principal)', $campo.'_principal', $antesPrincipal, $despuesPrincipal,
                        $antesPrincipal === null ? null : $antes[$antesPrincipal], $despuesPrincipal === null ? null : $textos[$despuesPrincipal],
                        $antesPrincipal !== null);
                }
            }
        }

        return $filas;
    }

    /** Escribe las columnas y las respuestas que cambian; las demás filas no se tocan (conservan su texto). */
    private function escribirCaracterizacion(UsuarioHc $ficha, ?CaracterizacionUsuarioHc $car, array $actual, array $nuevos, array $cambiados): void
    {
        $columnas = array_intersect_key($nuevos['columnas'], $cambiados);
        if ($columnas !== []) {
            ($car ?? new CaracterizacionUsuarioHc(['usuario_hc_id' => $ficha->getKey()]))->forceFill($columnas)->save();
        }

        foreach ($nuevos['listas'] as $campo => $textos) {
            if (! isset($cambiados[$campo]) && ! isset($cambiados[$campo.'_principal'])) {
                continue;
            }
            $propias = RespuestaUsuarioHc::where('usuario_hc_id', $ficha->getKey())->where('campo', $campo);

            if (($sale = array_keys(array_diff_key($actual[$campo] ?? [], $textos))) !== []) {
                (clone $propias)->whereIn('opcion', array_map('strval', $sale))->delete();
            }
            foreach (array_diff_key($textos, $actual[$campo] ?? []) as $codigo => $texto) {
                RespuestaUsuarioHc::create(['usuario_hc_id' => $ficha->getKey(), 'campo' => $campo,
                    'fuente' => Str::after(UsuarioHc::CAMPOS[$campo]['fuente'], ':'), 'opcion' => (string) $codigo,
                    'texto' => $texto, 'principal' => false]);
            }
            if (UsuarioHc::CAMPOS[$campo]['tipo'] === 'varias_con_principal') {
                (clone $propias)->update(['principal' => false]);
                if (($principal = $nuevos['principales'][$campo]) !== null) {
                    (clone $propias)->where('opcion', $principal)->update(['principal' => true]);
                }
            }
        }
    }

    /** Aviso claro si la ficha cambió desde que se abrió el formulario (CA-15). */
    private function exigirRevision(UsuarioHc $ficha, int $revision): void
    {
        if ((int) $ficha->revision !== $revision) {
            $this->rechazarRevision();
        }
    }

    /** La identificación siempre pide motivo (PA-04, CA-37). También el espacio duro cuenta como vacío. */
    private function exigirMotivo(?string $motivo): string
    {
        $motivo = $this->recortarMotivo($motivo);
        if ($motivo === '') {
            throw ValidationException::withMessages(['motivo' => 'Escribe el motivo de la corrección.']);
        }

        return $motivo;
    }

    /**
     * Quita los espacios de los extremos y aplica el tope de largo. El tope va aquí, y no solo en los
     * formularios, porque la caracterización (Livewire) y DOC-27 llaman al servicio sin un FormRequest.
     */
    private function recortarMotivo(?string $motivo): string
    {
        $motivo = $this->recortar($motivo);
        if (mb_strlen($motivo) > self::MOTIVO_MAXIMO) {
            throw ValidationException::withMessages(['motivo' => 'El motivo puede tener hasta '.self::MOTIVO_MAXIMO.' caracteres.']);
        }

        return $motivo;
    }

    /** Quita los espacios de los extremos, también el espacio duro. */
    private function recortar(?string $texto): string
    {
        return preg_replace('/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', (string) $texto) ?? '';
    }

    /**
     * PA-31: la causa se exige solo al pasar de «Viva» a «Fallecida»; una ya escrita no se vacía mientras
     * siga «Fallecida»; una fallecida sin causa se corrige sin escribirla (CA-41, CA-47). Si no llegó, es
     * la que hay. El largo se cuenta ya recortada (CA-40).
     */
    private function exigirCausa(UsuarioHc $ficha, array $nuevos): void
    {
        if (($nuevos['estado_vital'] ?? $ficha->estado_vital) !== UsuarioHc::FALLECIDA) {
            return;
        }

        $antes = $this->causaVigente($ficha);
        $despues = array_key_exists('causa_fallecimiento', $nuevos) ? $nuevos['causa_fallecimiento'] : $antes;

        if (mb_strlen((string) $despues) > self::CAUSA_MAXIMO) {
            throw ValidationException::withMessages(['causa_fallecimiento' => 'La causa de fallecimiento puede tener hasta '.self::CAUSA_MAXIMO.' caracteres.']);
        }
        if ($despues !== null && $despues !== '') {
            return;
        }
        if ($ficha->estado_vital === UsuarioHc::VIVA) {
            throw ValidationException::withMessages(['causa_fallecimiento' => 'Escribe la causa de fallecimiento; si no se conoce, escribe «No se conoce».']);
        }
        if ($antes !== null && $antes !== '') {
            throw ValidationException::withMessages(['causa_fallecimiento' => 'La causa de fallecimiento no se puede dejar vacía mientras la persona esté fallecida; si no se conoce, escribe «No se conoce».']);
        }
    }

    /** La causa que hay hoy, leída de la base y no de una relación que pudo cargarse antes. */
    private function causaVigente(UsuarioHc $ficha): ?string
    {
        return $ficha->caracterizacion()->value('causa_fallecimiento');
    }

    /** Escribe la causa; crea la fila de caracterización si la ficha nunca se caracterizó. */
    private function escribirCausa(UsuarioHc $ficha, ?string $causa): void
    {
        $car = $ficha->caracterizacion()->first() ?? new CaracterizacionUsuarioHc(['usuario_hc_id' => $ficha->getKey()]);
        $car->forceFill(['causa_fallecimiento' => $causa])->save();
        $ficha->unsetRelation('caracterizacion');
    }

    /** Solo «viva» o «fallecida», también para quien llama sin pasar por el formulario (DOC-27). */
    private function exigirEstado(mixed $estado): void
    {
        if (! in_array($estado, [UsuarioHc::VIVA, UsuarioHc::FALLECIDA], true)) {
            throw ValidationException::withMessages(['estado_vital' => 'Elige «Viva» o «Fallecida».']);
        }
    }

    private function rechazarRevision(): never
    {
        throw ValidationException::withMessages([
            'revision' => 'Otra persona cambió esta ficha mientras la editabas. Recarga la página para ver sus cambios.',
        ]);
    }

    /**
     * Solo los campos de identificación que llegaron. «Viva» deja la fecha en nulo; el texto vacío,
     * nulo (la ficha en mayúsculas y recortada ya viene del formulario).
     *
     * @return array<string, mixed>
     */
    private function nuevosValores(UsuarioHc $ficha, array $datos): array
    {
        $nuevos = array_intersect_key($datos, self::IDENTIFICACION);
        foreach ($nuevos as $campo => $valor) {
            $nuevos[$campo] = is_string($valor) && trim($valor) === '' ? null : $valor;
        }

        $estado = $nuevos['estado_vital'] ?? $ficha->estado_vital;
        if ($estado === UsuarioHc::VIVA) {
            $nuevos['fecha_fallecimiento'] = null;
        }
        // La causa: recortada (también el espacio duro), vacía es nula; con «Viva», nula siempre (PA-32).
        // Si no llega, no está en $nuevos y no cambia.
        if ($estado === UsuarioHc::VIVA) {
            $nuevos['causa_fallecimiento'] = null;
        } elseif (array_key_exists('causa_fallecimiento', $nuevos)) {
            // El navegador manda cada salto de línea como CRLF: se guarda y se cuenta como uno (CA-40).
            $causa = is_string($nuevos['causa_fallecimiento']) ? $this->recortar(str_replace(["\r\n", "\r"], "\n", $nuevos['causa_fallecimiento'])) : '';
            $nuevos['causa_fallecimiento'] = $causa === '' ? null : $causa;
        }
        // Con «Sin documento» el número queda vacío (§2); el formulario ya lo exige.
        if (($nuevos['tipo_documento'] ?? $ficha->tipo_documento) === UsuarioHc::SIN_DOCUMENTO) {
            $nuevos['numero_documento'] = null;
        }

        return $nuevos;
    }

    /**
     * Los campos que de verdad cambian: [campo => fila del historial sin autor ni motivo].
     *
     * @return array<string, array<string, mixed>>
     */
    private function comparar(UsuarioHc $ficha, array $nuevos): array
    {
        $filas = [];

        // En el orden de IDENTIFICACION, no en el que llegó el formulario.
        foreach (array_intersect_key(self::IDENTIFICACION, $nuevos) as $campo => $_) {
            $despues = $nuevos[$campo];
            $antes = match ($campo) {
                'fecha_fallecimiento' => $ficha->fecha_fallecimiento?->format('Y-m-d'),
                'causa_fallecimiento' => $this->causaVigente($ficha),
                default => $ficha->{$campo},
            };
            if ((string) $antes === (string) $despues) {
                continue;
            }

            $fila = ['etiqueta' => self::IDENTIFICACION[$campo], 'campo' => $campo, 'codigo_antes' => null,
                'codigo_despues' => null, 'antes' => $antes, 'despues' => $despues];

            // Lo legible: el texto del tipo de documento y «Viva»/«Fallecida», con el código aparte.
            if ($campo === 'tipo_documento') {
                $fila['codigo_antes'] = $antes;
                $fila['codigo_despues'] = $despues;
                $fila['antes'] = $ficha->tipo_documento_texto;
                $fila['despues'] = config("repositorio.usuarios_hc.tipos_documento.opciones.{$despues}", $despues);
            } elseif ($campo === 'estado_vital') {
                $fila['antes'] = $antes === UsuarioHc::FALLECIDA ? 'Fallecida' : 'Viva';
                $fila['despues'] = $despues === UsuarioHc::FALLECIDA ? 'Fallecida' : 'Viva';
            }

            $filas[$campo] = $fila;
        }

        return $filas;
    }

    /**
     * El historial, igual para cualquier guardado: una fila por campo, con el mismo autor, motivo y
     * hora. Sección «identificacion» (o «foto») y el componente del contexto (para el líder, donde está parado).
     */
    private function historial(UsuarioHc $ficha, array $filas, ?string $motivo): void
    {
        foreach ($filas as $fila) {
            CambioUsuarioHc::create([
                'usuario_hc_id' => $ficha->getKey(),
                'user_id' => auth()->id(),
                'componente_id' => $this->contexto->componenteId(),
                'seccion' => $fila['seccion'] ?? 'identificacion',
                'campo' => $fila['campo'],
                'codigo_antes' => $fila['codigo_antes'],
                'codigo_despues' => $fila['codigo_despues'],
                'antes' => $fila['antes'],
                'despues' => $fila['despues'],
                'motivo' => $motivo,
            ]);
        }
    }

    /**
     * Auditoría sin valores (CA-30): solo las etiquetas y el motivo, planos (la pantalla de
     * Auditoría hace implode de cada valor; un arreglo anidado daría error 500).
     *
     * @param  list<string>  $etiquetas
     * @return list<string>
     */
    private function auditar(UsuarioHc $ficha, array $etiquetas, ?string $motivo): array
    {
        $this->auditor->registrar(AccionAuditoria::UsuarioHcActualizado, $ficha,
            // Sin el nombre: si lo corregido es el nombre, la descripción diría el valor nuevo (CA-30).
            "Corrigió la ficha n.º {$ficha->getKey()}", ['cambios' => $etiquetas] + ($motivo !== null ? ['motivo' => $motivo] : []));

        return $etiquetas;
    }

    /**
     * El nombre completo, el documento (tipo o número) o la ficha que cambian quedan como dato
     * anterior buscable (CA-04); el número de ficha viejo queda libre para otra persona (§1).
     */
    private function guardarIdentidades(UsuarioHc $ficha, array $antes): void
    {
        $anteriores = [
            IdentidadUsuarioHc::NOMBRE => $ficha->nombre_completo !== $antes['nombre'] ? $antes['nombre'] : null,
            IdentidadUsuarioHc::DOCUMENTO => ($ficha->numero_documento !== $antes['documento'] || $ficha->tipo_documento !== $antes['tipo'])
                ? $antes['documento'] : null,
            IdentidadUsuarioHc::FICHA => $ficha->numero_ficha !== $antes['ficha'] ? $antes['ficha'] : null,
        ];

        foreach (array_filter($anteriores, fn ($valor) => filled($valor)) as $campo => $valor) {
            IdentidadUsuarioHc::create(['usuario_hc_id' => $ficha->getKey(), 'campo' => $campo, 'valor' => $valor,
                'user_id' => auth()->id(), 'componente_id' => $this->contexto->componenteId()]);
        }
    }
}
