<?php

namespace App\Http\Controllers\Admin\Turnos;

use App\Enums\AccionAuditoria;
use App\Http\Controllers\Controller;
use App\Models\Colaborador;
use App\Models\Derivacion;
use App\Models\Documento;
use App\Models\Nodo;
use App\Notifications\CasoAtendido;
use App\Services\AlmacenamientoDocumentos;
use App\Services\Auditor;
use App\Support\Xlsx;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;
use ZipArchive;

/**
 * DERIVACIONES Y RESPUESTA TERRITORIAL (DOC-20): la oficina crea el caso
 * (CasoDerivacionController) y la persona de campo lo atiende por su enlace.
 * Aquí está la trazabilidad: la lista, la ficha, la corrección de textos
 * (Edición), la de horas y el cierre a mano (solo el superadministrador, en
 * contingencia), el borrado y el reporte (Excel y ZIP con las fotos).
 */
class DerivacionController extends Controller
{
    /**
     * Los encabezados del reporte, tal cual la hoja de cálculo de siempre. Lo
     * de DOC-20 va al final para no mover las columnas viejas.
     */
    public const ENCABEZADOS = [
        'Marca temporal', 'CC DE QUIEN ESCALA LA NOVEDAD', 'NOMBRE DE QUIEN ESCALA LA NOVEDAD',
        'CARGO DE QUIEN ESCALA LA NOVEDAD', 'NODO QUE ATIENDE EL REQUERIEMIENTO', 'FECHA DEL REQUERIMIENTO',
        'HORA DEL REQUERIMIENTO', 'ENTIDAD QUE SOLICITA EL REQUERIMIENTO', 'SOPORTE DEL REQUERIMIENTO',
        'DESCRIPCION DEL CASO', 'UBICACION DEL REQUERIMIENTO', 'EVIDENCIAS # 1', 'EVIDENCIAS # 2',
        'EVIDENCIAS # 3', 'HORA DE RESPUESTA', 'TIEMPO DE RESPUESTA', 'JUSTIFICACION EN CASO DE NO CUMPLIR',
        'ESTADO', 'RESPUESTA', 'RESPONDIDA POR', 'FECHA Y HORA DE RESPUESTA',
        'CÓDIGO DEL CASO', 'QUIÉN LO CREÓ', 'FECHA Y HORA DE CREACIÓN', 'FECHA Y HORA DE ATENCIÓN',
        '¿SE CUMPLIÓ EL REQUERIMIENTO?', 'OBSERVACIÓN',
        'COMUNA', 'GESTIÓN REALIZADA', 'ORIGEN',
    ];

    /** DOC-23: cuántos casos se ven por página. */
    public const POR_PAGINA = [25, 50, 100];

    /** Cuánto dura el enlace a un PDF de soporte dentro del Excel. */
    public const DIAS_ENLACE = 30;

    /** Lo que solo cambia el superadministrador (corregirHoras). */
    protected const CAMPOS_HORAS = ['fecha_requerimiento', 'hora_requerimiento', 'atendida_at', 'hora_respuesta', 'cumplio_requerimiento'];

