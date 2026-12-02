<?php

namespace App\Livewire\IngresosEgresos;

use App\Models\Estadia;
use App\Models\Sede;
use App\Services\SedesIngresos;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * DOC-27 (IYE-07, P-01): las sedes del componente de la sesión, solo para el superadministrador.
 * Pieza aparte: moverla es cambiar dónde se incluye este @livewire. Todo se escribe por SedesIngresos.
 */
class Sedes extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable;

    /** Cubre cada clic de la tabla, que no repite el @can de la pantalla. */
    public function boot(): void
    {
        abort_unless(Gate::allows('viewAny', Sede::class), 403, 'Solo el superadministrador gestiona las sedes.');
    }

    public function getDefaultActionUrlIdentifier(): ?string
    {
        return 'sedes';
    }

    public function table(Table $table): Table
    {
        $hoy = now(config('repositorio.horario.zona'));

        return $table
            // Los dos scopes de Sede: solo el componente de la sesión.
            ->query(Sede::query())
            ->heading('Sedes')
            ->defaultSort('nombre')
            ->paginated(false)
            ->columns([
                TextColumn::make('nombre')->label('Sede')->weight('medium'),
                TextColumn::make('capacidad_hoy')->label('Capacidad hoy')
                    ->state(fn (Sede $record) => $record->capacidadEn($hoy) ?? 'Sin capacidad'),
                IconColumn::make('activa')->label('Activa')->boolean(),
                TextColumn::make('dentro')->label('Personas dentro')
                    ->state(fn (Sede $record) => Estadia::where('sede_id', $record->id)->where('estado', Estadia::ACTIVA)->count()),
            ])
            ->headerActions([$this->crear()])
            ->recordActions([$this->renombrar(), $this->cambiarCapacidad(), $this->activar(), $this->desactivar()])
            ->emptyStateHeading('Todavía no hay sedes en este componente');
    }

    private function crear(): Action
    {
        return Action::make('crearSede')
            ->label('Crear sede')
            ->icon('heroicon-m-plus')
            ->authorize('create', Sede::class)
            ->modalHeading('Crear sede')
            ->schema([
                TextInput::make('nombre')->label('Nombre')->required()->maxLength(120),
                TextInput::make('capacidad')->label('Capacidad')->integer()->type('text')->mask('99999')->placeholder('Hasta 5 dígitos')->minValue(1)->maxValue(99999)->required(),
                DatePicker::make('vigente_desde')->label('Vigente desde')->required(),
            ])
            ->action(function (array $data, Action $action) {
                $this->intentar($action, fn () => app(SedesIngresos::class)->crear($data));
                Notification::make()->success()->title('Sede creada')->send();
            });
    }

    private function renombrar(): Action
    {
        return Action::make('renombrarSede')
            ->label('Renombrar')
            ->icon('heroicon-m-pencil-square')
            ->authorize('update')
            ->modalHeading(fn (Sede $record) => "Renombrar {$record->nombre}")
            ->modalDescription('Las estadías anteriores conservan el nombre con que quedaron.')
            ->fillForm(fn (Sede $record) => ['nombre' => $record->nombre])
            ->schema([TextInput::make('nombre')->label('Nombre')->required()->maxLength(120)])
            ->action(function (array $data, Action $action, Sede $record) {
                $this->intentar($action, fn () => app(SedesIngresos::class)->renombrar($record->id, $data['nombre']));
                Notification::make()->success()->title('Sede renombrada')->send();
            });
    }

    private function cambiarCapacidad(): Action
    {
        return Action::make('cambiarCapacidad')
            ->label('Cambiar capacidad')
            ->icon('heroicon-m-users')
            ->authorize('update')
            ->modalHeading(fn (Sede $record) => "Cambiar la capacidad de {$record->nombre}")
            ->modalDescription(fn (Sede $record) => 'Capacidades anteriores: '.$this->anteriores($record))
            ->schema([
                TextInput::make('capacidad')->label('Nueva capacidad')->integer()->type('text')->mask('99999')->placeholder('Hasta 5 dígitos')->minValue(1)->maxValue(99999)->required(),
                DatePicker::make('vigente_desde')->label('Vigente desde')->required(),
                Textarea::make('motivo')->label('Motivo del cambio')->required()->maxLength(500),
            ])
            ->action(function (array $data, Action $action, Sede $record) {
                $this->intentar($action, fn () => app(SedesIngresos::class)->cambiarCapacidad($record->id, $data['capacidad'], $data['vigente_desde'], $data['motivo']));
                Notification::make()->success()->title('Capacidad cambiada')->send();
            });
    }

    private function activar(): Action
    {
        return Action::make('activarSede')
            ->label('Activar')
            ->icon('heroicon-m-check-circle')
            ->authorize('update')
            ->visible(fn (Sede $record) => ! $record->activa)
            ->requiresConfirmation()
            ->action(function (Action $action, Sede $record) {
                $this->intentar($action, fn () => app(SedesIngresos::class)->cambiarActiva($record->id, true));
                Notification::make()->success()->title('Sede activada')->send();
            });
    }

    private function desactivar(): Action
    {
        return Action::make('desactivarSede')
            ->label('Desactivar')
            ->icon('heroicon-m-no-symbol')
            ->color('danger')
            ->authorize('update')
            ->visible(fn (Sede $record) => $record->activa)
            ->requiresConfirmation()
            ->modalDescription('Deja de ofrecerse para ingresos nuevos; sus estadías anteriores se conservan.')
            ->action(function (Action $action, Sede $record) {
                $this->intentar($action, fn () => app(SedesIngresos::class)->cambiarActiva($record->id, false));
                Notification::make()->success()->title('Sede desactivada')->send();
            });
    }

    /** Las capacidades que tuvo, de la más nueva a la más vieja. */
    private function anteriores(Sede $sede): string
    {
        return $sede->capacidades()->orderByDesc('vigente_desde')->orderByDesc('id')->get()
            ->map(fn ($c) => "{$c->capacidad} desde ".$c->vigente_desde->format('d/m/Y').($c->motivo ? " ({$c->motivo})" : ''))
            ->implode('; ') ?: 'ninguna';
    }

    /** Si el servicio rechaza, se dice por qué y la ventana sigue abierta con lo escrito. */
    private function intentar(Action $action, Closure $guardar): mixed
    {
        try {
            return $guardar();
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('No se guardó')->body(collect($e->errors())->flatten()->first())->send();
            $action->halt();
        }
    }

    public function render(): View
    {
        return view('livewire.tabla-filament');
    }
}
