<?php

namespace App\Http\Controllers\Admin\SeguridadCctv;

use App\Enums\AccionAuditoria;
use App\Models\CasoCctv;
use App\Models\Documento;
use App\Models\Nodo;
use App\Models\User;
use App\Services\AlmacenamientoDocumentos;
use App\Services\Auditor;
use App\Support\ResumenCctv;
use App\Support\Xlsx;
use App\Support\ZipEvidencias;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Reporte de Seguridad CCTV (DOC-33): cifras, Excel y ZIP con las imágenes. Los tres
 * usan los mismos filtros (v1.4, §12). Las cifras nunca cuentan los anulados.
 */
class ReporteController
{
    /** Las de siempre primero; la trazabilidad de la v1.4 (CA-35), al final para no mover columnas. */
    private const ENCABEZADOS = [
        'Caso', 'Estado', 'Entidad', 'Requerimiento', 'Comuna', 'Nodo', 'Se le pasó a', 'Descripción', 'Ubicación', 'Punto crítico',
        'Cédula de quien atendió', 'Quién atendió', 'Cargo', 'Atendido', 'Tiempo de respuesta', 'Justificación', 'Cerrado',
        'Soporte', 'Evidencia 1', 'Evidencia 2', 'Evidencia 3',
        'Registró', 'Registrado', 'Cerró', 'Motivo del cierre sin enlace', 'Anuló', 'Anulado', 'Motivo de anulación', '¿Se hizo la derivación?',
    ];

    public const ESTADOS = [
        CasoCctv::ABIERTO => 'Abiertos',
        CasoCctv::ATENDIDO => 'Atendidos',
        CasoCctv::CERRADO => 'Cerrados',
        CasoCctv::ANULADO => 'Anulados',
    ];

    private const RELACIONES = [
        'nodo', 'asignado', 'puntoCritico', 'creador', 'cerrador', 'anulador',
        'soporte.versionActual', 'evidencia1.versionActual', 'evidencia2.versionActual', 'evidencia3.versionActual',
    ];

    public function __construct(
        private AlmacenamientoDocumentos $almacenamiento,
        private Auditor $auditor,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', CasoCctv::class);
        $filtros = $this->filtros($request);

        return view('admin.seguridad-cctv.reporte', [
            'filtros' => $filtros,
            'desde' => $filtros['desde'],
            'hasta' => $filtros['hasta'],
            'resumen' => ResumenCctv::de($this->sinAnulados($this->consulta($filtros)->get())),
            'nodos' => Nodo::whereHas('componente')->orderBy('orden')->pluck('nombre', 'id'),
            'estados' => self::ESTADOS,
            'opcionesCreador' => CasoCctv::opcionesCreador(),
        ]);
    }

    public function exportar(Request $request): BinaryFileResponse
    {
        Gate::authorize('viewAny', CasoCctv::class);
        $filtros = $this->filtros($request);
        $casos = $this->consulta($filtros)->with(self::RELACIONES)->get();

        $excel = tempnam(sys_get_temp_dir(), 'cctv');

        try {
            $this->excel($casos, $filtros, $request->user(), $excel);
        } catch (Throwable $e) {
            @unlink($excel);

            throw $e;
        }

        return response()->download($excel, $this->nombre($filtros, 'xlsx'))->deleteFileAfterSend();
    }

    /** CA-36 y CA-37: el Excel y una carpeta por caso con sus imágenes, si caben en el tope. */
    public function imagenes(Request $request): BinaryFileResponse|RedirectResponse
    {
        Gate::authorize('descargarImagenes', CasoCctv::class);
        $filtros = $this->filtros($request);
        $casos = $this->consulta($filtros)->with(self::RELACIONES)->get();
        $usuario = $request->user();

        $paquete = new ZipEvidencias($this->almacenamiento);
        foreach ($casos as $caso) {
            if ($usuario->can('verImagenes', $caso)) {
                foreach ($caso->archivos() as $campo => $documento) {
                    $paquete->agregar($this->enZip($caso, $campo), $documento?->versionActual);
                }
            }
        }

        if ($mensaje = $paquete->excedido()) {
            return redirect()->route('admin.turnos.cctv.reporte', $request->query())->withErrors(['zip' => $mensaje]);
        }

        set_time_limit(config('repositorio.zip_reportes.segundos'));
        $excel = tempnam(sys_get_temp_dir(), 'cctv');
        $zip = tempnam(sys_get_temp_dir(), 'cctvzip');

        // Un ZIP que falla no deja temporales: el Excel lleva nombres y cédulas.
        try {
            $this->excel($casos, $filtros, $usuario, $excel, paraZip: true);
            $paquete->guardar($zip, $excel, $this->nombre($filtros, 'xlsx'));

            $this->auditor->registrar(
                AccionAuditoria::CasoCctvImagenesDescargadas,
                null,
                "Descargó {$paquete->cantidad()} imágenes de {$casos->count()} casos de Seguridad CCTV ({$filtros['desde']} a {$filtros['hasta']})",
                ['filtros' => $filtros, 'casos' => $casos->count(), 'archivos' => $paquete->cantidad(), 'mb' => $paquete->megas()],
            );
        } catch (Throwable $e) {
            @unlink($zip);

            throw $e;
        } finally {
            @unlink($excel);
        }

        return response()->download($zip, $this->nombre($filtros, 'zip'))->deleteFileAfterSend();
    }

