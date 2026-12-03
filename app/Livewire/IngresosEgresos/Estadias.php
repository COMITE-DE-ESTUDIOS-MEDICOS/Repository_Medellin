<?php

namespace App\Livewire\IngresosEgresos;

use App\Models\Estadia;
use App\Models\Sede;
use App\Models\UsuarioHc;
use App\Services\ContextoDependencia;
use App\Services\RegistroEstadias;
use Carbon\Carbon;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * DOC-27 (IYE-05): las estadías del componente de la sesión, con las ventanas de
 * registrar ingreso y egreso. Todo se escribe por RegistroEstadias; aquí solo se
 * pide, se avisa y, si una regla falla, se deja la ventana abierta con lo escrito.
 */
class Estadias extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable;

    /** Cubre cada clic de la tabla, que no repite el «can:» de la ruta. */
    public function boot(): void
    {
        abort_unless(Gate::allows('viewAny', Estadia::class), 403, 'No tienes permiso para ver Ingresos y egresos.');
    }

    /** «?tableAction=registrarIngreso&actionComponent=estadias» abre la ventana desde Usuarios HC (plan D7). */
    public function getDefaultActionUrlIdentifier(): ?string
    {
        return 'estadias';
    }

    public function table(Table $table): Table
    {
        return $table
            // Los dos scopes de Estadia: solo el componente de la sesión (CA-22).
            ->query(Estadia::query()->with('usuarioHc'))
            ->searchable()
            ->searchDebounce('1s')
            // Reusa la búsqueda de Usuarios HC tal cual (UHC-05): nombre, alias, documento y ficha.
            ->searchUsing(fn (Builder $query, string $search) => $query
                ->whereIn('estadias.usuario_hc_id', UsuarioHc::buscar($search)->select('usuarios_hc.id')))
            ->searchPlaceholder('Buscar persona')
            ->persistSearchInSession()
            ->persistFiltersInSession()
            ->paginated([25, 50, 100])
            ->defaultSort('ingreso_en', 'desc')
            ->filters([$this->filtroFechas(), $this->filtroEstado(), $this->filtroSede()])
            ->columns([
                TextColumn::make('usuarioHc.nombre_completo')->label('Nombre')->weight('medium')->wrap(),
                TextColumn::make('usuarioHc.numero_documento')->label('Documento')->placeholder('Sin documento'),
                TextColumn::make('ingreso_en')->label('Ingreso')->formatStateUsing(fn ($state) => $state->fechaHora()),
                TextColumn::make('egreso_en')->label('Egreso')->placeholder('—')->formatStateUsing(fn ($state) => $state->fechaHora()),
                TextColumn::make('dias')->label('Días')->placeholder('—'),
                TextColumn::make('motivo_egreso_texto')->label('Motivo de egreso')->placeholder('—')->wrap(),
                TextColumn::make('estado')->label('Estado')->badge()
                    ->formatStateUsing(fn (string $state) => ucfirst($state))
                    ->color(fn (string $state) => match ($state) {
                        Estadia::ACTIVA => 'success',
                        Estadia::EGRESADA => 'gray',
                        default => 'danger',
                    }),
                TextColumn::make('sede_nombre')->label('Sede'),
            ])
            ->headerActions([$this->registrarIngreso()])
            ->recordActions([
                Action::make('verUsuario')
                    ->label('Ver usuario HC')
                    ->icon('heroicon-m-user')
                    ->link()
                    // Permiso de la ficha, no de la estadía: Lectura ve la identificación (DOC-26 §6, spec §2).
                    ->authorize(fn (Estadia $record) => $record->usuarioHc !== null && Gate::allows('view', $record->usuarioHc))
                    ->visible(fn () => Route::has('usuarios-hc.show'))
                    ->url(fn (Estadia $record) => route('usuarios-hc.show', $record->usuario_hc_id)),
                Action::make('verEstadia')
                    ->label('Ver estadía')
                    ->icon('heroicon-m-eye')
                    ->link()
                    ->authorize(fn (Estadia $record) => Gate::allows('view', $record))
                    ->url(fn (Estadia $record) => route('ingresos-egresos.estadias.show', $record)),
                $this->registrarEgreso(),
                // Agrupadas para que no se amontonen en el celular.
                ActionGroup::make([$this->corregirIngreso(), $this->corregirEgreso(), $this->reabrir(), $this->anular()])
                    ->label('Más')->icon('heroicon-m-ellipsis-vertical')->button()->color('gray'),
            ])
            ->emptyStateHeading('Todavía no hay ingresos registrados')
            ->emptyStateDescription('Cuando alguien ingrese a una sede, aparecerá aquí.');
    }

    /**
     * Rango con permanencia (CA-22): entra lo que ya estaba adentro antes del «desde».
     * ingreso_en y egreso_en guardan la hora de pared de Colombia (HoraColombia), así
     * que los límites del día se escriben tal cual, sin pasar por UTC.
     */
    private function filtroFechas(): Filter
    {
        $zona = config('repositorio.horario.zona');

        return Filter::make('fechas')
            ->label('Fechas')
            ->schema([
                DatePicker::make('desde')->label('Desde')->default(now($zona)->startOfMonth()->toDateString()),
                DatePicker::make('hasta')->label('Hasta')->default(now($zona)->toDateString()),
            ])
            ->columns(2)
            ->query(function (Builder $query, array $data) {
                $desde = $this->fechaValida($data['desde'] ?? null);
                $hasta = $this->fechaValida($data['hasta'] ?? null);

                return $query
                    ->when($hasta, fn (Builder $q) => $q->where('estadias.ingreso_en', '<=', $hasta.' 23:59:59'))
                    ->when($desde, fn (Builder $q) => $q->where(fn (Builder $q) => $q
                        ->whereNull('estadias.egreso_en')
                        ->orWhere('estadias.egreso_en', '>=', $desde.' 00:00:00')));
            })
            ->indicateUsing(function (array $data): array {
                $desde = $this->fechaValida($data['desde'] ?? null);
                $hasta = $this->fechaValida($data['hasta'] ?? null);

                return array_values(array_filter([
                    $desde ? 'Desde el '.Carbon::parse($desde)->format('d/m/Y') : null,
                    $hasta ? 'Hasta el '.Carbon::parse($hasta)->format('d/m/Y') : null,
                ]));
            });
    }

    /** Solo una fecha «Y-m-d» que existe pasa a la consulta (un 30 de febrero, no); cualquier otra cosa se ignora. */
    private function fechaValida(mixed $valor): ?string
    {
        $valor = is_string($valor) ? substr($valor, 0, 10) : null;

        if ($valor === null || ! Carbon::hasFormat($valor, 'Y-m-d')) {
            return null;
        }

        return Carbon::createFromFormat('!Y-m-d', $valor)->format('Y-m-d') === $valor ? $valor : null;
    }

    /**
     * Lo guardado en la sesión es del componente en que se puso: cambiar de componente no
     * arrastra una sede ajena ni una búsqueda. Los filtros, además, valen solo ese día, para
     * que mañana el rango vuelva a ser «del 1 del mes a hoy» (spec §2).
     */
    public function getTableFiltersSessionKey(): string
    {
        return $this->getTableSessionKey('filters').'.'.$this->componenteDeLaSesion().'.'.now(config('repositorio.horario.zona'))->toDateString();
    }

    public function getTableSearchSessionKey(): string
    {
        return $this->getTableSessionKey('search').'.'.$this->componenteDeLaSesion();
    }

    private function componenteDeLaSesion(): int
    {
        return app(ContextoDependencia::class)->componenteId() ?? 0;
    }

    private function filtroEstado(): SelectFilter
    {
        return SelectFilter::make('estado')
            ->label('Estado')
            ->options(['todas' => 'Todas', Estadia::ACTIVA => 'Activa', Estadia::EGRESADA => 'Egresada', Estadia::ANULADA => 'Anuladas'])
            ->default('todas')
            ->selectablePlaceholder(false)
            ->query(fn (Builder $query, array $data) => match ($data['value'] ?? 'todas') {
                Estadia::ACTIVA, Estadia::EGRESADA, Estadia::ANULADA => $query->where('estadias.estado', $data['value']),
                default => $query->whereIn('estadias.estado', [Estadia::ACTIVA, Estadia::EGRESADA]),
            });
    }

    /** Las sedes del componente de la sesión, con las inactivas: sus estadías siguen en la lista. */
    private function filtroSede(): SelectFilter
    {
        return SelectFilter::make('sede_id')
            ->label('Sede')
            ->options(fn () => Sede::orderBy('nombre')->pluck('nombre', 'id')->all())
            ->query(fn (Builder $query, array $data) => $query->when(
                filled($data['value'] ?? null) && is_scalar($data['value']),
                fn (Builder $q) => $q->where('estadias.sede_id', (int) $data['value']),
            ));
    }

    private function registrarIngreso(): Action
    {
        return Action::make('registrarIngreso')
            ->label('Registrar ingreso')
            ->icon('heroicon-m-arrow-right-end-on-rectangle')
            ->authorize('create', Estadia::class)
            ->modalHeading('Registrar ingreso')
            ->modalSubmitActionLabel('Guardar ingreso')
            ->fillForm(fn (array $arguments) => [
                'usuario_hc_id' => $this->personaDeLaDireccion($arguments),
                'sede_id' => ($sedes = $this->sedesActivas())->count() === 1 ? $sedes->keys()->first() : null,
            ])
            ->schema([
                Select::make('usuario_hc_id')
                    ->label('Persona')
                    ->required()
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search) => $this->personasQueIngresan()->buscar($search)->limit(20)->get()
                        ->mapWithKeys(fn (UsuarioHc $persona) => [$persona->id => $this->etiqueta($persona)])->all())
                    ->getOptionLabelUsing(fn ($value) => $this->etiqueta(UsuarioHc::find($value)))
                    ->helperText('Busca por nombre, documento, número de ficha o alias. No salen las personas que ya están dentro ni las fallecidas.'),
                ...$this->camposDelIngreso(),
            ])
            ->action(function (array $data, Action $action) {
                [, $aviso] = $this->intentar($action, fn () => app(RegistroEstadias::class)->registrarIngreso($data));
                Notification::make()->success()->title('Ingreso registrado')->send();
                $this->avisarCapacidad($aviso);
            });
    }

    private function registrarEgreso(): Action
    {
        return Action::make('registrarEgreso')
            ->label('Registrar egreso')
            ->icon('heroicon-m-arrow-right-start-on-rectangle')
            ->authorize('registrarEgreso')
            ->modalHeading(fn (Estadia $record) => "Registrar egreso de {$record->usuarioHc->nombre_completo}")
            ->modalSubmitActionLabel('Guardar egreso')
            ->fillForm(fn (Estadia $record) => ['revision' => $record->revision])
            ->schema([Hidden::make('revision'), ...$this->camposDelEgreso()])
            ->action(function (array $data, Action $action, Estadia $record) {
                $this->intentar($action, fn () => app(RegistroEstadias::class)->registrarEgreso($record->id, (int) $data['revision'], $data));
                Notification::make()->success()->title('Egreso registrado')->send();
            });
    }

    /** Los campos del ingreso, para registrar y para corregir. Con `$record` (corregir) las listas traen también lo que la estadía ya tiene. */
    private function camposDelIngreso(): array
    {
        return [
            Select::make('sede_id')->label('Sede')->required()
                ->options(fn ($record = null) => $record
                    ? $this->sedesActivas()->union([$record->sede_id => $record->sede_nombre])->all()
                    : $this->sedesActivas()),
            $this->campoFechaHora('ingreso_en', 'Fecha y hora de ingreso'),
            Select::make('procedencia')->label('Componente de procedencia')->required()->live()
                ->options(fn ($record = null) => $this->lista('componentes_hc', $this->actual($record, 'procedencia'))),
            Select::make('comuna')->label('Comuna o corregimiento de procedencia')->searchable()
                ->options(config('repositorio.comunas'))
                ->visible(fn (Get $get) => $get('procedencia') === Estadia::PROCEDENCIA_CALLE),
            Select::make('proyeccion')->label('Proyección de egreso')
                ->options(fn ($record = null) => $this->lista('componentes_hc', $this->actual($record, 'proyeccion'))),
            CheckboxList::make('condiciones')->label('Condiciones identificadas al ingreso')
                ->options(fn ($record = null) => $this->lista('condiciones', $this->condicionesDe($record))),
            Select::make('orientacion')->label('Orientación al ingreso')
                ->options(fn ($record = null) => $this->lista('orientacion', $this->actual($record, 'orientacion'))),
            Textarea::make('observacion_ingreso')->label('Observación'),
        ];
    }

    /** Los campos del egreso, para registrar y para corregir. */
    private function camposDelEgreso(): array
    {
        return [
            $this->campoFechaHora('egreso_en', 'Fecha y hora de egreso'),
            Select::make('motivo_egreso')->label('Motivo de egreso')->required()->live()
                ->options(fn ($record = null) => $this->lista('motivos_egreso', $this->actual($record, 'motivo_egreso')))
                ->afterStateUpdated(fn (?string $state, Get $get, Set $set) => $state === Estadia::MOTIVO_FALLECIMIENTO && blank($get('fecha_fallecimiento'))
                    ? $set('fecha_fallecimiento', substr((string) $get('egreso_en'), 0, 10))
                    : null),
            Select::make('destino')->label('Componente destino')->required()
                ->options(fn ($record = null) => $this->lista('componentes_hc', $this->actual($record, 'destino')))
                ->visible(fn (Get $get) => $get('motivo_egreso') === Estadia::MOTIVO_DERIVACION),
            TextInput::make('fecha_fallecimiento')->label('Fecha de fallecimiento')->type('date')
                ->extraInputAttributes(['max' => now(config('repositorio.horario.zona'))->toDateString()])
                ->helperText('Si no se conoce, déjala vacía.')
                ->visible(fn (Get $get) => $get('motivo_egreso') === Estadia::MOTIVO_FALLECIMIENTO),
            Textarea::make('observacion_egreso')->label('Observación'),
        ];
    }

    private function campoMotivo(string $etiqueta): Textarea
    {
        return Textarea::make('motivo')->label($etiqueta)->required()->maxLength(500);
    }

    /** «¿La persona está viva?» (plan D7): solo cuando `$visible` lo dice; el servicio rechaza un «No». */
    private function campoPersonaViva(Closure $visible): Radio
    {
        return Radio::make('persona_viva')->label('¿La persona está viva?')->boolean()->inline()->required()
            ->helperText('El egreso fue por fallecimiento. Si dices que sí, la ficha vuelve a quedar como viva.')
            ->visible($visible);
    }

    private function personaViva(array $data): ?bool
    {
        return filter_var($data['persona_viva'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    }

    private function corregirIngreso(): Action
    {
        return Action::make('corregirIngreso')
            ->label('Corregir ingreso')
            ->icon('heroicon-m-pencil-square')
            ->authorize('corregir')
            ->modalHeading(fn (Estadia $record) => "Corregir el ingreso de {$record->usuarioHc->nombre_completo}")
            ->modalSubmitActionLabel('Guardar corrección')
            ->fillForm(fn (Estadia $record) => [
                'revision' => $record->revision,
                'sede_id' => $record->sede_id,
                'ingreso_en' => $record->ingreso_en->format('Y-m-d\TH:i'),
                'procedencia' => $record->procedencia,
                'comuna' => $record->comuna,
                'proyeccion' => $record->proyeccion,
                'orientacion' => $record->orientacion,
                'observacion_ingreso' => $record->observacion_ingreso,
                'condiciones' => array_map('strval', array_keys($this->condicionesDe($record))),
            ])
            ->schema([Hidden::make('revision'), ...$this->camposDelIngreso(), $this->campoMotivo('Motivo de la corrección')])
            ->action(function (array $data, Action $action, Estadia $record) {
                [, $aviso] = $this->intentar($action, fn () => app(RegistroEstadias::class)
                    ->corregirIngreso($record->id, (int) $data['revision'], $data['motivo'], Arr::except($data, ['revision', 'motivo'])));
                Notification::make()->success()->title('Ingreso corregido')->send();
                $this->avisarCapacidad($aviso);
            });
    }

    private function corregirEgreso(): Action
    {
        return Action::make('corregirEgreso')
            ->label('Corregir egreso')
            ->icon('heroicon-m-pencil-square')
            ->authorize('corregir')
            ->visible(fn (Estadia $record) => $record->estado === Estadia::EGRESADA)
            ->modalHeading(fn (Estadia $record) => "Corregir el egreso de {$record->usuarioHc->nombre_completo}")
            ->modalSubmitActionLabel('Guardar corrección')
            ->fillForm(fn (Estadia $record) => [
                'revision' => $record->revision,
                'egreso_en' => $record->egreso_en->format('Y-m-d\TH:i'),
                'motivo_egreso' => $record->motivo_egreso,
                'destino' => $record->destino,
                'observacion_egreso' => $record->observacion_egreso,
                'fecha_fallecimiento' => $record->motivo_egreso === Estadia::MOTIVO_FALLECIMIENTO
                    ? $record->usuarioHc->fecha_fallecimiento?->format('Y-m-d') : null,
            ])
            ->schema([
                Hidden::make('revision'),
                ...$this->camposDelEgreso(),
                // Solo si el egreso era por fallecimiento y el motivo elegido ya no lo es.
                $this->campoPersonaViva(fn (Get $get, Estadia $record) => $record->motivo_egreso === Estadia::MOTIVO_FALLECIMIENTO
                    && $get('motivo_egreso') !== Estadia::MOTIVO_FALLECIMIENTO),
                $this->campoMotivo('Motivo de la corrección'),
            ])
            ->action(function (array $data, Action $action, Estadia $record) {
                $this->intentar($action, fn () => app(RegistroEstadias::class)->corregirEgreso($record->id, (int) $data['revision'], $data['motivo'],
                    ['persona_viva' => $this->personaViva($data)] + Arr::except($data, ['revision', 'motivo', 'persona_viva'])));
                Notification::make()->success()->title('Egreso corregido')->send();
            });
    }

    private function reabrir(): Action
    {
        return Action::make('reabrir')
            ->label('Reabrir')
            ->icon('heroicon-m-arrow-uturn-left')
            ->authorize('reabrir')
            ->requiresConfirmation()
            ->modalHeading(fn (Estadia $record) => "Reabrir la estadía de {$record->usuarioHc->nombre_completo}")
            ->modalDescription('La persona vuelve a quedar como activa en la sede. El egreso registrado se guarda en el historial.')
            ->modalSubmitActionLabel('Sí, reabrir')
            ->fillForm(fn (Estadia $record) => ['revision' => $record->revision])
            ->schema([
                Hidden::make('revision'),
                $this->campoPersonaViva(fn (Estadia $record) => $record->motivo_egreso === Estadia::MOTIVO_FALLECIMIENTO),
                $this->campoMotivo('Motivo de la reapertura'),
            ])
            ->action(function (array $data, Action $action, Estadia $record) {
                [, $aviso] = $this->intentar($action, fn () => app(RegistroEstadias::class)
                    ->reabrir($record->id, (int) $data['revision'], $data['motivo'], $this->personaViva($data)));
                Notification::make()->success()->title('Estadía reabierta')->send();
                $this->avisarCapacidad($aviso);
            });
    }

    private function anular(): Action
    {
        return Action::make('anular')
            ->label('Anular')
            ->icon('heroicon-m-x-circle')
            ->color('danger')
            ->authorize('anular')
            ->requiresConfirmation()
            ->modalHeading(fn (Estadia $record) => "Anular la estadía de {$record->usuarioHc->nombre_completo}")
            ->modalDescription('La estadía deja de contar en la lista y en los indicadores. No se borra: queda en «Anuladas» con su motivo.')
            ->modalSubmitActionLabel('Sí, anular')
            ->fillForm(fn (Estadia $record) => ['revision' => $record->revision])
            ->schema([
                Hidden::make('revision'),
                $this->campoPersonaViva(fn (Estadia $record) => $record->motivo_egreso === Estadia::MOTIVO_FALLECIMIENTO),
                $this->campoMotivo('Motivo de la anulación'),
            ])
            ->action(function (array $data, Action $action, Estadia $record) {
                $this->intentar($action, fn () => app(RegistroEstadias::class)
                    ->anular($record->id, (int) $data['revision'], $data['motivo'], $this->personaViva($data)));
                Notification::make()->success()->title('Estadía anulada')->send();
            });
    }

    /** Fecha y hora en 24 h del navegador, vacía al abrir y sin sugerencia (CA-02); el servicio la lleva al minuto. */
    private function campoFechaHora(string $nombre, string $etiqueta): TextInput
    {
        return TextInput::make($nombre)->label($etiqueta)->type('datetime-local')->required()
            ->extraInputAttributes(['max' => now(config('repositorio.horario.zona'))->format('Y-m-d\TH:i')]);
    }

    /** CA-20: si el servicio rechaza, se dice por qué y la ventana sigue abierta con lo escrito. */
    private function intentar(Action $action, Closure $guardar): mixed
    {
        try {
            return $guardar();
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('No se guardó')->body(collect($e->errors())->flatten()->first())->send();
            $action->halt();
        }
    }

    private function avisarCapacidad(?string $aviso): void
    {
        if ($aviso !== null) {
            Notification::make()->warning()->title('Sede llena')->body($aviso)->send();
        }
    }

    /** Personas vivas sin estadía activa en ningún componente (CA-03). */
    private function personasQueIngresan(): Builder
    {
        return UsuarioHc::query()
            ->where('estado_vital', UsuarioHc::VIVA)
            ->whereNotIn('usuarios_hc.id', Estadia::entreComponentes()->where('estado', Estadia::ACTIVA)->select('usuario_hc_id'));
    }

    /**
     * UHC-22: la persona que llega por la dirección desde Usuarios HC. Solo un entero positivo, y solo si
     * hoy puede ingresar; si no, el campo queda vacío y se dice por qué sin contar de quién se trata.
     */
    private function personaDeLaDireccion(array $arguments): ?int
    {
        if (! array_key_exists('usuario_hc', $arguments)) {
            return null;
        }

        // Filament no limpia la dirección: sin esto, recargar después de guardar abre otra vez la ventana
        // y el ID de la persona queda a la vista en la barra. La ventana ya está abierta; esto solo limpia la URL.
        $this->defaultTableAction = $this->defaultTableActionArguments = $this->defaultActionComponent = null;

        // Solo dígitos, sin espacios ni signos: MySQL convertiría «1abc» en 1.
        $valor = $arguments['usuario_hc'];
        $id = (is_int($valor) && $valor > 0) || (is_string($valor) && preg_match('/^[1-9][0-9]{0,18}$/', $valor)) ? (int) $valor : null;
        $persona = $id === null ? null : $this->personasQueIngresan()->whereKey($id)->value('usuarios_hc.id');

        if ($persona === null) {
            Notification::make()->warning()->title('Elige la persona')
                ->body('La persona del enlace no puede ingresar ahora: ya está dentro de una sede o está fallecida.')->send();
        }

        return $persona;
    }

    private function etiqueta(?UsuarioHc $persona): string
    {
        return $persona ? "{$persona->nombre_completo} · {$persona->documentoLegible()}" : '';
    }

    /** @return Collection<int, string> nombre por id de las sedes activas del componente */
    private function sedesActivas(): Collection
    {
        return Sede::where('activa', true)->orderBy('nombre')->pluck('nombre', 'id');
    }

    /** @return array<string, string> las opciones vigentes de una lista de la configuración */
    private function lista(string $nombre, array $yaTiene = []): array
    {
        return UsuarioHc::opciones(config("repositorio.ingresos_egresos.{$nombre}"), $yaTiene);
    }

    /** @return array<string, string> [código => texto guardado] de una opción que la estadía ya tiene (CA-33: se ve aunque esté retirada) */
    private function actual(?Estadia $estadia, string $campo): array
    {
        return $estadia?->$campo ? [$estadia->$campo => (string) $estadia->{"{$campo}_texto"}] : [];
    }

    /** @return array<string, string> [código => texto guardado] de las condiciones de la estadía */
    private function condicionesDe(?Estadia $estadia): array
    {
        return $estadia ? $estadia->respuestas()->where('campo', 'condiciones')->pluck('texto', 'opcion')->all() : [];
    }

    public function render(): View
    {
        return view('livewire.tabla-filament');
    }
}
