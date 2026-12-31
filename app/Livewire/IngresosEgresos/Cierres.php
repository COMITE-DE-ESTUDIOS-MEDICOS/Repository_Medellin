<?php

namespace App\Livewire\IngresosEgresos;

use App\Models\Cierre;
use App\Models\Sede;
use App\Services\CierresDePeriodo;
use App\Services\ContextoDependencia;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * DOC-30 (CIE-05, plan D7): los cierres de mes del componente de la sesión. Aquí solo se ve,
 * se descarga, se reabre y se consulta el historial; reabrir se escribe por CierresDePeriodo.
 * Cerrar un periodo es CIE-06.
 */
class Cierres extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable;

    /** Texto de la acción que dejó el cierre desactualizado (valores de `desactualizado_accion`). */
    private const ACCIONES = [
        'registrar_ingreso' => 'Registrar ingreso',
        'registrar_egreso' => 'Registrar egreso',
        'corregir_ingreso' => 'Corregir ingreso',
        'corregir_egreso' => 'Corregir egreso',
        'reabrir' => 'Reabrir una estadía',
        'anular' => 'Anular una estadía',
        'capacidad' => 'Cambiar la capacidad de la sede',
    ];

    /** Cubre cada clic de la tabla, que no repite el «can:» de la ruta. */
    public function boot(): void
    {
        abort_unless(Gate::allows('viewAny', Cierre::class), 403, 'No tienes permiso para ver los cierres.');
    }

    public function table(Table $table): Table
    {
        return $table
            // Los dos scopes de Cierre: solo el componente de la sesión (CA-21).
            // El estado del periodo se deduce con una subconsulta, sin GROUP BY (plan D7).
            ->query(Cierre::query()->with(['sede', 'cerradoPor'])->select('cierres.*')->addSelect(['periodo_cerrado' => Cierre::from('cierres as c2')
                ->withoutGlobalScopes()->selectRaw('1')
                ->whereColumn('c2.sede_id', 'cierres.sede_id')->whereColumn('c2.periodo', 'cierres.periodo')
                ->whereNull('c2.reabierto_en')->limit(1)]))
            ->persistFiltersInSession()
            ->paginated([25, 50, 100])
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('cierres.periodo')->orderByDesc('cierres.version'))
            ->filters([$this->filtroSede(), $this->filtroAnio(), $this->filtroMes()])
            ->columns([
                TextColumn::make('periodo')->label('Periodo')->weight('medium')
                    ->formatStateUsing(fn (string $state) => Cierre::nombrePeriodo($state)),
                TextColumn::make('sede.nombre')->label('Sede')->wrap(),
                TextColumn::make('version')->label('Versión')->formatStateUsing(fn ($state) => "v{$state}"),
                TextColumn::make('created_at')->label('Cerrado el')
                    ->formatStateUsing(fn ($state) => $state->copy()->setTimezone(config('repositorio.horario.zona'))->fechaHora()),
                TextColumn::make('cerradoPor.name')->label('Cerrado por')->placeholder('—'),
                TextColumn::make('periodo_cerrado')->label('Estado del periodo')->badge()
                    ->formatStateUsing(fn ($state) => $state ? 'Cerrado' : 'Abierto')
                    ->color(fn ($state) => $state ? 'success' : 'gray'),
                TextColumn::make('desactualizado_en')->label('Estado del archivo')->badge()
                    ->formatStateUsing(fn ($state) => $state ? 'Desactualizado' : 'Vigente')
                    ->color(fn ($state) => $state ? 'warning' : 'success'),
            ])
            ->recordActions([
                Action::make('descargar')
                    ->label('Descargar cierre')
                    ->icon('heroicon-m-arrow-down-tray')
                    ->link()
                    ->authorize('descargar')
                    ->url(fn (Cierre $record) => route('ingresos-egresos.cierres.descargar', $record)),
                $this->historial(),
                $this->reabrir(),
            ])
            ->emptyStateHeading('Todavía no hay cierres')
            ->emptyStateDescription('Cuando se cierre un mes de una sede, aparecerá aquí.');
    }

    /** Lo guardado en la sesión es del componente en que se puso: cambiar de componente no arrastra una sede ajena. */
    public function getTableFiltersSessionKey(): string
    {
        return $this->getTableSessionKey('filters').'.'.(app(ContextoDependencia::class)->componenteId() ?? 0);
    }

    /** Las sedes del componente de la sesión, con las inactivas: sus cierres siguen en la lista. */
    private function filtroSede(): SelectFilter
    {
        return SelectFilter::make('sede_id')
            ->label('Sede')
            ->options(fn () => Sede::orderBy('nombre')->pluck('nombre', 'id')->all())
            ->query(fn (Builder $query, array $data) => $query->when(
                filled($data['value'] ?? null) && is_scalar($data['value']),
                fn (Builder $q) => $q->where('cierres.sede_id', (int) $data['value']),
            ));
    }

    /** Los años que ya tienen algún cierre (periodo es «AAAA-MM»). */
    private function filtroAnio(): SelectFilter
    {
        return SelectFilter::make('anio')
            ->label('Año')
            ->options(fn () => Cierre::query()->distinct()->orderByDesc('periodo')->pluck('periodo')
                ->map(fn (string $periodo) => substr($periodo, 0, 4))->unique()->mapWithKeys(fn (string $anio) => [$anio => $anio])->all())
            ->query(fn (Builder $query, array $data) => $query->when(
                preg_match('/^\d{4}$/', (string) ($data['value'] ?? '')),
                fn (Builder $q) => $q->where('cierres.periodo', 'like', $data['value'].'-%'),
            ));
    }

    private function filtroMes(): SelectFilter
    {
        return SelectFilter::make('mes')
            ->label('Mes')
            ->options(fn () => collect(range(1, 12))->mapWithKeys(fn (int $mes) => [sprintf('%02d', $mes) => ucfirst(Carbon::create(2000, $mes, 1)->locale('es')->translatedFormat('F'))])->all())
            ->query(fn (Builder $query, array $data) => $query->when(
                preg_match('/^(0[1-9]|1[0-2])$/', (string) ($data['value'] ?? '')),
                fn (Builder $q) => $q->where('cierres.periodo', 'like', '%-'.$data['value']),
            ));
    }

    private function reabrir(): Action
    {
        return Action::make('reabrir')
            ->label('Reabrir periodo')
            ->icon('heroicon-m-arrow-uturn-left')
            ->authorize('reabrir')
            ->visible(fn (Cierre $record) => $record->reabierto_en === null)
            ->requiresConfirmation()
            ->modalHeading(fn (Cierre $record) => 'Reabrir '.Cierre::nombrePeriodo($record->periodo).' de '.$record->sede->nombre)
            ->modalDescription('Mientras esté abierto, se podrán registrar y corregir ingresos y egresos de ese mes. El archivo cerrado se guarda y no se borra. Para tener uno al día, hay que cerrar el mes otra vez.')
            ->modalSubmitActionLabel('Sí, reabrir')
            ->schema([Textarea::make('motivo')->label('Motivo de la reapertura')->required()->maxLength(500)])
            ->action(function (array $data, Action $action, Cierre $record) {
                try {
                    app(CierresDePeriodo::class)->reabrir($record->id, $data['motivo']);
                } catch (ValidationException $e) {
                    Notification::make()->danger()->title('No se reabrió')->body(collect($e->errors())->flatten()->first())->send();
                    $action->halt();
                }
                Notification::make()->success()->title('Se reabrió '.Cierre::nombrePeriodo($record->periodo).' de '.$record->sede->nombre)->send();
            });
    }

    private function historial(): Action
    {
        return Action::make('historial')
            ->label('Ver historial')
            ->icon('heroicon-m-clock')
            ->link()
            ->authorize('view')
            ->modalHeading(fn (Cierre $record) => 'Historial de '.Cierre::nombrePeriodo($record->periodo).' de '.$record->sede->nombre)
            ->modalContent(fn (Cierre $record) => view('ingresos-egresos.cierre-historial', ['eventos' => $this->eventos($record)]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Cerrar');
    }

    /**
     * CA-24: cada cierre, cada reapertura y cada paso a Desactualizado de esa sede y mes, en orden y sin
     * los valores del cambio. Las versiones marcadas en el mismo instante van en una sola línea.
     *
     * @return Collection<int, array{cuando: string, titulo: string, detalle: ?string}>
     */
    public function eventos(Cierre $cierre): Collection
    {
        $versiones = Cierre::with(['cerradoPor', 'reabiertoPor'])
            ->where('sede_id', $cierre->sede_id)->where('periodo', $cierre->periodo)->orderBy('version')->get();

        $eventos = collect();
        foreach ($versiones as $v) {
            $eventos->push(['en' => $v->created_at, 'titulo' => "Cerró v{$v->version} · ".($v->cerradoPor?->name ?? '—'), 'detalle' => null]);
            if ($v->reabierto_en) {
                $eventos->push(['en' => $v->reabierto_en, 'titulo' => 'Reabrió · '.($v->reabiertoPor?->name ?? '—'), 'detalle' => $v->motivo_reapertura]);
            }
        }
        foreach ($versiones->whereNotNull('desactualizado_en')->groupBy(fn (Cierre $v) => $v->desactualizado_en->toDateTimeString()) as $grupo) {
            $primero = $grupo->first();
            $lista = $grupo->pluck('version')->map(fn ($n) => "v{$n}")->join(', ', ' y ');
            $estadia = $primero->desactualizado_estadia_id ? ' de la estadía n.º '.$primero->desactualizado_estadia_id : '';
            $eventos->push(['en' => $primero->desactualizado_en,
                'titulo' => ($grupo->count() === 1 ? "Quedó desactualizada {$lista}" : "Quedaron desactualizadas {$lista}"),
                'detalle' => (self::ACCIONES[$primero->desactualizado_accion] ?? 'Un cambio en el mes').$estadia]);
        }

        $zona = config('repositorio.horario.zona');

        // Orden estable: a la misma hora se conserva el orden en que se armó (cierre, reapertura, cambio).
        return $eventos->sortBy(fn (array $e) => $e['en']->getTimestamp())->values()
            ->map(fn (array $e) => ['cuando' => $e['en']->copy()->setTimezone($zona)->fechaHora()] + $e);
    }

    public function render(): View
    {
        return view('livewire.tabla-filament');
    }
}