    /**
     * Los filtros de §12, validados; fechas por defecto, el mes en curso.
     *
     * @return array{desde: string, hasta: string, estado: ?string, entidad: ?string, comuna: ?string, nodo: ?int, q: ?string, creador: ?string}
     */
    private function filtros(Request $request): array
    {
        $datos = $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
            'estado' => ['nullable', Rule::in(array_keys(self::ESTADOS))],
            'entidad' => ['nullable', Rule::in(array_keys(CasoCctv::ENTIDADES))],
            'comuna' => ['nullable', Rule::in(['sin', ...array_map('strval', array_keys(config('repositorio.comunas')))])],
            'nodo' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
            'creador' => ['nullable', Rule::in(array_map('strval', array_keys(CasoCctv::opcionesCreador())))],
        ]);

        return [
            'desde' => $datos['desde'] ?? now()->startOfMonth()->toDateString(),
            'hasta' => $datos['hasta'] ?? now()->endOfMonth()->toDateString(),
            'estado' => $datos['estado'] ?? null,
            'entidad' => $datos['entidad'] ?? null,
            'comuna' => $datos['comuna'] ?? null,
            'nodo' => isset($datos['nodo']) ? (int) $datos['nodo'] : null,
            'q' => filled($datos['q'] ?? null) ? trim($datos['q']) : null,
            'creador' => $datos['creador'] ?? null,
        ];
    }

    /**
     * Una sola consulta plana: los scopes de dependencia y componente actúan solos.
     * Sin estado, todos menos los anulados (CA-33).
     */
    private function consulta(array $filtros): Builder
    {
        return CasoCctv::query()
            ->requeridoEntre($filtros['desde'], $filtros['hasta'])
            ->when($filtros['estado'], fn (Builder $q, string $estado): Builder => $q->where('estado', $estado),
                fn (Builder $q): Builder => $q->where('estado', '!=', CasoCctv::ANULADO))
            ->when($filtros['entidad'], fn (Builder $q, string $entidad): Builder => $q->where('entidad', $entidad))
            ->when($filtros['comuna'] === 'sin', fn (Builder $q): Builder => $q->whereNull('comuna'))
            ->when(ctype_digit((string) $filtros['comuna']), fn (Builder $q): Builder => $q->where('comuna', (int) $filtros['comuna']))
            ->when($filtros['nodo'], fn (Builder $q, int $nodo): Builder => $q->where('nodo_id', $nodo))
            ->registradoPor($filtros['creador'])
            ->when($filtros['q'], function (Builder $q, string $buscado): Builder {
                $texto = '%'.$buscado.'%';
                $numero = preg_match('/^(?:cctv\s*-?\s*)?0*(\d+)$/i', $buscado, $m) ? (int) $m[1] : null;

                return $q->where(fn (Builder $q): Builder => $q->whereTexto('nombre', $texto)->orWhereTexto('cedula', $texto)
                    ->orWhereTexto('descripcion', $texto)->orWhereTexto('ubicacion', $texto)
                    ->orWhereTexto('entidad_otra', $texto)->orWhereTexto('punto_critico_otro', $texto)
                    ->when($numero !== null, fn (Builder $q): Builder => $q->orWhere('numero', $numero)));
            })
            ->orderBy('requerido_at')->orderBy('id');
    }

    /** Las cifras nunca cuentan los anulados, aunque el filtro los pida (§10). */
    private function sinAnulados(Collection $casos): Collection
    {
        return $casos->reject(fn (CasoCctv $c): bool => $c->estado === CasoCctv::ANULADO)->values();
    }

    /** El nombre de una imagen dentro del ZIP, sin extensión: «CCTV-007 2026-12-03/soporte». */
    private function enZip(CasoCctv $caso, string $campo): string
    {
        return "{$caso->codigo()} {$caso->requerido_at->format('Y-m-d')}/{$campo}";
    }

    /** $paraZip: el Excel que va dentro del ZIP, con miniatura y enlace a la imagen del ZIP. */
    private function excel(Collection $casos, array $filtros, User $usuario, string $ruta, bool $paraZip = false): string
    {
        $resumen = ResumenCctv::de($this->sinAnulados($casos));

        $cifras = [
            ['Filtros', $this->filtrosLegibles($filtros)],
            ['Casos del rango (sin anulados)', $resumen['total']],
            ...$this->pares($resumen['estados']),
            ...$this->pares($resumen['tiempos'] ?? []),
            ['Por entidad', ''],
            ...$this->pares($resumen['entidades']),
            ['Por comuna', ''],
            ...$this->pares($resumen['comunas']),
        ];

        return Xlsx::libro($ruta, [
            'Casos' => [self::ENCABEZADOS, $casos->map(fn (CasoCctv $c): array => $this->fila($c, $usuario->can('verImagenes', $c), $paraZip))],
            'Resumen' => [["Del {$filtros['desde']} al {$filtros['hasta']}", 'Cantidad o tiempo'], $cifras],
        ]);
    }

    private function filtrosLegibles(array $f): string
    {
        $nodo = $f['nodo'] ? Nodo::find($f['nodo'])?->nombre : null;

        return collect([
            $f['estado'] ? 'Estado: '.self::ESTADOS[$f['estado']] : 'Estado: todos menos anulados',
            $f['entidad'] ? 'Entidad: '.CasoCctv::ENTIDADES[$f['entidad']] : null,
            match (true) {
                $f['comuna'] === 'sin' => 'Comuna: sin comuna',
                $f['comuna'] !== null => "Comuna: {$f['comuna']} · ".config('repositorio.comunas')[(int) $f['comuna']],
                default => null,
            },
            $nodo ? "Nodo: {$nodo}" : null,
            $f['creador'] ? 'Registró: '.($f['creador'] === 'sin' ? 'sin usuario' : User::find($f['creador'])?->name) : null,
            $f['q'] ? "Búsqueda: «{$f['q']}»" : null,
        ])->filter()->join(' · ');
    }

    /** @return list<array{0: string, 1: int|string}> */
    private function pares(array $cifras): array
    {
        return collect($cifras)->map(fn (int|string $n, string $k): array => [$k, $n])->values()->all();
    }

    /** CA-34: enlace a la imagen para quien puede abrirla (CA-19); sin permiso, solo «Con archivo». */
    private function fila(CasoCctv $c, bool $conEnlace, bool $paraZip = false): array
    {
        $archivo = fn (string $campo, ?Documento $d): array|string|null => $this->archivoEnCelda($c, $campo, $d, $conEnlace, $paraZip);

        return [
            $c->codigo(), ucfirst($c->estado), $c->entidadLegible(), $c->requerido_at->format('d/m/Y H:i'), $c->nombreComuna(),
            $c->nodo?->nombre ?? 'Sin nodo', $c->asignado?->nombre ?? 'Sin asignar', $c->descripcion, $c->ubicacion, $c->puntoLegible(), $c->cedula, $c->nombre, $c->cargo,
            $c->atendido_at?->format('d/m/Y H:i'), $c->estado === CasoCctv::ANULADO ? null : $c->tiempoLegible(), $c->justificacion, $c->cerrado_at?->format('d/m/Y H:i'),
            $archivo('soporte', $c->soporte), $archivo('evidencia1', $c->evidencia1), $archivo('evidencia2', $c->evidencia2), $archivo('evidencia3', $c->evidencia3),
            $c->creador?->name, $c->created_at?->format('d/m/Y H:i'), $c->cerrador?->name, $c->motivo_cierre_sin_enlace,
            $c->anulador?->name, $c->anulado_at?->format('d/m/Y H:i'), $c->motivo_anulacion, $c->derivacionLegible(),
        ];
    }

    /** En el ZIP (CA-36): miniatura (si es foto) y «Ver imagen» a la imagen de la carpeta del caso. */
    private function archivoEnCelda(CasoCctv $caso, string $campo, ?Documento $documento, bool $conEnlace, bool $paraZip): array|string|null
    {
        $version = $documento?->versionActual;

        if ($version === null || ! $this->almacenamiento->existe($version)) {
            return null;
        }

        if ($paraZip && $conEnlace) {
            return ($this->almacenamiento->miniatura($version) ?? [])
                + ['url' => "{$this->enZip($caso, $campo)}.{$version->extension}", 'texto' => 'Ver imagen'];
        }

        return $conEnlace
            ? ['url' => route('admin.turnos.cctv.archivo', [$caso, $campo]), 'texto' => 'Ver imagen']
            : 'Con archivo';
    }

    private function nombre(array $filtros, string $extension): string
    {
        return "seguridad-cctv_{$filtros['desde']}_{$filtros['hasta']}.{$extension}";
    }
}
