<?php

namespace App\Livewire\UsuariosHc;

use App\Models\Componente;
use App\Models\Estadia;
use App\Models\IdentidadUsuarioHc;
use App\Models\Scopes\ComponenteScope;
use App\Models\UsuarioHc;
use App\Services\ContextoDependencia;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\HtmlString;
use Livewire\Component;

/**
 * DOC-26 (UHC-06, plan D11): la lista de Usuarios HC. Muestra todas las fichas
 * de la dependencia, de cualquier componente con el módulo (spec §6.1, PA-01),
 * y solo su identificación: sin fotos (PA-17), sin edad ni nada de la
 * caracterización (CA-21). La consulta nunca carga relaciones sensibles.
 */
class Listado extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable {
        updatedTableSearch as protected guardarBusquedaDeFilament;
        handleTableFilterUpdates as protected guardarFiltrosDeFilament;
        bootedInteractsWithTable as protected arrancarTablaDeFilament;
        getTableSessionKey as protected llaveDeSesionDeFilament;
    }

    /** Lo que se ofrece por página; cualquier otro valor que llegue se vuelve 25 (QA UHC-06). */
    public const POR_PAGINA = [25, 50, 100];

    /** Lo que dice la fila cuando la búsqueda casó con un dato que ya no es el vigente (CA-04). */
    public const MARCAS = [
        IdentidadUsuarioHc::NOMBRE => 'Coincide con un nombre anterior',
        IdentidadUsuarioHc::DOCUMENTO => 'Coincide con un documento anterior',
        IdentidadUsuarioHc::FICHA => 'Coincide con un número de ficha anterior',
    ];

    /** UHC-20: lo que dice la columna de quien no tiene estadía activa (nunca tuvo, egresada o anulada). */
    public const INACTIVO = 'Inactivo';

    /** UHC-20: las opciones del filtro «Estado»; sin valor es «Todos». */
    public const ESTADOS = ['activos' => 'Activos', 'inactivos' => 'Inactivos'];

    /**
     * La ruta ya lo exige; esto cubre también cada clic de la tabla, que es una
     * petición nueva y no repite el «can:» de la ruta (sí la dependencia y el
     * componente, que son middlewares persistentes).
     */
    public function boot(): void
    {
        abort_unless(Gate::allows('viewAny', UsuarioHc::class), 403, 'No tienes permiso para ver Usuarios HC.');
    }

    public function table(Table $table): Table
    {
        return $table
            // UsuarioHc lleva DependenciaScope y no ComponenteScope: toda la dependencia, nunca otra.
            // Las estadías válidas (activas o egresadas, de cualquier componente) sirven a la columna
            // «Componente o estado» (UHC-20) y a «Registrar ingreso» (UHC-22); de otro componente solo
            // sale el nombre (plan DOC-27 D1). Una consulta más, que no crece con las filas.
            ->query(UsuarioHc::query()->with(['estadiasValidas.componente:id,nombre']))
            // Las identidades anteriores solo hacen falta para la marca, y solo con búsqueda.
            ->modifyQueryUsing(fn (Builder $query) => $query->when($this->hasTableSearch(), fn (Builder $q) => $q->with('identidades')))
            ->searchable()
            // Busca cuando la persona deja de escribir un segundo, no con cada letra.
            ->searchDebounce('1s')
            ->searchUsing(fn (Builder $query, string $search) => $query->buscar($search))
            ->searchPlaceholder('Buscar persona') // El campo es angosto: qué se busca lo dice la descripción de la página.
            ->persistSearchInSession()
            ->persistFiltersInSession()
            ->paginated(self::POR_PAGINA)
            ->defaultPaginationPageOption(self::POR_PAGINA[0])
            ->defaultSort('nombre_completo')
            ->columns([
                TextColumn::make('nombre_completo')
                    ->label('Nombre')
                    ->weight('medium')
                    ->sortable()
                    ->wrap()
                    ->description(fn (UsuarioHc $record) => $this->debajoDelNombre($record)),
                TextColumn::make('numero_documento')
                    ->label('Documento')
                    ->placeholder('Sin documento')
                    ->description(fn (UsuarioHc $record) => $record->numero_documento === null ? null : $record->tipo_documento_texto),
                TextColumn::make('numero_ficha')
                    ->label('Ficha')
                    ->placeholder('Sin ficha'),
                // UHC-20: el componente donde tiene la estadía activa; si no, «Inactivo». No depende del estado vital.
                // El nombre sale de estadiasValidas.componente (salto de ComponenteScope, plan DOC-27 D1), ya cargado.
                TextColumn::make('componente_o_estado')
                    ->label('Componente o estado')
                    ->state(fn (UsuarioHc $record) => $this->componenteOEstado($record))
                    ->badge()
                    ->color(fn (?string $state) => $state === self::INACTIVO ? 'gray' : 'info'),
                TextColumn::make('estado_vital')
                    ->label('Estado vital')
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => $state === UsuarioHc::FALLECIDA ? 'Fallecida' : 'Viva')
                    ->color(fn (?string $state) => $state === UsuarioHc::FALLECIDA ? 'gray' : 'success'),
            ])
            ->filters([
                // Los dos filtros miran la estadía activa, en cualquier componente de la dependencia. Sin valor = Todos.
                SelectFilter::make('estado_ingreso')
                    ->label('Estado')
                    ->options(self::ESTADOS)
                    ->placeholder('Todos')
                    ->query(function (Builder $query, array $data) {
                        $valor = $data['value'] ?? null;

                        return match (is_string($valor) ? $valor : null) {
                            'activos' => $query->whereIn('usuarios_hc.id', self::conEstadiaActiva()),
                            'inactivos' => $query->whereNotIn('usuarios_hc.id', self::conEstadiaActiva()),
                            default => $query,
                        };
                    }),
                SelectFilter::make('componente_activo_id')
                    ->label('Componente')
                    ->options(fn () => self::componentesConElModulo())
                    ->query(function (Builder $query, array $data) {
                        $valor = $data['value'] ?? null;

                        if (! is_scalar($valor) || ! array_key_exists((int) $valor, self::componentesConElModulo())) {
                            return $query;
                        }

                        return $query->whereIn('usuarios_hc.id', self::conEstadiaActiva()->where('componente_id', (int) $valor));
                    }),
            ])
            ->recordActions([
                // Las rutas llegan con UHC-11 (ver) y UHC-12 (editar): mientras no
                // existan, la acción no se pinta. El permiso es el de la Policy.
                Action::make('ver')
                    ->label('Ver')
                    ->icon('heroicon-m-eye')
                    ->link()
                    ->authorize('view')
                    ->visible(fn () => Route::has('usuarios-hc.show'))
                    ->url(fn (UsuarioHc $record) => route('usuarios-hc.show', $record)),
                // UHC-14: la caracterización es sensible; solo Edición en adelante la ve (verCaracterizacion).
                Action::make('caracterizacion')
                    ->label('Caracterización')
                    ->icon('heroicon-m-clipboard-document-list')
                    ->link()
                    ->authorize('verCaracterizacion')
                    ->visible(fn () => Route::has('usuarios-hc.caracterizacion'))
                    ->url(fn (UsuarioHc $record) => route('usuarios-hc.caracterizacion', $record)),
                Action::make('editar')
                    ->label('Editar')
                    ->icon('heroicon-m-pencil-square')
                    ->link()
                    ->authorize('update')
                    ->visible(fn () => Route::has('usuarios-hc.edit'))
                    ->url(fn (UsuarioHc $record) => route('usuarios-hc.edit', $record)),
                // UHC-22 (DOC-26 CA-27, plan D7): abre «Registrar ingreso» de Ingresos y egresos con la persona puesta.
                Action::make('registrarIngreso')
                    ->label('Registrar ingreso')
                    ->icon('heroicon-m-arrow-right-end-on-rectangle')
                    ->link()
                    // El lector de pantalla dice de quién es cada enlace, no solo «Registrar ingreso».
                    ->extraAttributes(fn (UsuarioHc $record) => ['aria-label' => "Registrar ingreso de {$record->nombre_completo}"])
                    ->authorize(fn () => $this->puedeRegistrarIngresos())
                    ->visible(fn (UsuarioHc $record) => $this->puedeIngresar($record))
                    ->url(fn (UsuarioHc $record) => route('ingresos-egresos.index', [
                        'tableAction' => 'registrarIngreso',
                        'tableActionArguments' => ['usuario_hc' => $record->id],
                        'actionComponent' => 'estadias',
                    ])),
            ])
            ->emptyStateHeading(fn () => $this->hasTableSearch() ? 'Nadie coincide con la búsqueda' : 'Todavía no hay personas registradas')
            ->emptyStateDescription(fn () => $this->hasTableSearch() ? 'Prueba con otra parte del nombre o del alias, el documento sin puntos o el número de ficha.' : null);
    }

    /** Subconsulta: personas con estadía activa en cualquier componente (DependenciaScope sigue puesto). */
    private static function conEstadiaActiva(): Builder
    {
        return Estadia::entreComponentes()->where('estado', Estadia::ACTIVA)->select('usuario_hc_id');
    }

    /** El componente de la estadía activa, de las ya cargadas con la lista; «Inactivo» si no hay. */
    private function componenteOEstado(UsuarioHc $persona): string
    {
        return $persona->estadiasValidas->firstWhere('estado', Estadia::ACTIVA)?->componente?->nombre ?? self::INACTIVO;
    }

    /** El permiso se calcula una sola vez por petición, no por fila. */
    private ?bool $puedeRegistrarIngresosMemo = null;

    /** El componente de la sesión tiene Ingresos y egresos y el usuario puede crear estadías. */
    private function puedeRegistrarIngresos(): bool
    {
        return $this->puedeRegistrarIngresosMemo ??= Gate::allows('modulo', 'ingresos_egresos')
            && Gate::allows('create', Estadia::class);
    }

    /** Viva y sin estadía activa en ningún componente; las estadías válidas ya vienen cargadas con la lista. */
    private function puedeIngresar(UsuarioHc $persona): bool
    {
        return $this->puedeRegistrarIngresos()
            && $persona->estado_vital === UsuarioHc::VIVA
            && ! $persona->estadiasValidas->contains('estado', Estadia::ACTIVA);
    }

    /** El alias y, si la búsqueda casó con un dato anterior, la marca. Nunca el dato anterior. */
    private function debajoDelNombre(UsuarioHc $record): ?HtmlString
    {
        $lineas = [];

        if (filled($record->alias)) {
            $lineas[] = '<span class="block">Alias: '.e($record->alias).'</span>';
        }

        $anterior = $this->hasTableSearch() ? $record->coincidenciaAnterior($this->getTableSearch()) : null;
        if ($anterior !== null && isset(self::MARCAS[$anterior])) {
            $lineas[] = '<span class="block font-medium text-[var(--warning)]">'.e(self::MARCAS[$anterior]).'</span>';
        }

        return $lineas === [] ? null : new HtmlString(implode('', $lineas));
    }

    /**
     * Las opciones del filtro: los componentes de la dependencia que tienen el
     * módulo. Salto de ComponenteScope a propósito y por escrito (plan D1,
     * docs/FILAMENT.md regla 2); el de dependencia sigue puesto. El módulo se
     * mira en PHP, no con una consulta JSON (lección de SQLite y MySQL).
     *
     * @return array<int, string>
     */
    public static function componentesConElModulo(): array
    {
        return Componente::withoutGlobalScope(ComponenteScope::class)
            ->orderBy('nombre')
            ->get()
            ->filter(fn (Componente $componente) => $componente->tieneModulo('usuarios_hc'))
            ->pluck('nombre', 'id')
            ->all();
    }

    /** Tope de la búsqueda (UsuarioHc::BUSQUEDA_MAX_CARACTERES): Filament no deja cambiar el maxlength de su campo. */
    public function updatedTableSearch(): void
    {
        $this->recortarBusqueda();

        $this->guardarBusquedaDeFilament();
    }

    /**
     * Lo que vuelve de la sesión no pasa por updatedTableSearch ni por handleTableFilterUpdates:
     * la búsqueda se recorta y los filtros se sanean aquí. Sin esto, un componente que perdió el
     * módulo después de guardarse dejaba la lista sin filtrar con el filtro puesto (QA UHC-20).
     */
    public function bootedInteractsWithTable(): void
    {
        $this->arrancarTablaDeFilament();

        $this->recortarBusqueda();

        if ($this->sanearFiltros() && $this->getTable()->persistsFiltersInSession()) {
            session()->put($this->getTableFiltersSessionKey(), $this->tableFilters);
        }
    }

    private function recortarBusqueda(): void
    {
        $this->tableSearch = mb_substr((string) $this->tableSearch, 0, UsuarioHc::BUSQUEDA_MAX_CARACTERES);
    }

    /**
     * Livewire acepta cualquier valor para el tamaño de página: lo que no esté
     * en POR_PAGINA (500, «all», un texto) se sirve como 25.
     */
    public function getTableRecordsPerPage(): int
    {
        $pedido = is_numeric($this->tableRecordsPerPage) ? (int) $this->tableRecordsPerPage : null;

        return in_array($pedido, self::POR_PAGINA, true) ? $pedido : self::POR_PAGINA[0];
    }

    /**
     * Todo cambio de filtros pasa por aquí antes de guardarse en la sesión: cambiar un valor,
     * «Aplicar» (los filtros de Filament esperan ese botón), quitar uno o restablecerlos.
     */
    protected function handleTableFilterUpdates(): void
    {
        $this->sanearFiltros();

        $this->guardarFiltrosDeFilament();
    }

    /**
     * Cada filtro solo acepta lo que ofrece: otro valor (un arreglo, un texto, un componente de otra
     * dependencia, de Calle o que ya no tiene el módulo) se quita, en los filtros aplicados y en los
     * que esperan «Aplicar». Sin esto, un arreglo daba 500 (QA UHC-06). Dice si quitó algo.
     */
    private function sanearFiltros(): bool
    {
        $quito = false;

        foreach (['tableFilters', 'tableDeferredFilters'] as $propiedad) {
            $componente = data_get($this->{$propiedad}, 'componente_activo_id.value');

            if (filled($componente) && ! (is_scalar($componente) && array_key_exists((int) $componente, self::componentesConElModulo()))) {
                data_set($this->{$propiedad}, 'componente_activo_id.value', null);
                $quito = true;
            }

            $estado = data_get($this->{$propiedad}, 'estado_ingreso.value');

            if (filled($estado) && ! (is_string($estado) && array_key_exists($estado, self::ESTADOS))) {
                data_set($this->{$propiedad}, 'estado_ingreso.value', null);
                $quito = true;
            }
        }

        return $quito;
    }

    /** Búsqueda y filtros guardados por dependencia: un componente de otra no queda filtrando aquí. */
    public function getTableSessionKey(string $key, bool $isTenantScoped = false): string
    {
        return $this->llaveDeSesionDeFilament('dependencia-'.app(ContextoDependencia::class)->id().'.'.$key, $isTenantScoped);
    }

    public function render(): View
    {
        return view('livewire.tabla-filament');
    }
}
