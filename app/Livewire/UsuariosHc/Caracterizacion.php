<?php

namespace App\Livewire\UsuariosHc;

use App\Models\UsuarioHc;
use App\Services\FichasUsuariosHc;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * DOC-26 (UHC-14, plan D8): la caracterización de una persona, en una sola pantalla. El formulario sale de
 * UsuarioHc::CAMPOS y FichasUsuariosHc::COLUMNAS: lo que cambia entre campos es dato, no código. Las reglas
 * (excluyentes, motivo, revisión, catálogos) las decide el servicio; aquí solo se pintan y se muestran sus errores.
 * La ficha se busca con el scope en cada petición: no viaja serializada.
 */
class Caracterizacion extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    /**
     * Cómo se agrupan los campos en pantalla. Lo que no esté aquí cae en «Otros datos». En pantallas
     * grandes las secciones van de a dos; las de ANCHAS ocupan toda la fila (tienen listas largas).
     */
    public const SECCIONES = [
        'Datos personales' => ['sexo', 'orientacion_sexual', 'nacionalidad', 'escolaridad', 'comuna'],
        'Situación y apoyos' => ['clasificacion', 'red_apoyo', 'nivel_apoyo', 'proteccion_infancia', 'cedula_fisica', 'portabilidad', 'codigo_900'],
        'Salud' => ['eps', 'listado_censal', 'diagnostico_psiquiatria', 'otros_diagnosticos_psiquiatria', 'diagnosticos_medicina_general',
            'sustancias', 'discapacidad', 'oxigeno_dependiente', 'autonomia', 'independencia'],
    ];

    public const ANCHAS = ['Salud', 'Otros datos'];

    /** Bloqueadas: el navegador no puede cambiarlas (otra ficha, o saltarse el aviso de revisión). */
    #[Locked]
    public int $fichaId;

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** La revisión con que se abrió el formulario (CA-15). */
    #[Locked]
    public int $revision = 0;

    /** El mensaje del servidor cuando otra persona cambió la ficha; vacío si no pasó. */
    public string $avisoRevision = '';

    private ?UsuarioHc $fichaCargada = null;

    private ?array $cargada = null;

    /** La ruta ya lo exige; esto cubre cada petición de Livewire. */
    public function boot(): void
    {
        abort_unless(Gate::allows('verCaracterizacion', $this->ficha()), 403, 'No tienes permiso para ver esta caracterización.');
    }

    public function mount(): void
    {
        $this->revision = $this->datos()['revision'];
        $this->llenar();
    }

    private function ficha(): UsuarioHc
    {
        // Con el scope de dependencia: una ficha de otra dependencia es 404.
        return $this->fichaCargada ??= UsuarioHc::findOrFail($this->fichaId);
    }

    private function datos(): array
    {
        return $this->cargada ??= app(FichasUsuariosHc::class)->caracterizacion($this->ficha());
    }

    private function puedeEditar(): bool
    {
        return Gate::allows('update', $this->ficha());
    }

    private function llenar(): void
    {
        $datos = $this->datos();
        $valores = array_diff_key($datos['valores'], array_flip($datos['ocultos']));
        $valores['edad_vista'] = is_int($datos['edad']) ? ($datos['edad'] === 1 ? '1 año' : "{$datos['edad']} años") : (string) $datos['edad'];
        $valores['motivo'] = null;
        $this->form->fill($valores);
    }

    public function form(Schema $schema): Schema
    {
        $datos = $this->datos();

        // Las columnas de adentro dependen del ancho de la sección (@…), no de la pantalla: una sección a
        // media fila no se aprieta como si tuviera la pantalla entera.
        $secciones = [
            Section::make('Fechas y edad')
                ->gridContainer()
                ->columns(['default' => 1, '@lg' => 3])
                ->schema([
                    DatePicker::make('fecha_nacimiento')->label(FichasUsuariosHc::COLUMNAS['fecha_nacimiento'])->native()
                        ->helperText('No puede ser una fecha futura.'),
                    TextInput::make('edad_vista')->label('Edad')->disabled()->dehydrated(false)
                        ->helperText('Se calcula con la fecha de nacimiento guardada.'),
                    DatePicker::make('fecha_ingreso_sistema')->label(FichasUsuariosHc::COLUMNAS['fecha_ingreso_sistema'])->native(),
                ]),
            Section::make('Tiempo en calle')
                ->description('Escribe cada número por separado, sin convertir. Déjalo vacío si no se sabe.')
                ->gridContainer()
                ->columns(['default' => 1, '@sm' => 3])
                ->schema(collect(FichasUsuariosHc::COLUMNAS)
                    ->reject(fn (string $etiqueta, string $columna) => str_starts_with($columna, 'fecha'))
                    ->map(fn (string $etiqueta, string $columna) => TextInput::make($columna)->label($etiqueta)
                        ->numeric()->integer()->minValue(0)->inputMode('numeric'))
                    ->values()->all()),
        ];

        $ubicados = [];
        foreach (self::SECCIONES as $campos) {
            $ubicados = [...$ubicados, ...$campos];
        }
        $grupos = self::SECCIONES + ['Otros datos' => array_values(array_diff(array_keys(UsuarioHc::CAMPOS), $ubicados))];

        foreach ($grupos as $titulo => $campos) {
            $componentes = [];
            foreach ($campos as $campo) {
                if (isset(UsuarioHc::CAMPOS[$campo]) && ! in_array($campo, $datos['ocultos'], true)) {
                    array_push($componentes, ...$this->componentesDe($campo));
                }
            }
            if ($componentes !== []) {
                $secciones[] = Section::make($titulo)
                    ->gridContainer()
                    ->columns(['default' => 1, '@md' => 2, '@4xl' => 3])
                    ->columnSpan(in_array($titulo, self::ANCHAS, true) ? 'full' : 1)
                    ->schema($componentes);
            }
        }

        $secciones[] = Section::make('Motivo del cambio')->columnSpanFull()->schema([
            Textarea::make('motivo')->label('Motivo del cambio')->rows(3)->maxLength(FichasUsuariosHc::MOTIVO_MAXIMO)
                ->helperText('Obligatorio si cambias o quitas un dato que ya estaba informado. Llenar un dato vacío no lo pide.'),
        ]);

        return $schema
            ->statePath('data')
            ->disabled(fn () => ! $this->puedeEditar())
            ->components([Grid::make(['default' => 1, 'xl' => 2])->schema($secciones)]);
    }

    /** @return list<\Filament\Schemas\Components\Component> */
    private function componentesDe(string $campo): array
    {
        $def = UsuarioHc::CAMPOS[$campo];
        $etiqueta = $def['etiqueta'];
        $opciones = $this->datos()['opciones'][$campo] ?? [];
        $catalogo = str_starts_with($def['fuente'], 'catalogo:') ? substr($def['fuente'], 9) : null;

        if ($def['tipo'] === 'varias' && $catalogo === null) {
            return [CheckboxList::make($campo)->label($etiqueta)->options($opciones)->columns(['default' => 1, '@md' => 2, '@4xl' => 3])->columnSpanFull()];
        }

        $select = Select::make($campo)->label($etiqueta);

        if ($catalogo === null) {
            return [$select->options($opciones)->placeholder('Sin información')];
        }

        // Catálogo: se busca en el servidor y los códigos que la ficha ya tiene salen con su texto guardado (CA-33).
        $select->searchable()
            ->placeholder('Sin información')
            ->searchPrompt('Escribe parte del nombre o el código')
            ->getSearchResultsUsing(fn (string $search) => app(FichasUsuariosHc::class)->buscarCatalogo($catalogo, $search))
            ->options($opciones);

        if ($def['tipo'] === 'una') {
            return [$select->getOptionLabelUsing(fn ($value) => $this->textoDe($campo, $catalogo, (string) $value))];
        }

        $select->multiple()->columnSpanFull()
            ->getOptionLabelsUsing(fn (array $values) => collect($values)
                ->mapWithKeys(fn ($value) => [(string) $value => $this->textoDe($campo, $catalogo, (string) $value)])->all());

        if ($def['tipo'] !== 'varias_con_principal') {
            return [$select];
        }

        // Medicina general: la principal se elige entre las que están marcadas.
        $principal = $campo.'_principal';

        return [
            $select->live()->afterStateUpdated(function ($state, $set, $get) use ($principal) {
                if (! in_array((string) $get($principal), array_map('strval', (array) $state), true)) {
                    $set($principal, null);
                }
            }),
            Radio::make($principal)->label($etiqueta.': la principal')
                ->options(fn ($get) => collect((array) $get($campo))
                    ->mapWithKeys(fn ($value) => [(string) $value => $this->textoDe($campo, $catalogo, (string) $value)])->all())
                ->helperText('Marca cuál de los diagnósticos elegidos es el principal.')
                ->visible(fn ($get) => filled($get($campo)))
                ->columnSpanFull(),
        ];
    }

    /** El texto de un código: el que la ficha ya guardó; si no, el del catálogo habilitado; si no, el código. */
    private function textoDe(string $campo, string $catalogo, string $codigo): string
    {
        $guardado = $this->datos()['textos'][$campo][$codigo] ?? null;
        if ($guardado !== null) {
            return $guardado;
        }

        return app(FichasUsuariosHc::class)->buscarCatalogo($catalogo, $codigo)[$codigo] ?? $codigo;
    }

    public function guardarAction(): Action
    {
        return Action::make('guardar')
            ->label('Guardar caracterización')
            ->authorize('update', $this->ficha())
            ->action(fn () => $this->guardarCambios());
    }

    public function guardarCambios(): void
    {
        $ficha = $this->ficha();
        Gate::authorize('update', $ficha);

        $this->avisoRevision = '';
        $this->resetErrorBag();
        $estado = $this->form->getState();
        // Desde el navegador puede llegar cualquier cosa: lo que no es texto cuenta como sin motivo.
        $motivo = is_string($estado['motivo'] ?? null) ? $estado['motivo'] : null;
        unset($estado['motivo'], $estado['edad_vista']);

        try {
            $cambios = app(FichasUsuariosHc::class)->guardarCaracterizacion($ficha, $estado, $this->revision, $motivo);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $clave => $mensajes) {
                if ($clave === 'revision') {
                    $this->avisoRevision = $mensajes[0];

                    continue;
                }
                $this->addError('data.'.$clave, $mensajes[0]);
            }

            return;
        }

        if ($cambios === []) {
            Notification::make()->title('No cambiaste ningún dato')->warning()->send();

            return;
        }

        // Lo guardado manda: vuelve a leerse la ficha, con su revisión nueva, y se limpia el motivo.
        $this->fichaCargada = null;
        $this->cargada = null;
        $this->revision = $this->datos()['revision'];
        $this->llenar();

        Notification::make()->title('Caracterización guardada')->body('Se guardó: '.implode(', ', $cambios).'.')->success()->send();
    }

    public function render(): View
    {
        return view('livewire.usuarios-hc.caracterizacion', ['puedeEditar' => $this->puedeEditar(), 'ficha' => $this->ficha()]);
    }
}