    public function __construct(
        protected Auditor $auditor,
        protected AlmacenamientoDocumentos $almacenamiento,
    ) {
    }

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Derivacion::class);

        return view('admin.turnos.derivaciones.index', [
            'derivaciones' => $this->consulta($request)->paginate($this->porPagina($request))->withQueryString(),
            'porPagina' => $this->porPagina($request),
            'nodos' => Nodo::whereHas('componente')->with('componente')->orderBy('nombre')->get(),
            'traza' => $this->trazabilidad($request),
        ]);
    }

    /** 25, 50 o 100; cualquier otro valor, lo de la plataforma. */
    protected function porPagina(Request $request): int
    {
        $pedido = $request->integer('por_pagina');

        return in_array($pedido, self::POR_PAGINA, true) ? $pedido : (int) config('repositorio.por_pagina');
    }

    /**
     * El seguimiento del filtro: cuántos hay abiertos (y vencidos), cuántos se
     * atendieron a tiempo, qué nodos tienen casos sin atender y cuántos
     * atendió cada persona de campo.
     */
    protected function trazabilidad(Request $request): array
    {
        $base = fn () => $this->consulta($request)->reorder()->setEagerLoads([]);
        $meta = Derivacion::META_MINUTOS;
        $cuenta = 'count(*) as total, sum(case when tiempo_respuesta_min <= ? then 1 else 0 end) as a_tiempo, avg(tiempo_respuesta_min) as promedio';

        $pendientes = $base()->where('estado', Derivacion::PENDIENTE)->with('nodo')->orderBy('id')->get();
        $solucionadas = $base()->where('estado', Derivacion::SOLUCIONADA)->toBase()->selectRaw($cuenta, [$meta])->first();

        return [
            'pendientes' => $pendientes->count(),
            'vencidas' => $pendientes->reject->cumplio()->count(),
            'solucionadas' => (int) $solucionadas->total,
            'a_tiempo' => (int) $solucionadas->a_tiempo,
            'promedio' => $solucionadas->promedio !== null ? Derivacion::duracion((int) round($solucionadas->promedio)) : null,
            // Quién no: los nodos con casos sin atender, el más atrasado primero.
            'sin_respuesta' => $pendientes->groupBy(fn ($d) => $d->nodo?->nombre ?? 'Sin nodo')
                ->map(fn ($casos) => ['casos' => $casos->count(), 'vencidas' => $casos->reject->cumplio()->count(), 'mas_antigua' => $casos->max->minutos()])
                ->sortByDesc('mas_antigua'),
            // Quién sí: cada persona de campo que atendió casos DC. Los registros
            // anteriores los respondía un líder: su nombre sigue en la ficha y en el Excel.
            'personas' => $base()->where('estado', Derivacion::SOLUCIONADA)->whereNotNull('numero')->toBase()
                ->selectRaw("nombre, cedula, {$cuenta}", [$meta])
                ->groupBy('colaborador_id', 'nombre', 'cedula')->orderByDesc('total')
                ->orderBy('nombre')->orderBy('colaborador_id')->orderBy('cedula')->get(),
        ];
    }

    public function show(Derivacion $derivacion): View
    {
        $this->authorize('view', $derivacion);

        $contingencia = $derivacion->estaPendiente() && request()->user()->can('corregirHoras', $derivacion);

        return view('admin.turnos.derivaciones.show', [
            'derivacion' => $derivacion->load(['nodo', 'componente', 'creador', 'respondedor', ...Documento::conAutoria('soporte', 'evidencia1', 'evidencia2', 'evidencia3')]),
            'contingencia' => $contingencia,
            'colaboradores' => $contingencia ? Colaborador::activos()->where('componente_id', $derivacion->componente_id)->orderBy('nombre')->get() : collect(),
            'nodosActivos' => $contingencia ? $derivacion->componente->nodos()->activos()->orderBy('nombre')->get() : collect(),
            'usaNodos' => $derivacion->componente->usaNodos(),
        ]);
    }

    public function edit(Derivacion $derivacion): View
    {
        $this->authorize('update', $derivacion);

        return view('admin.turnos.derivaciones.edit', [
            'derivacion' => $derivacion,
            'nodos' => $derivacion->componente->nodos()->activos()->orderBy('nombre')->get(),
            'usaNodos' => $derivacion->componente->usaNodos(),
            'horas' => request()->user()->can('corregirHoras', $derivacion),
        ]);
    }

    /**
     * Edición y Coordinación corrigen los textos. Las horas y el ¿se cumplió?
     * solo los cambia el superadministrador, con motivo: si alguien más los
     * manda, se ignoran (solo se valida y se guarda lo que le toca).
     */
    public function update(Request $request, Derivacion $derivacion): RedirectResponse
    {
        $this->authorize('update', $derivacion);

        $horas = $request->user()->can('corregirHoras', $derivacion);
        $atendida = ! $derivacion->estaPendiente();

        $reglas = $derivacion->esCaso()
            ? [
                'descripcion' => ['required', 'string', 'max:5000'],
                'remitente' => ['required', Rule::in(array_keys(Derivacion::REMITENTES))],
                'remitente_otra' => ['nullable', 'required_if:remitente,otra', 'string', 'max:255'],
                'ubicacion' => ['required', 'string', 'max:500'],
            ] + ($atendida ? [
                'observacion' => ['nullable', 'string', 'max:5000'],
                // DOC-23: la que ya tiene gestión no se queda sin ella; los anteriores pueden seguir en «—».
                'gestion_realizada' => [$derivacion->gestion_realizada === null ? 'nullable' : 'required', 'string', 'min:10', 'max:2000'],
            ] : [])
            : array_diff_key(Derivacion::reglas($derivacion->componente_id), array_flip(['fecha_requerimiento', 'hora_requerimiento']))
                + ($atendida ? ['respuesta' => ['nullable', 'string', 'max:5000']] : []);

        $reglas += $atendida ? ['justificacion' => ['nullable', 'string', 'max:5000']] : [];
        // DOC-23: la comuna la corrige Edición en adelante; un anterior puede seguir sin ella.
        $reglas['comuna'] = ['nullable', 'integer', Rule::in(array_keys(config('repositorio.comunas')))];

        if ($horas) {
            $reglas += [
                'fecha_requerimiento' => ['required', 'date', 'before_or_equal:today'],
                'hora_requerimiento' => ['required', 'date_format:H:i'],
                'motivo' => ['nullable', 'string', 'max:1000'],
            ] + match (true) {
                ! $atendida => [],
                $derivacion->esCaso() => [
                    'atendida_at' => ['required', 'date', 'before_or_equal:now'],
                    'cumplio_requerimiento' => ['required', 'boolean'],
                ],
                default => ['hora_respuesta' => ['required', 'date_format:H:i']],
            };

            if ($atendida && $derivacion->esCaso()) {
                // Con «No», la observación es obligatoria (como al atender).
                $reglas['observacion'] = ['nullable', 'required_if:cumplio_requerimiento,0', 'string', 'max:5000'];
            }
        }

        $datos = $request->validate($reglas, ['remitente_otra.required_if' => 'Escribe quién envía el caso.'], Derivacion::ATRIBUTOS + [
            'remitente' => 'quién lo envía', 'remitente_otra' => '¿cuál?', 'observacion' => 'observación',
            'comuna' => 'comuna', 'gestion_realizada' => 'atención o gestión realizada',
            'atendida_at' => 'hora de cierre', 'cumplio_requerimiento' => '¿se cumplió el requerimiento?', 'motivo' => 'motivo',
        ]);

        if (isset($datos['remitente'])) {
            $datos['entidad'] = $datos['remitente'] === 'otra' ? trim($datos['remitente_otra']) : Derivacion::REMITENTES[$datos['remitente']];
        }

        $motivo = $datos['motivo'] ?? null;
        $antes = $derivacion->getAttributes();
        $derivacion->fill(collect($datos)->except(['remitente_otra', 'motivo'])->all());

        // Comparar por valor: «10:00» y «10:00:00» son la misma hora.
        $horasCambiadas = collect(self::CAMPOS_HORAS)->filter(fn ($c) => $derivacion->isDirty($c)
            && $this->normal($antes[$c] ?? null) !== $this->normal($derivacion->getAttributes()[$c] ?? null))->values();

        if ($horasCambiadas->isNotEmpty() && blank($motivo)) {
            throw ValidationException::withMessages(['motivo' => 'Escribe el motivo de la corrección de horas: queda en la auditoría.']);
        }

        if ($atendida) {
            $derivacion->tiempo_respuesta_min = $this->tiempo($derivacion);

            if ($derivacion->esCaso()) {
                $derivacion->hora_respuesta = $derivacion->atendida_at?->format('H:i');
            }
        }

        $derivacion->actualizado_por = $request->user()->id;
        $cambios = array_values(array_diff(array_keys($derivacion->getDirty()), ['actualizado_por', 'updated_at']));
        $derivacion->save();

        if ($horasCambiadas->isNotEmpty()) {
            $this->auditor->registrar(
                AccionAuditoria::CasoCorregidoContingencia,
                $derivacion,
                "Corrigió horas de {$derivacion->codigo()} (contingencia): {$motivo}",
                [
                    'motivo' => $motivo,
                    'antes' => collect($cambios)->mapWithKeys(fn ($c) => [$c => $antes[$c] ?? null])->all(),
                    'despues' => collect($cambios)->mapWithKeys(fn ($c) => [$c => $derivacion->getAttributes()[$c] ?? null])->all(),
                ],
            );
        } else {
            $this->auditor->registrar(
                AccionAuditoria::DerivacionActualizada,
                $derivacion,
                "Corrigió la derivación {$derivacion->codigo()}",
                ['cambios' => $cambios],
            );
        }

        return redirect()->route('admin.turnos.derivaciones.show', $derivacion)->with('exito', 'Corrección guardada.');
    }

    /**
     * Plan de contingencia: el caso se atendió y no se pudo enviar por el
     * enlace. El superadministrador lo cierra a mano, eligiendo a la persona
     * de campo, con motivo. Vale también para un registro anterior abierto.
     */
    public function contingencia(Request $request, Derivacion $derivacion): RedirectResponse
    {
        $this->authorize('corregirHoras', $derivacion);

        $datos = $request->validate([
            'colaborador_id' => ['required', Rule::exists('colaboradores', 'id')
                ->where('dependencia_id', $derivacion->dependencia_id)->where('componente_id', $derivacion->componente_id)->where('activo', 1)],
            'nodo_id' => Derivacion::reglaNodo($derivacion->componente_id),
            'atendida_at' => ['required', 'date', 'before_or_equal:now'],
            'gestion_realizada' => ['required', 'string', 'min:10', 'max:2000'],
            'cumplio_requerimiento' => ['required', 'boolean'],
            'observacion' => ['nullable', 'required_if:cumplio_requerimiento,0', 'string', 'max:5000'],
            'justificacion' => ['nullable', 'string', 'max:5000'],
            'motivo' => ['required', 'string', 'max:1000'],
        ], [
            'observacion.required_if' => 'Si no se cumplió el requerimiento, escribe la observación.',
            'gestion_realizada.required' => 'Escribe la atención o gestión realizada.',
            'gestion_realizada.min' => 'La atención o gestión realizada debe tener al menos 10 caracteres.',
            'gestion_realizada.max' => 'La atención o gestión realizada no puede pasar de 2000 caracteres.',
        ], [
            'gestion_realizada' => 'atención o gestión realizada',
            'colaborador_id' => 'persona de campo', 'nodo_id' => 'nodo que atiende', 'atendida_at' => 'hora de cierre',
            'cumplio_requerimiento' => '¿se cumplió el requerimiento?', 'observacion' => 'observación', 'justificacion' => 'justificación',
        ]);

        $derivacion = DB::transaction(function () use ($derivacion, $datos, $request) {
            $caso = Derivacion::whereKey($derivacion->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($caso->estaPendiente(), 422, 'Este caso ya fue atendido.');

            $colaborador = Colaborador::findOrFail($datos['colaborador_id']);
            $cierre = Carbon::parse($datos['atendida_at']);

            $caso->fill([
                'estado' => Derivacion::SOLUCIONADA,
                'colaborador_id' => $colaborador->id,
                'cedula' => $colaborador->documento,
                'nombre' => $colaborador->nombre,
                'cargo' => $colaborador->cargo,
                'nodo_id' => $datos['nodo_id'] ?? null,
                'atendida_at' => $cierre,
                'hora_respuesta' => $cierre->format('H:i'),
                'cumplio_requerimiento' => (bool) $datos['cumplio_requerimiento'],
                'observacion' => $datos['observacion'] ?? null,
                'gestion_realizada' => $datos['gestion_realizada'],
                'justificacion' => $datos['justificacion'] ?? null,
                'actualizado_por' => $request->user()->id,
            ]);
            $caso->tiempo_respuesta_min = $this->tiempo($caso);
            $caso->save();

            $this->auditor->registrar(
                AccionAuditoria::CasoCorregidoContingencia,
                $caso,
                "Cerró a mano {$caso->codigo()} (contingencia): {$datos['motivo']}",
                [
                    'motivo' => $datos['motivo'],
                    'antes' => ['estado' => Derivacion::PENDIENTE],
                    'despues' => $caso->only(['estado', 'colaborador_id', 'nodo_id', 'hora_respuesta', 'tiempo_respuesta_min', 'cumplio_requerimiento', 'observacion', 'gestion_realizada'])
                        + ['atendida_at' => $cierre->toDateTimeString()],
                ],
            );

            return $caso;
        });

        CasoAtendido::enviar($derivacion);

        return redirect()->route('admin.turnos.derivaciones.show', $derivacion)
            ->with('exito', "{$derivacion->codigo()} cerrado a mano en {$derivacion->tiempoLegible()}.");
    }

    /**
     * Minutos desde el requerimiento hasta el cierre. En un caso, entre fechas
     * completas (puede pasar de 24 h); en un registro anterior, entre horas,
     * como siempre (minutosEntre). Pasada la meta, sin justificación, no se guarda.
     */
    protected function tiempo(Derivacion $derivacion): int
    {
        if ($derivacion->esCaso()) {
            if ($derivacion->atendida_at->lt($derivacion->requeridaAt())) {
                throw ValidationException::withMessages(['atendida_at' => 'La hora de cierre no puede ser antes del inicio del caso.']);
            }

            $minutos = (int) $derivacion->requeridaAt()->diffInMinutes($derivacion->atendida_at);
        } else {
            $minutos = Derivacion::minutosEntre($derivacion->hora_requerimiento, $derivacion->hora_respuesta);
        }

        if ($minutos > Derivacion::META_MINUTOS && blank($derivacion->justificacion)) {
            throw ValidationException::withMessages([
                'justificacion' => 'El tiempo pasa de '.intdiv(Derivacion::META_MINUTOS, 60).' horas: escribe la justificación.',
            ]);
        }

        return $minutos;
    }

    protected function normal(mixed $valor): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        return is_string($valor) && preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $valor) ? substr($valor.':00', 0, 5) : (string) $valor;
    }

    /** Se retira del reporte; sus archivos siguen en el repositorio. */
    public function destroy(Derivacion $derivacion): RedirectResponse
    {
        $this->authorize('delete', $derivacion);

        $derivacion->delete();

        $this->auditor->registrar(AccionAuditoria::DerivacionEliminada, $derivacion, "Eliminó la derivación {$derivacion->codigo()}");

        return redirect()->route('admin.turnos.derivaciones.index')->with('exito', 'Derivación eliminada.');
    }

    public function exportar(Request $request): BinaryFileResponse
    {
        $this->authorize('viewAny', Derivacion::class);

        $excel = tempnam(sys_get_temp_dir(), 'deriv');

        try {
            $this->excel($request, $excel);
        } catch (Throwable $e) {
            @unlink($excel);

            throw $e;
        }

        return response()->download($excel, $this->nombreArchivo($request, 'xlsx'))->deleteFileAfterSend();
    }

    /** El mismo filtro, en un ZIP: el Excel y una carpeta por caso con sus fotos y su soporte. */
    public function fotos(Request $request): BinaryFileResponse
    {
        $this->authorize('viewAny', Derivacion::class);
        // ponytail: un rango con miles de fotos puede pasar de los 30 s del servidor; si aun así no alcanza, armar el ZIP en una cola.
        set_time_limit(300);

        $temporal = tempnam(sys_get_temp_dir(), 'derivzip');
        $excel = tempnam(sys_get_temp_dir(), 'deriv');

        // Un ZIP que falla no deja temporales: el Excel lleva nombres y cédulas.
        try {
            $this->excel($request, $excel);

            $zip = new ZipArchive();
            $zip->open($temporal, ZipArchive::OVERWRITE);
            $zip->addFile($excel, $this->nombreArchivo($request, 'xlsx'));

            // ponytail: con S3 cada archivo baja a un temporal, como en el ZIP de carpetas.
            foreach ($this->consulta($request)->with(['soporte.versionActual', 'evidencia1.versionActual', 'evidencia2.versionActual', 'evidencia3.versionActual'])->lazy() as $derivacion) {
                $carpeta = collect([
                    $derivacion->esCaso() ? $derivacion->codigo() : sprintf('%04d', $derivacion->id),
                    $derivacion->fecha_requerimiento->format('Y-m-d'),
                    Str::slug((string) $derivacion->nombre),
                ])->filter()->join(' ');

                foreach ($derivacion->archivos() as $etiqueta => $documento) {
                    $version = $documento?->versionActual;

                    if ($version && $this->almacenamiento->existe($version)) {
                        $nombre = "{$carpeta}/{$etiqueta}.{$version->extension}";
                        $zip->addFile($this->almacenamiento->rutaLocal($version), $nombre);
                        // Sin comprimir: una foto ya viene comprimida y comprimirla otra vez solo gasta tiempo.
                        $zip->setCompressionName($nombre, ZipArchive::CM_STORE);
                    }
                }
            }

            abort_unless($zip->close(), 500, 'No se pudo terminar el ZIP.');
        } catch (Throwable $e) {
            unset($zip); // al soltarlo escribe lo que llevara: primero eso y después se borra
            @unlink($temporal);

            throw $e;
        } finally {
            @unlink($excel);
        }

        return response()->download($temporal, $this->nombreArchivo($request, 'zip'))->deleteFileAfterSend();
    }

    protected function excel(Request $request, string $ruta): string
    {
        $filas = $this->consulta($request)
            ->with(['nodo', 'creador', 'respondedor', 'soporte.versionActual', 'evidencia1.versionActual', 'evidencia2.versionActual', 'evidencia3.versionActual'])
            ->lazy()
            ->map(function (Derivacion $d) {
                // Un caso abierto todavía no tiene persona de campo ni nodo.
                $abierto = $d->esCaso() && $d->estaPendiente();

                return [
                    $d->created_at->format('d/m/Y H:i:s'),
                    $abierto ? null : $d->cedula,
                    $abierto ? null : $d->nombre,
                    $abierto ? null : $d->cargo,
                    $abierto ? null : $d->nodo?->nombre,
                    $d->fecha_requerimiento->format('d/m/Y'),
                    substr($d->hora_requerimiento, 0, 5),
                    $d->entidad,
                    $this->archivoEnCelda($d, 0),
                    $d->descripcion,
                    $d->ubicacion,
                    $this->archivoEnCelda($d, 1),
                    $this->archivoEnCelda($d, 2),
                    $this->archivoEnCelda($d, 3),
                    $d->estaPendiente() ? null : substr((string) $d->hora_respuesta, 0, 5),
                    sprintf('%d:%02d', intdiv($d->minutos(), 60), $d->minutos() % 60).($d->estaPendiente() ? ' (corriendo)' : ''),
                    $d->justificacion,
                    $d->estaPendiente() ? ['alerta' => $d->estadoLegible()] : $d->estadoLegible(),
                    $d->respuesta,
                    $d->respondedor?->name,
                    $d->respondida_at?->format('d/m/Y H:i'),
                    $d->esCaso() ? $d->codigo() : 'Registro anterior',
                    $d->creador?->name,
                    $d->esCaso() ? $d->created_at->format('d/m/Y H:i') : null,
                    $d->atendida_at?->format('d/m/Y H:i'),
                    $d->cumplio_requerimiento === null ? null : ($d->cumplio_requerimiento ? 'Sí' : 'No'),
                    $d->observacion,
                    $d->nombreComuna(),
                    $d->gestion_realizada ?? '—',
                    $d->carga_masiva ? 'Carga masiva' : null,
                ];
            });

        return Xlsx::guardar($ruta, 'Derivaciones', self::ENCABEZADOS, $filas);
    }

    /**
     * Una foto va como enlace a Documenta: pide sesión y permiso, y cada apertura
     * queda en la auditoría (Edwar, 2026-12-04). Lo que no es foto (un PDF de
     * soporte) va como enlace firmado que abre sin cuenta y vence a los
     * DIAS_ENLACE días.
     */
    protected function archivoEnCelda(Derivacion $derivacion, int $n): ?array
    {
        $documento = array_values($derivacion->archivos())[$n];
        $version = $documento?->versionActual;

        if ($version === null || ! $this->almacenamiento->existe($version)) {
            return null;
        }

        if (str_starts_with((string) $version->mime, 'image/')) {
            return ['url' => route('admin.turnos.derivaciones.foto', [$derivacion, $n]), 'texto' => 'Ver foto'];
        }

        return [
            'url' => URL::temporarySignedRoute('derivaciones.archivo', now()->addDays(self::DIAS_ENLACE), ['documento' => $documento->uuid]),
            'texto' => 'Abrir '.strtoupper((string) $version->extension),
        ];
    }

    /** La foto del enlace del Excel ($n: 0 soporte, 1 a 3 evidencias), con sesión, permiso y auditoría. */
    public function foto(Derivacion $derivacion, int $n)
    {
        $this->authorize('view', $derivacion);
        $version = array_values($derivacion->archivos())[$n]?->versionActual;
        abort_unless($version && str_starts_with((string) $version->mime, 'image/') && $this->almacenamiento->existe($version), 404);

        $etiqueta = array_keys($derivacion->archivos())[$n];

        // Primero se lee la foto: lo que no se entrega no queda auditado (CA-44).
        $contenido = $this->almacenamiento->contenido($version);

        $this->auditor->registrar(AccionAuditoria::DerivacionFotoAbierta, $derivacion,
            "Abrió {$etiqueta} de {$derivacion->codigo()}", ['campo' => $etiqueta]);

        return response($contenido, 200, [
            'Content-Type' => $version->mime,
            'Content-Disposition' => 'inline; filename="'.addslashes($version->nombre_original).'"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Sirve un archivo de una derivación a quien tenga el enlace firmado del reporte. */
    public function archivo(string $documento)
    {
        // En PostgreSQL un uuid mal escrito es un error de SQL, no «sin filas».
        abort_unless(Str::isUuid($documento), 404);

        $documento = Documento::withoutGlobalScopes()->where('uuid', $documento)->with('versionActual')->firstOrFail();

        $deUnaDerivacion = Derivacion::withoutGlobalScopes()->withTrashed()
            ->where(function ($q) use ($documento) {
                foreach (['soporte', 'evidencia1', 'evidencia2', 'evidencia3'] as $campo) {
                    $q->orWhere("{$campo}_documento_id", $documento->id);
                }
            })
            ->exists();

        abort_unless($deUnaDerivacion && $documento->versionActual, 404);

        return $this->almacenamiento->descargar($documento->versionActual);
    }

    /**
     * Filtros: estado, fechas del requerimiento, nodo, comuna, cumplimiento y texto
     * libre (también el código: «DC-12» o «12»). Los abiertos, primero.
     */
    protected function consulta(Request $request): Builder
    {
        return Derivacion::query()
            ->with(['nodo', 'creador'])
            ->when($request->filled('desde'), fn ($q) => $q->whereDate('fecha_requerimiento', '>=', $request->date('desde')))
            ->when($request->filled('hasta'), fn ($q) => $q->whereDate('fecha_requerimiento', '<=', $request->date('hasta')))
            ->when(in_array($request->input('estado'), [Derivacion::PENDIENTE, Derivacion::SOLUCIONADA], true), fn ($q) => $q->where('estado', $request->input('estado')))
            ->when($request->filled('nodo'), fn ($q) => $q->where('nodo_id', $request->integer('nodo')))
            // DOC-23: una comuna de la lista, o «sin» para los que no tienen.
            ->when($request->input('comuna') === 'sin', fn ($q) => $q->whereNull('comuna'))
            ->when(ctype_digit((string) $request->input('comuna')) && isset(config('repositorio.comunas')[(int) $request->input('comuna')]),
                fn ($q) => $q->where('comuna', (int) $request->input('comuna')))
            ->when($request->input('cumplio') === 'si', fn ($q) => $q->where('tiempo_respuesta_min', '<=', Derivacion::META_MINUTOS))
            ->when($request->input('cumplio') === 'no', fn ($q) => $q->where('tiempo_respuesta_min', '>', Derivacion::META_MINUTOS))
            ->when($request->filled('q'), function ($q) use ($request) {
                $buscado = trim($request->string('q'));
                $texto = '%'.$buscado.'%';
                $numero = preg_match('/^(?:dc\s*-?\s*)?0*(\d+)$/i', $buscado, $m) ? (int) $m[1] : null;

                $q->where(fn ($q) => $q->whereTexto('nombre', $texto)->orWhereTexto('cedula', $texto)
                    ->orWhereTexto('entidad', $texto)->orWhereTexto('descripcion', $texto)
                    ->when($numero !== null, fn ($q) => $q->orWhere('numero', $numero)));
            })
            ->orderByRaw('estado = ? desc', [Derivacion::PENDIENTE])
            ->orderByDesc('fecha_requerimiento')
            ->orderByDesc('hora_requerimiento')
            ->orderByDesc('id');
    }

    protected function nombreArchivo(Request $request, string $extension): string
    {
        $rango = collect([$request->input('desde'), $request->input('hasta')])->filter()->join('_');

        return 'derivaciones'.($rango ? '_'.$rango : '').'.'.$extension;
    }
}
