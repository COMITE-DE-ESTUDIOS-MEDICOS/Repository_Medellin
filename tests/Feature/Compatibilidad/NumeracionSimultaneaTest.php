<?php

namespace Tests\Feature\Compatibilidad;

use App\Models\Carpeta;
use App\Models\CasoCctv;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Derivacion;
use Illuminate\Support\Facades\DB;

/** DOC-39 (CA-09): numerar casos con otra persona trabajando a la vez. */
class NumeracionSimultaneaTest extends DosProcesosTestCase
{
    private Componente $componente;

    protected function setUp(): void
    {
        parent::setUp();

        $this->componente = Componente::factory()->create();
    }

    public function test_ca09_atender_el_ultimo_caso_cctv_mientras_se_registra_otro_no_da_bloqueo_mutuo(): void
    {
        $ultimo = $this->crear(CasoCctv::class, 1);
        $dependencia = $this->componente->dependencia_id;

        $seDetuvo = null;

        DB::transaction(function () use ($ultimo, $dependencia, &$seDetuvo) {
            CasoCctv::withoutGlobalScopes()->whereKey($ultimo->id)->lockForUpdate()->firstOrFail();
            $seDetuvo = $this->lanzar($this->registrar(CasoCctv::class, intentos: 1));

            // Como al atender: filas nuevas con llave foránea a la dependencia.
            Carpeta::withoutGlobalScopes()->create(['dependencia_id' => $dependencia, 'nombre' => 'CCTV · prueba']);
        });

        $this->assertSame('2', $this->resultado());
        // En MariaDB registrar espera a quien atiende; en PostgreSQL no.
        $this->assertSame(DB::getDriverName() !== 'pgsql', $seDetuvo);
    }

    public function test_ca09_dos_registros_a_la_vez_dan_dos_codigos_distintos(): void
    {
        $dependencia = $this->componente->dependencia_id;

        foreach ([Derivacion::class, CasoCctv::class] as $modelo) {
            $this->crear($modelo, 1);

            $seDetuvo = false;

            DB::transaction(function () use ($modelo, $dependencia, &$seDetuvo) {
                $numero = Dependencia::ultimoNumero($dependencia, $modelo) + 1;
                $seDetuvo = $this->lanzar($this->registrar($modelo, intentos: 3));
                $this->crear($modelo, $numero);
            });

            $this->assertSame('3', $this->resultado(), $modelo);
            $this->assertTrue($seDetuvo, "{$modelo}: el segundo registro no esperó su turno.");
            $this->assertSame([1, 2, 3], $modelo::withoutGlobalScopes()->orderBy('numero')->pluck('numero')->all());
        }
    }

    /** Lo que hace el otro proceso: numerar e insertar en una transacción. Devuelve el número. */
    private function registrar(string $modelo, int $intentos): string
    {
        $alta = $modelo === CasoCctv::class
            ? 'App\Models\CasoCctv::factory()->de($componente)->create(["numero" => $numero]);'
            : 'App\Models\Derivacion::withoutGlobalScopes()->create('.var_export($this->derivacion(), true).' + ["numero" => $numero]);';

        return '$componente = App\Models\Componente::withoutGlobalScopes()->findOrFail('.$this->componente->id.');
            return Illuminate\Support\Facades\DB::transaction(function () use ($componente) {
                $numero = App\Models\Dependencia::ultimoNumero($componente->dependencia_id, '.var_export($modelo, true).') + 1;
                '.$alta.'

                return (string) $numero;
            }, '.$intentos.');';
    }

    private function crear(string $modelo, int $numero)
    {
        return $modelo === CasoCctv::class
            ? CasoCctv::factory()->de($this->componente)->create(['numero' => $numero])
            : Derivacion::withoutGlobalScopes()->create($this->derivacion() + ['numero' => $numero]);
    }

    private function derivacion(): array
    {
        return [
            'dependencia_id' => $this->componente->dependencia_id, 'componente_id' => $this->componente->id,
            'remitente' => 'alcaldia', 'entidad' => 'Alcaldía', 'descripcion' => 'Caso.', 'ubicacion' => 'Allí',
            'estado' => Derivacion::PENDIENTE, 'fecha_requerimiento' => '2026-11-15', 'hora_requerimiento' => '09:00',
        ];
    }
}
