<?php

namespace Tests\Feature\Compatibilidad;

use App\Enums\AccionAuditoria;
use App\Enums\EstadoNovedad;
use App\Enums\RolDependencia;
use App\Enums\TipoNovedad;
use App\Livewire\SeguridadCctv\Casos;
use App\Models\Auditoria;
use App\Models\Ausencia;
use App\Models\Aviso;
use App\Models\CasoCctv;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Derivacion;
use App\Models\EnlaceCarga;
use App\Models\EnlaceTurno;
use App\Models\Marcacion;
use App\Models\Nodo;
use App\Models\NovedadTurno;
use App\Models\Supervision;
use App\Models\TipoTurno;
use App\Models\User;
use App\Models\UsuarioHc;
use App\Services\ContextoDependencia;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * DOC-39, CA-37: cuando el criterio de orden se repite, cada motor desempata a su manera y en una lista
 * por páginas una fila puede salir dos veces o ninguna. El `id` va al final, en el mismo sentido.
 *
 * Además de lo que sale, se mira la cláusula ORDER BY: muchas veces SQLite entrega los empates en el
 * orden esperado sin pedírselo, y la prueba no vería la falta.
 */
class EmpatesTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    private Componente $calle;

    private Colaborador $persona;

    private User $coordinador;

    /** @var list<string> las consultas que se han hecho */
    private array $consultas = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Todo lo que se crea queda con la misma fecha y hora: puros empates.
        $this->travelTo(now()->startOfMonth()->addDays(9)->setTime(10, 0));
        config(['repositorio.por_pagina' => 3]);

        $this->dependencia = Dependencia::factory()->create();
        $this->calle = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $this->persona = Colaborador::factory()->en($this->calle)->create(['nombre' => 'Laura Gómez']);
        $this->coordinador = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->calle);

        DB::listen(function ($consulta): void {
            $this->consultas[] = str_replace(['"', '`'], '', $consulta->sql);
        });
    }

    public function test_ca37_los_empates_salen_siempre_igual(): void
    {
        $this->actingAs($this->coordinador);

        $this->auditoria();
        $this->marcaciones();
        $this->novedades();
        $this->derivaciones();
        $this->supervisiones();
        $casos = $this->casosCctv();
        $this->personasDeCampo();
        $this->enlaces();
        $this->avisos();
        $this->usuariosHc();
        $this->tablaDeCctv($casos);
    }

    private function auditoria(): void
    {
        $filas = $this->crear(60, fn (int $i) => Auditoria::create([
            'dependencia_id' => $this->dependencia->id, 'componente_id' => $this->calle->id, 'user_id' => $this->coordinador->id,
            'accion' => AccionAuditoria::DocumentoCreado->value, 'descripcion' => "Registro {$i}",
        ]));

        $this->assertPaginas(route('auditoria.index'), 'registros', array_reverse($filas), 50);
        $this->assertOrden('auditorias', 'created_at desc, id desc');
    }

    private function marcaciones(): void
    {
        $filas = $this->crear(8, fn (int $i) => Marcacion::factory()->de($this->persona)->create([
            'marcada_at' => now(),
            'nodo_id' => Nodo::factory()->create(['componente_id' => $this->calle->id, 'nombre' => "N{$i}"])->id,
        ]));

        $this->assertPaginas(route('admin.turnos.marcaciones.index'), 'marcaciones', array_reverse($filas));
        $this->assertOrden('marcaciones', 'marcada_at desc, id desc');

        // El Excel de Nómina sale de Jornadas: de la primera a la última.
        $this->assertExcel(route('admin.turnos.marcaciones.exportar'), 'Turnos', range(1, 8), 'N');
        $this->assertOrden('marcaciones', 'colaborador_id asc, marcada_at asc, id asc');
    }

    private function novedades(): void
    {
        $marcas = Marcacion::orderBy('id')->pluck('id')->all();
        $filas = $this->crear(8, fn (int $i) => NovedadTurno::create([
            'dependencia_id' => $this->dependencia->id, 'colaborador_id' => $this->persona->id,
            'componente_id' => $this->calle->id, 'marcacion_id' => $marcas[$i - 1], 'fecha' => now(),
            'tipo' => TipoNovedad::HorasExtra, 'detalle' => 'Pasó de la jornada',
            'estado' => EstadoNovedad::Pendiente, 'comentario' => "E{$i}",
        ]));

        $this->assertPaginas(route('admin.turnos.novedades.index'), 'novedades', array_reverse($filas));
        $this->assertExcel(route('admin.turnos.novedades.exportar'), 'Novedades', range(8, 1));
        $this->assertOrden('novedades_turno', 'created_at desc, id desc');
    }

    private function derivaciones(): void
    {
        // Dos personas con los mismos casos atendidos: en la analítica, por nombre.
        $zoila = Colaborador::factory()->en($this->calle)->create(['nombre' => 'Zoila Ruiz']);
        $ana = Colaborador::factory()->en($this->calle)->create(['nombre' => 'Ana Ríos']);

        $filas = $this->crear(8, function (int $i) use ($zoila, $ana): Derivacion {
            $quien = $i % 2 ? $zoila : $ana;

            return Derivacion::create([
                'dependencia_id' => $this->dependencia->id, 'componente_id' => $this->calle->id, 'numero' => $i,
                'colaborador_id' => $quien->id, 'cedula' => $quien->documento, 'nombre' => $quien->nombre,
                'fecha_requerimiento' => now()->toDateString(), 'hora_requerimiento' => '08:00',
                'entidad' => 'Policía Nacional', 'descripcion' => "E{$i}", 'ubicacion' => 'Cra. 65 #97-121',
                'estado' => Derivacion::SOLUCIONADA, 'hora_respuesta' => '09:00', 'tiempo_respuesta_min' => 60,
            ]);
        });

        $this->assertPaginas(route('admin.turnos.derivaciones.index'), 'derivaciones', array_reverse($filas));
        $this->assertExcel(route('admin.turnos.derivaciones.exportar'), null, range(8, 1));
        $this->assertOrden('derivaciones', 'estado = ? desc, fecha_requerimiento desc, hora_requerimiento desc, id desc');

        $personas = $this->get(route('admin.turnos.derivaciones.index'))->viewData('traza')['personas'];
        $this->assertSame(['Ana Ríos', 'Zoila Ruiz'], $personas->pluck('nombre')->all());
        $this->assertOrden('derivaciones', 'total desc, nombre asc, colaborador_id asc, cedula asc');

        // Dos nodos sin responder, igual de atrasados: primero el del caso registrado antes.
        $primero = Nodo::factory()->create(['componente_id' => $this->calle->id, 'nombre' => 'Zona Sur']);
        $despues = Nodo::factory()->create(['componente_id' => $this->calle->id, 'nombre' => 'Alta Vista']);
        // El de id mayor se guarda primero: sin pedir el orden, PostgreSQL lo entregaría de primero.
        foreach ([902 => $despues, 901 => $primero] as $id => $nodo) {
            Derivacion::forceCreate([
                'id' => $id, 'dependencia_id' => $this->dependencia->id, 'componente_id' => $this->calle->id,
                'nodo_id' => $nodo->id, 'fecha_requerimiento' => now()->toDateString(),
                'hora_requerimiento' => '08:00', 'entidad' => 'Policía Nacional', 'descripcion' => 'Pendiente',
                'ubicacion' => 'Cra. 65 #97-121', 'estado' => Derivacion::PENDIENTE,
            ]);
        }

        $sinRespuesta = $this->get(route('admin.turnos.derivaciones.index'))->viewData('traza')['sin_respuesta'];
        $this->assertSame(['Zona Sur', 'Alta Vista'], $sinRespuesta->keys()->all());
        $this->assertOrden('derivaciones', 'id asc');
    }

    private function supervisiones(): void
    {
        $nodo = Nodo::factory()->create(['componente_id' => $this->calle->id, 'nombre' => 'Norte']);
        $zoila = Colaborador::factory()->en($this->calle)->create(['nombre' => 'Zoila Supervisa']);
        $ana = Colaborador::factory()->en($this->calle)->create(['nombre' => 'Ana Supervisa']);

        $filas = $this->crear(8, function (int $i) use ($nodo, $zoila, $ana): Supervision {
            $quien = $i % 2 ? $zoila : $ana;

            return Supervision::create([
                'dependencia_id' => $this->dependencia->id, 'componente_id' => $this->calle->id,
                'supervisor_id' => $quien->id, 'supervisor_nombre' => $quien->nombre, 'supervisor_cedula' => $quien->documento,
                'dinamizador1_id' => $this->persona->id, 'nodo_id' => $i % 2 ? $nodo->id : null,
                'visita_at' => now(), 'descripcion_punto' => "E{$i}",
                'c_horario' => 4, 'c_presencia' => 4, 'c_territorio' => 4, 'c_aplicativos' => 4, 'c_protocolos' => 4,
                'c_epp' => 4, 'c_comunidad' => 4, 'c_mediacion' => 4, 'c_presentacion' => 4, 'calificacion_global' => 4,
                'incidencia' => 'ninguna', 'casos_escalados' => false, 'recomendaciones' => 'Ninguna',
            ]);
        });

        $this->assertPaginas(route('admin.turnos.supervisiones.index'), 'supervisiones', array_reverse($filas));
        $this->assertExcel(route('admin.turnos.supervisiones.exportar'), 'Supervisiones', range(8, 1));
        $this->assertOrden('supervisiones', 'visita_at desc, id desc');

        // Las tablas agrupadas, todas empatadas: por nombre, y «Sin nodo» primero.
        $analitica = $this->get(route('admin.turnos.supervisiones.index'))->viewData('analitica');
        $this->assertSame(['Ana Supervisa', 'Zoila Supervisa'], $analitica['supervisores']->pluck('nombre')->all());
        $this->assertSame(['Sin nodo', 'Norte'], $analitica['nodos']->pluck('nodo')->all());
        $this->assertOrden('supervisiones', 'supervisor_nombre asc, supervisor_id asc');
        $this->assertOrden('supervisiones', 'nodo_id is not null, nodo_id asc');
        $this->assertOrden('supervisiones', 'dinamizador1_id asc');
        $this->assertOrden('supervisiones', 'dinamizador2_id asc');
    }

    /** @return list<int> */
    private function casosCctv(): array
    {
        $filas = $this->crear(30, fn (int $i) => CasoCctv::factory()->de($this->calle)
            ->create(['numero' => $i, 'descripcion' => "E{$i}", 'requerido_at' => now()]));

        $this->assertExcel(route('admin.turnos.cctv.exportar'), 'Casos', range(1, 30));
        $this->assertOrden('casos_cctv', 'requerido_at asc, id asc');

        return $filas;
    }

    private function personasDeCampo(): void
    {
        $this->crear(8, fn () => Colaborador::factory()->en($this->calle)->create(['nombre' => 'Repetido Igual']));
        $filas = Colaborador::orderBy('nombre')->orderBy('id')->pluck('id')->all();

        $this->assertPaginas(route('admin.turnos.colaboradores.index'), 'colaboradores', $filas);
        $this->assertOrden('colaboradores', 'nombre asc, id asc');

        // La ficha: ausencias, recibidos y marcaciones anuladas.
        $this->crear(3, fn () => Ausencia::create([
            'colaborador_id' => $this->persona->id, 'dependencia_id' => $this->dependencia->id,
            'tipo_turno_id' => TipoTurno::firstOrCreate(
                ['componente_id' => $this->calle->id, 'codigo' => 'D'], ['nombre' => 'Descanso', 'es_turno' => false])->id,
            'desde' => now(), 'hasta' => now(),
        ]));

        $this->get(route('admin.turnos.colaboradores.show', $this->persona))->assertOk();
        $this->assertOrden('ausencias', 'desde desc, id desc');
        $this->assertOrden('recepciones', 'created_at desc, id desc');
        $this->assertOrden('marcaciones', 'marcada_at desc, id desc');

        // Salidas sin entrada a la misma hora: las sueltas, de la última registrada a la primera,
        // y «la última marca» es la registrada después.
        $otra = Colaborador::factory()->en($this->calle)->create();
        // Se guardan con los id revueltos, para que el orden de llegada no sea el de los id.
        foreach ([952, 953, 951] as $id) {
            Marcacion::factory()->de($otra)->salida()->create(['id' => $id, 'marcada_at' => now()]);
        }

        $ficha = $this->get(route('admin.turnos.colaboradores.show', $otra))->assertOk();
        $this->assertSame([953, 952, 951], $ficha->viewData('sueltas')->pluck('id')->all());
        $this->assertSame(953, $ficha->viewData('ultimaId'));
        $this->assertOrden('marcaciones', 'id desc');
        // La misma cláusula que las anuladas: se mira la consulta de la última marca.
        $this->assertNotEmpty(
            preg_grep('/^select id from marcaciones .* order by marcada_at desc, id desc limit 1$/', $this->consultas),
            'Falta el desempate en la última marca.',
        );

        // Las anuladas, de la última registrada a la primera.
        foreach ([962, 963, 961] as $id) {
            Marcacion::factory()->de($otra)->create(['id' => $id, 'marcada_at' => now(), 'anulada_at' => now()]);
        }

        $ficha = $this->get(route('admin.turnos.colaboradores.show', $otra))->assertOk();
        $this->assertSame([963, 962, 961], $ficha->viewData('anuladas')->pluck('id')->all());
        $this->assertNotEmpty(
            preg_grep('/^select \* from marcaciones where .*anulada_at is not null.* order by marcada_at desc, id desc$/', $this->consultas),
            'Falta el desempate en las marcaciones anuladas.',
        );

        // Dos novedades de un turno: en el orden en que se registraron. El de id mayor se guarda primero,
        // y su tipo va antes en el alfabeto (el orden del índice).
        $tercera = Colaborador::factory()->en($this->calle)->create();
        $entrada = Marcacion::factory()->de($tercera)->create(['marcada_at' => now()]);
        foreach ([972 => TipoNovedad::FueraDeZona, 971 => TipoNovedad::SinUbicacion] as $id => $tipo) {
            NovedadTurno::forceCreate([
                'id' => $id, 'dependencia_id' => $this->dependencia->id, 'colaborador_id' => $tercera->id,
                'componente_id' => $this->calle->id, 'marcacion_id' => $entrada->id, 'fecha' => now(),
                'tipo' => $tipo, 'detalle' => 'Al marcar', 'estado' => EstadoNovedad::Pendiente,
            ]);
        }

        $turno = $this->get(route('admin.turnos.colaboradores.show', $tercera))->assertOk()->viewData('turnos')->first();
        $this->assertSame([971, 972], $turno['novedades']->pluck('id')->values()->all());
        $this->assertOrden('novedades_turno', 'id asc');
    }

    private function enlaces(): void
    {
        $filas = $this->crear(8, fn () => EnlaceTurno::factory()->de($this->calle)->create());
        $this->assertPaginas(route('admin.turnos.enlaces.index'), 'enlaces', array_reverse($filas));
        $this->assertOrden('enlaces_turno', 'created_at desc, id desc');

        $filas = $this->crear(8, fn () => EnlaceCarga::factory()->create(['dependencia_id' => $this->dependencia->id]));
        $this->assertPaginas(route('admin.enlaces.index'), 'enlaces', array_reverse($filas));
        $this->assertOrden('enlaces_carga', 'created_at desc, id desc');
    }

    private function avisos(): void
    {
        $filas = $this->crear(8, fn (int $i) => Aviso::create([
            'dependencia_id' => $this->dependencia->id, 'titulo' => "E{$i}", 'mensaje' => 'Mensaje',
            'destinatarios' => 1, 'enviado_por' => $this->coordinador->id,
        ]));

        $this->actingAs($this->usuarioCon(RolDependencia::Administracion, $this->dependencia));
        $this->assertSame(array_reverse($filas), $this->get(route('admin.avisos.index'))->assertOk()->viewData('avisos')->pluck('id')->all());
        $this->assertOrden('avisos', 'created_at desc, id desc');
        $this->actingAs($this->coordinador);
    }

    private function usuariosHc(): void
    {
        $filas = $this->crear(8, fn () => UsuarioHc::factory()->en($this->calle)
            ->create(['primer_nombre' => 'Juan', 'primer_apellido' => 'Pérez', 'alias' => 'El Mono']));

        $this->actingAs($this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->calle));
        $salen = $this->post(route('usuarios-hc.coincidencias'), ['alias' => 'El Mono'])->assertOk()->viewData('fichas');

        $this->assertSame($filas, $salen->pluck('id')->all());
        $this->assertOrden('usuarios_hc', 'nombre_completo asc, id asc');
    }

    /**
     * La lista de Seguridad CCTV es una tabla de Filament: ya desempataba sola, y así se queda. Va al
     * final porque Livewire deja puesto su propio número de página para las peticiones que sigan.
     *
     * @param  list<int>  $filas
     */
    private function tablaDeCctv(array $filas): void
    {
        $contexto = app(ContextoDependencia::class);
        $contexto->establecer($this->dependencia);
        $contexto->establecerComponente($this->calle);

        $tabla = Livewire::test(Casos::class);
        $salen = collect($tabla->instance()->getTableRecords()->items())->pluck('id');
        $tabla->call('gotoPage', 2);
        $salen = $salen->merge(collect($tabla->instance()->getTableRecords()->items())->pluck('id'));

        $this->assertSame(array_reverse($filas), $salen->all());
    }

    /**
     * Crea las filas y vuelve a escribir las dos primeras: en PostgreSQL quedan al final de la tabla,
     * así que sin desempate no saldrían en el orden en que se crearon.
     *
     * @param  callable(int): Model  $una
     * @return list<int> sus id, en orden de creación
     */
    private function crear(int $cuantas, callable $una): array
    {
        $filas = array_map($una, range(1, $cuantas));

        foreach (array_slice($filas, 0, 2) as $fila) {
            DB::table($fila->getTable())->where('id', $fila->getKey())->update(['id' => $fila->getKey()]);
        }

        return array_map(fn (Model $fila): int => $fila->getKey(), $filas);
    }

    /** Pasando las páginas sale cada fila una vez y en ese orden. */
    private function assertPaginas(string $url, string $dato, array $esperado, int $porPagina = 3): void
    {
        $salen = [];
        foreach (range(1, (int) ceil(count($esperado) / $porPagina)) as $pagina) {
            $lista = $this->get($url.'?page='.$pagina)->assertOk()->viewData($dato);
            $salen = [...$salen, ...collect($lista->items())->pluck('id')->all()];
        }

        $this->assertSame($esperado, array_slice($salen, 0, count($esperado)), $url);
        $this->assertSame(count($salen), count(array_unique($salen)), "Se repite una fila: {$url}");
    }

    /** Las filas marcadas «E1», «E2»… (o con otra letra) salen en el Excel en ese orden. */
    private function assertExcel(string $url, ?string $hoja, array $esperado, string $letra = 'E'): void
    {
        /** @var TestResponse $respuesta */
        $respuesta = $this->get($url)->assertOk();
        $marcas = collect($this->hojaXlsx($respuesta, $hoja ?? $this->primeraHoja($respuesta)))
            ->map(fn (array $fila) => collect($fila)->first(fn ($celda) => is_string($celda) && preg_match("/^{$letra}\\d+$/", $celda)))
            ->filter()->values()->all();

        $this->assertSame(array_map(fn (int $i) => $letra.$i, $esperado), $marcas, $url);
    }

    private function primeraHoja(TestResponse $respuesta): string
    {
        $zip = new \ZipArchive;
        $zip->open($respuesta->baseResponse->getFile()->getPathname());
        $nombre = (string) simplexml_load_string($zip->getFromName('xl/workbook.xml'))->sheets->sheet[0]['name'];
        $zip->close();

        return $nombre;
    }

    /** Alguna consulta de la tabla pidió exactamente ese orden. */
    private function assertOrden(string $tabla, string $orden): void
    {
        $pedidos = [];
        foreach ($this->consultas as $sql) {
            if (preg_match("/from {$tabla}\b.* order by (.+?)( limit | offset |$)/s", $sql, $partes)) {
                $pedidos[] = $partes[1];
            }
        }

        $this->assertContains($orden, $pedidos, "Falta el desempate en {$tabla}.");
    }
}
