<?php

namespace App\Console\Commands;

use DomainException;
use Generator;
use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * DOC-39: copia todos los datos de una base a otra (MySQL a PostgreSQL y, para
 * la vuelta atrás, PostgreSQL a MySQL) y comprueba que quedó igual.
 *
 * Solo copia DATOS sobre tablas ya creadas: la base destino se crea siempre con
 * `php artisan migrate`. Nunca toca la tabla `migrations`.
 *
 * No deja auditoría a propósito: un registro nuevo en el destino rompería la
 * igualdad de la copia que la verificación comprueba. La constancia va en el
 * histórico de DOC-39.
 */
class CopiarDatos extends Command
{
    protected $signature = 'datos:copiar
        {origen : Nombre de la conexión de origen (p. ej. «copia»)}
        {--hacia= : Conexión de destino (por defecto, la de la aplicación)}
        {--solo-verificar : No copia nada; solo compara origen y destino}
        {--force : No pide confirmación en producción}';

    protected $description = 'Copia todos los datos de una base a otra (MySQL ↔ PostgreSQL) y verifica que quedaron iguales';

    /**
     * Ni se copian ni se verifican: las sesiones y la caché se regeneran solas
     * (por eso los usuarios vuelven a iniciar sesión), `migrations` la lleva el
     * `migrate` del destino y la cola de trabajos nace vacía (DOC-39 §3).
     */
    private const SIN_COPIAR = ['migrations', 'sessions', 'cache', 'cache_locks', ...self::COLA];

    /** La cola de trabajos: no se copia; si quedan pendientes en el origen, no se copia nada. */
    private const COLA = ['jobs', 'job_batches', 'failed_jobs'];

    private const NULO = "\0NULO\0";

    private const SEP = "\x1F";

    private const TEXTOS = ['varchar', 'text', 'char', 'bpchar', 'longtext', 'mediumtext', 'tinytext'];

    /** Tipos cuyo valor cada motor escribe con más o menos ceros decimales al final. */
    private const CON_DECIMALES = ['decimal', 'numeric', 'float', 'float4', 'float8', 'double', 'real', 'time', 'timetz', 'timestamp', 'timestamptz', 'datetime'];

    private ConnectionInterface $origen;

    private ConnectionInterface $destino;

    /** @var array{origen: array, destino: array} tabla => columna => ['tipo', 'nullable'] */
    private array $esquema = ['origen' => [], 'destino' => []];

    /** @var list<string> tablas copiables, en orden de llaves foráneas */
    private array $tablas = [];

    /** @var array<string, list<string>> columnas autorreferenciadas por tabla */
    private array $auto = [];

    public function handle(): int
    {
        set_time_limit(0);

        $nombreOrigen = $this->argument('origen');
        $nombreDestino = $this->option('hacia') ?: config('database.default');

        foreach ([$nombreOrigen, $nombreDestino] as $nombre) {
            if (! config("database.connections.{$nombre}")) {
                $this->error("No existe la conexión «{$nombre}» en config/database.php.");

                return self::FAILURE;
            }
        }

        $inicio = microtime(true);

        try {
            $this->origen = DB::connection($nombreOrigen);
            $this->destino = DB::connection($nombreDestino);
            $this->origen->disableQueryLog();
            $this->destino->disableQueryLog();

            $soloVerificar = (bool) $this->option('solo-verificar');
            $problemas = $this->comprobar($nombreOrigen, $nombreDestino, $soloVerificar);
        } catch (Throwable $e) {
            $this->error('No se pudo preparar la copia: '.$this->mensaje($e));

            return self::FAILURE;
        }

        if ($problemas) {
            $this->error('No se copió nada. Hay que arreglar esto primero:');
            foreach ($problemas as $p) {
                $this->line(' - '.$p);
            }

            return self::FAILURE;
        }

        if (! $soloVerificar) {
            if (app()->isProduction() && ! $this->option('force')) {
                $this->warn('Origen:  '.$this->describir($this->origen));
                $this->warn('Destino: '.$this->describir($this->destino));
                if (! $this->confirm('Se copiarán todos los datos del origen al destino. ¿Continúa?')) {
                    $this->line('Cancelado. No se copió nada.');

                    return self::FAILURE;
                }
            }

            try {
                $this->copiar();
            } catch (Throwable $e) {
                $this->error('La copia se detuvo y se deshizo por completo (el destino quedó como estaba): '.($e instanceof DomainException ? $e->getMessage() : $this->mensaje($e)));

                return self::FAILURE;
            }

            try {
                $this->ajustarSecuencias();
            } catch (Throwable $e) {
                $this->error('Los datos quedaron copiados en el destino, pero falló el ajuste de sus secuencias'.$this->codigo($e).'. NO abra el sitio con esta base: cree una nueva con «php artisan migrate» y repita la copia.');

                return self::FAILURE;
            }
        }

        try {
            $ok = $this->verificar();
        } catch (Throwable $e) {
            $estado = $soloVerificar
                ? 'No se modificó ninguna de las dos bases.'
                : 'El destino quedó con los datos copiados, pero SIN verificar: NO abra el sitio con esta base hasta repetir la comprobación con «--solo-verificar».';
            $this->error('La verificación no pudo terminar'.$this->codigo($e).'. '.$estado);

            return self::FAILURE;
        }

        $segundos = round(microtime(true) - $inicio);

        if (! $ok) {
            $this->error('La verificación encontró diferencias. NO abra el sitio con esta base: revise lo anterior o repita desde cero.');

            return self::FAILURE;
        }

        $this->info("Todo coincide ({$segundos} s).");

        return self::SUCCESS;
    }

    /*
    |--------------------------------------------------------------------------
    | Comprobaciones previas
    |--------------------------------------------------------------------------
    */

    /** @return list<string> lo que impide copiar (vacío si todo está bien) */
    private function comprobar(string $nombreOrigen, string $nombreDestino, bool $soloVerificar): array
    {
        if ($nombreOrigen === $nombreDestino || $this->esLaMismaBase()) {
            return ['El origen y el destino son la misma base.'];
        }

        $problemas = [];

        try {
            $a = $this->origen->table('migrations')->pluck('migration')->all();
            $b = $this->destino->table('migrations')->pluck('migration')->all();
            foreach ([['solo en el origen', array_diff($a, $b)], ['solo en el destino', array_diff($b, $a)]] as [$donde, $dif]) {
                if ($dif) {
                    $problemas[] = "Las migraciones no coinciden; están {$donde}: ".implode(', ', $dif).'. Corra «php artisan migrate» en la que le falten.';
                }
            }
        } catch (Throwable) {
            $problemas[] = 'Alguna de las dos bases no tiene la tabla «migrations»: créela con «php artisan migrate».';
        }

        $this->esquema['origen'] = $this->leerEsquema($this->origen);
        $this->esquema['destino'] = $this->leerEsquema($this->destino);
        [$eo, $ed] = [$this->esquema['origen'], $this->esquema['destino']];

        foreach ([['solo en el origen', array_diff_key($eo, $ed)], ['solo en el destino', array_diff_key($ed, $eo)]] as [$donde, $dif]) {
            if ($dif) {
                $problemas[] = "Tablas {$donde}: ".implode(', ', array_keys($dif)).'.';
            }
        }

        foreach (array_intersect_key($ed, $eo) as $tabla => $columnas) {
            foreach ([['origen', array_diff_key($eo[$tabla], $columnas)], ['destino', array_diff_key($columnas, $eo[$tabla])]] as [$donde, $dif]) {
                if ($dif) {
                    $problemas[] = "La tabla «{$tabla}» tiene columnas solo en el {$donde}: ".implode(', ', array_keys($dif)).'.';
                }
            }
        }

        if ($problemas) {
            return $problemas;
        }

        $copiables = array_values(array_diff(array_keys($ed), self::SIN_COPIAR));

        if (! $soloVerificar) {
            $llenas = array_filter($copiables, fn ($t) => $this->destino->table($t)->exists());
            if ($llenas) {
                return ['El destino no está vacío (tablas con datos: '.implode(', ', $llenas).'). Cree una base nueva con «php artisan migrate» y vuelva a intentar.'];
            }

            $pendientes = isset($eo['jobs']) ? $this->origen->table('jobs')->count() : 0;
            if ($pendientes > 0) {
                return ["La cola del origen tiene {$pendientes} trabajo(s) pendiente(s), y la cola no se copia. Déjelos terminar («php artisan queue:work --stop-when-empty») y vuelva a intentar."];
            }

            $fallidos = isset($eo['failed_jobs']) ? $this->origen->table('failed_jobs')->count() : 0;
            if ($fallidos > 0) {
                $this->warn("Aviso: {$fallidos} trabajo(s) fallido(s) en el origen no se copian; quedan en la base de origen.");
            }
        }

        try {
            $this->tablas = $this->ordenar($copiables);
        } catch (DomainException $e) {
            return [$e->getMessage()];
        }

        foreach ($this->auto as $tabla => $columnas) {
            foreach ($columnas as $c) {
                if (! $ed[$tabla][$c]['nullable']) {
                    $problemas[] = "La columna {$tabla}.{$c} apunta a su propia tabla y no admite NULL: no se puede copiar por orden.";
                }
            }
        }

        return $problemas;
    }

    /** Motor, servidor y base; nunca contraseñas. */
    private function describir(ConnectionInterface $c): string
    {
        $cfg = $c->getConfig();

        return $cfg['driver'] === 'sqlite'
            ? 'sqlite, archivo '.($cfg['database'] ?? '')
            : "{$cfg['driver']}, servidor ".($cfg['host'] ?? '').':'.($cfg['port'] ?? '').', base '.($cfg['database'] ?? '');
    }

    /**
     * Se le pregunta al servidor, no a la configuración: «localhost» y «127.0.0.1»,
     * o el driver mysql y el mariadb, pueden ser la misma base. Se toma un candado
     * desde el origen y se mira si el destino lo ve; no pide privilegios.
     */
    private function esLaMismaBase(): bool
    {
        [$o, $d] = [$this->origen, $this->destino];
        $motor = fn (ConnectionInterface $c) => $c->getDriverName() === 'mariadb' ? 'mysql' : $c->getDriverName();

        if ($motor($o) !== $motor($d)) {
            return false;
        }

        if ($motor($o) === 'sqlite') {
            $archivo = realpath($o->getDatabaseName());

            return $archivo !== false && $archivo === realpath($d->getDatabaseName());
        }

        $marca = random_int(1, PHP_INT_MAX);

        if ($motor($o) === 'pgsql') {
            // En PostgreSQL estos candados son de cada base.
            $o->selectOne('select pg_advisory_lock(?)', [$marca], false);
            try {
                $libre = $d->selectOne('select pg_try_advisory_lock(?) as libre', [$marca], false)->libre;
                if ($libre) {
                    $d->selectOne('select pg_advisory_unlock(?)', [$marca], false);
                }

                return ! $libre;
            } finally {
                $o->selectOne('select pg_advisory_unlock(?)', [$marca], false);
            }
        }

        // En MySQL y MariaDB el candado es del servidor: falta comparar el nombre de la base.
        $candado = "datos:copiar:{$marca}";
        $base = $o->selectOne('select get_lock(?, 0), database() as base', [$candado], false)->base;
        try {
            $visto = $d->selectOne('select is_used_lock(?) as sesion, database() as base', [$candado], false);

            return $visto->sesion !== null && $visto->base === $base;
        } finally {
            $o->selectOne('select release_lock(?)', [$candado], false);
        }
    }

    /** @return array<string, array<string, array{tipo: string, nullable: bool}>> */
    private function leerEsquema(ConnectionInterface $c): array
    {
        $b = $c->getSchemaBuilder();
        $tablas = [];

        // Solo lo de esta base: sin esquema, MySQL y MariaDB listan las tablas de
        // todas las bases del servidor que el usuario puede ver.
        $esquema = match ($c->getDriverName()) {
            'pgsql' => 'public',
            'mysql', 'mariadb' => $c->getDatabaseName(),
            default => null,
        };

        foreach ($b->getTables($esquema) as $t) {
            foreach ($b->getColumns($t['name']) as $col) {
                $tablas[$t['name']][$col['name']] = ['tipo' => $col['type_name'], 'nullable' => (bool) $col['nullable']];
            }
        }

        return $tablas;
    }

    /**
     * Orden por llaves foráneas del destino. Las autorreferencias (carpetas,
     * marcaciones) no cuentan para el orden: se tratan al copiar cada tabla.
     *
     * @param  list<string>  $tablas
     * @return list<string>
     */
    private function ordenar(array $tablas): array
    {
        $b = $this->destino->getSchemaBuilder();
        $deps = [];

        foreach ($tablas as $t) {
            $deps[$t] = [];
            $this->auto[$t] = [];
            foreach ($b->getForeignKeys($t) as $fk) {
                if ($fk['foreign_table'] === $t) {
                    array_push($this->auto[$t], ...$fk['columns']);
                } elseif (in_array($fk['foreign_table'], $tablas, true)) {
                    $deps[$t][$fk['foreign_table']] = true;
                }
            }
        }

        $orden = [];
        while ($deps) {
            $listas = array_keys(array_filter($deps, fn ($d) => ! array_diff_key($d, array_flip($orden))));
            if (! $listas) {
                throw new DomainException('Hay un ciclo de llaves foráneas entre las tablas: '.implode(', ', array_keys($deps)).'. No se puede decidir el orden de copia.');
            }
            foreach ($listas as $t) {
                $orden[] = $t;
                unset($deps[$t]);
            }
        }

        return $orden;
    }

    /*
    |--------------------------------------------------------------------------
    | Copia
    |--------------------------------------------------------------------------
    */

    private function copiar(): void
    {
        $nivel = $this->destino->transactionLevel();
        $this->destino->beginTransaction();

        try {
            foreach ($this->tablas as $t) {
                $n = $this->copiarTabla($t);
                $this->line(sprintf('  %-35s %s filas', $t, number_format($n)));
            }
            $this->destino->commit();
        } catch (Throwable $e) {
            $this->destino->rollBack($nivel);

            throw $e;
        }
    }

    private function copiarTabla(string $t): int
    {
        $columnas = array_keys($this->esquema['destino'][$t]);
        $auto = $this->auto[$t] ?? [];
        $llave = $this->llave($t);
        $tanda = max(1, min(1000, intdiv(30000, count($columnas))));
        $buffer = $pendientes = [];
        $total = 0;

        foreach ($this->leer($this->origen, $t, $llave, $columnas) as $fila) {
            $fila = (array) $fila;
            foreach ($auto as $c) {
                if ($fila[$c] !== null) {
                    $pendientes[] = [array_intersect_key($fila, array_flip($llave)), $c, $fila[$c]];
                    $fila[$c] = null;
                }
            }
            $buffer[] = $fila;

            if (count($buffer) >= $tanda) {
                $this->insertar($t, $buffer, $llave);
                $total += count($buffer);
                $buffer = [];
            }
        }

        if ($buffer) {
            $this->insertar($t, $buffer, $llave);
            $total += count($buffer);
        }

        foreach ($pendientes as [$donde, $c, $valor]) {
            try {
                $this->destino->table($t)->where($donde)->update([$c => $valor]);
            } catch (Throwable $e) {
                $id = collect($donde)->map(fn ($v, $k) => "{$k}={$v}")->implode(', ');

                throw new DomainException("no se pudo completar {$c} en la tabla «{$t}», {$id}: ".$this->mensaje($e));
            }
        }

        return $total;
    }

    /** @param list<array<string, mixed>> $filas */
    private function insertar(string $t, array $filas, array $llave): void
    {
        try {
            $this->destino->transaction(fn () => $this->destino->table($t)->insert(array_map(fn ($f) => $this->convertir($t, $f), $filas)));

            return;
        } catch (Throwable) {
            // Se reintenta fila por fila para decir cuál es.
        }

        $culpables = [];
        foreach ($filas as $fila) {
            try {
                $this->destino->transaction(fn () => $this->destino->table($t)->insert($this->convertir($t, $fila)));
            } catch (Throwable $e) {
                $id = collect($llave)->map(fn ($c) => "{$c}=".($fila[$c] ?? 'NULL'))->implode(', ');
                $culpables[] = "tabla «{$t}», {$id}: ".$this->mensaje($e);
                if (count($culpables) >= 5) {
                    break;
                }
            }
        }

        if ($culpables) {
            throw new DomainException("no se pudo insertar:\n   - ".implode("\n   - ", $culpables));
        }
    }

    /** Según el tipo de la columna destino. */
    private function convertir(string $t, array $fila): array
    {
        $pg = $this->destino->getDriverName() === 'pgsql';

        foreach ($fila as $c => $v) {
            if ($v === null) {
                continue;
            }

            if ($pg) {
                if ($this->esquema['destino'][$t][$c]['tipo'] === 'bool') {
                    $fila[$c] = ! in_array($v, [0, '0', false, 'f', 'false', ''], true);
                } elseif (is_string($v) && str_contains($v, "\0")) {
                    throw new DomainException('el valor de «'.$c.'» trae el carácter nulo (\\0), que PostgreSQL no acepta en un texto');
                }
            } elseif (is_bool($v)) {
                $fila[$c] = (int) $v;
            }
        }

        return $fila;
    }

    /** Cada secuencia queda en max+1: el siguiente insert no choca con lo copiado. */
    private function ajustarSecuencias(): void
    {
        if ($this->destino->getDriverName() !== 'pgsql') {
            return;
        }

        $g = $this->destino->getQueryGrammar();

        foreach ($this->secuencias() as [$t, $c, $seq]) {
            $this->destino->select("select setval('{$seq}', coalesce((select max({$g->wrap($c)}) from {$g->wrapTable($t)}), 0) + 1, false)");
        }
    }

    /** @return list<array{string, string, string}> tabla, columna, secuencia */
    private function secuencias(): array
    {
        $g = $this->destino->getQueryGrammar();
        $lista = [];

        foreach ($this->tablas as $t) {
            foreach ($this->esquema['destino'][$t] as $c => $info) {
                if (in_array($info['tipo'], ['int2', 'int4', 'int8'], true)
                    && $seq = $this->destino->scalar('select pg_get_serial_sequence(?, ?)', [$g->wrapTable($t), $c])) {
                    $lista[] = [$t, $c, $seq];
                }
            }
        }

        return $lista;
    }

    /*
    |--------------------------------------------------------------------------
    | Lectura y verificación
    |--------------------------------------------------------------------------
    */

    /** @return list<string> */
    private function llave(string $t): array
    {
        foreach ($this->destino->getSchemaBuilder()->getIndexes($t) as $i) {
            if ($i['primary']) {
                return $i['columns'];
            }
        }

        return array_keys($this->esquema['destino'][$t]);
    }

    /** Por tandas, en el orden de la llave primaria (o de todas las columnas si no hay). */
    private function leer(ConnectionInterface $c, string $t, array $llave, array $columnas): Generator
    {
        $q = $c->table($t)->select($columnas);

        if (count($llave) === 1) {
            yield from $q->lazyById(1000, $llave[0]);

            return;
        }

        foreach ($llave as $col) {
            $q->orderBy($col);
        }

        yield from $q->lazy(1000);
    }

    private function verificar(): bool
    {
        $this->newLine();
        $this->line('Verificando...');

        $filas = $errores = $avisos = [];
        $limite = now()->addHour();

        foreach ($this->tablas as $t) {
            $o = $this->examinar('origen', $this->origen, $t, $limite);
            $d = $this->examinar('destino', $this->destino, $t, $limite);
            $igual = $o['filas'] === $d['filas'] && $o['huella'] === $d['huella'];

            $filas[] = [$t, number_format($o['filas']), number_format($d['filas']), $igual ? 'igual' : 'DIFIERE'];
            if (! $igual) {
                $errores[] = "La tabla «{$t}» no quedó igual (filas {$o['filas']} / {$d['filas']}).";
            }

            foreach ($d['futuras'] as $c => $n) {
                $avisos[] = "{$t}.{$c}: {$n} fila(s) con fecha futura (más de 1 hora adelante de ahora). Si no es lo esperado, pudo correrse la hora.";
            }

            foreach ($d['tildes'] as $c => $n) {
                if ($n > ($o['tildes'][$c] ?? 0)) {
                    $errores[] = "{$t}.{$c}: {$n} valor(es) con tildes dañadas («Ã», «Â») en el destino y ".($o['tildes'][$c] ?? 0).' en el origen.';
                }
            }
            foreach ($o['tildes'] as $c => $n) {
                if ($n > 0 && ($d['tildes'][$c] ?? 0) <= $n) {
                    $avisos[] = "{$t}.{$c}: el origen ya traía {$n} valor(es) con «Ã» o «Â» (posible tilde dañada de antes).";
                }
            }
        }

        $this->table(['Tabla', 'Filas origen', 'Filas destino', 'Contenido'], $filas);

        if ($this->destino->getDriverName() === 'pgsql') {
            foreach ($this->secuencias() as [$t, $c, $seq]) {
                $s = $this->destino->selectOne("select last_value, is_called from {$seq}");
                $siguiente = $s->last_value + ($s->is_called ? 1 : 0);
                $max = (int) $this->destino->table($t)->max($c);
                if ($siguiente <= $max) {
                    $errores[] = "La secuencia de {$t}.{$c} está atrás: el siguiente valor ({$siguiente}) no supera el máximo ({$max}).";
                }
            }
        }

        foreach ($avisos as $a) {
            $this->warn('Aviso: '.$a);
        }
        foreach ($errores as $e) {
            $this->error($e);
        }

        return ! $errores;
    }

    /**
     * Una sola lectura: filas, huella del contenido (no depende del orden),
     * fechas futuras y textos con tildes dañadas. Se cuenta en PHP porque el
     * `LIKE` de MySQL y de la intercalación ICU trata «Ã» como «A».
     *
     * @return array{filas: int, huella: list<int>, futuras: array<string, int>, tildes: array<string, int>}
     */
    private function examinar(string $lado, ConnectionInterface $c, string $t, $limite): array
    {
        $propias = $this->esquema[$lado][$t];
        $columnas = array_keys($propias);
        sort($columnas);

        $clases = [];
        foreach ($columnas as $col) {
            $tipos = [$this->esquema['origen'][$t][$col]['tipo'], $this->esquema['destino'][$t][$col]['tipo']];
            $clases[$col] = match (true) {
                (bool) array_intersect($tipos, ['json', 'jsonb']) => 'json',
                (bool) array_intersect($tipos, ['char', 'bpchar']) => 'char',
                in_array('uuid', $tipos, true) => 'uuid',
                (bool) array_intersect($tipos, self::CON_DECIMALES) => 'numero',
                default => '',
            };
        }

        $fechas = $textos = [];
        foreach ($propias as $col => $info) {
            if (str_starts_with($info['tipo'], 'timestamp') || $info['tipo'] === 'datetime') {
                $fechas[$col] = $limite->format('Y-m-d H:i:s');
            } elseif ($info['tipo'] === 'date') {
                $fechas[$col] = $limite->format('Y-m-d');
            } elseif (in_array($info['tipo'], self::TEXTOS, true)) {
                $textos[] = $col;
            }
        }

        $huella = [0, 0, 0, 0];
        $futuras = array_fill_keys(array_keys($fechas), 0);
        $tildes = array_fill_keys($textos, 0);

        foreach ($this->leer($c, $t, $this->llave($t), $columnas) as $fila) {
            $fila = (array) $fila;
            $partes = [];
            foreach ($columnas as $col) {
                $partes[] = $col.':'.$this->normalizar($fila[$col], $clases[$col]);
            }
            $md5 = md5(implode(self::SEP, $partes));
            for ($i = 0; $i < 4; $i++) {
                $huella[$i] += hexdec(substr($md5, $i * 7, 7));
            }

            foreach ($fechas as $col => $tope) {
                if ($fila[$col] !== null && (string) $fila[$col] > $tope) {
                    $futuras[$col]++;
                }
            }
            foreach ($textos as $col) {
                if (is_string($fila[$col]) && (str_contains($fila[$col], 'Ã') || str_contains($fila[$col], 'Â'))) {
                    $tildes[$col]++;
                }
            }
        }

        return [
            'filas' => $c->table($t)->count(),
            'huella' => $huella,
            'futuras' => array_filter($futuras),
            'tildes' => array_filter($tildes),
        ];
    }

    /** Deja igual lo que MySQL y PostgreSQL devuelven distinto para el mismo dato. */
    private function normalizar(mixed $v, string $clase): string
    {
        if ($v === null) {
            return self::NULO;
        }
        if (is_bool($v)) {
            return $v ? '1' : '0';
        }

        $v = (string) $v;

        return match ($clase) {
            'json' => $this->jsonCanonico($v),
            'char' => rtrim($v, ' '),
            'uuid' => strtolower($v),
            // Decimales y fracciones de segundo: sin ceros al final. En un texto sí cuentan.
            'numero' => str_contains($v, '.') && ! str_contains(strtolower($v), 'e') ? rtrim(rtrim($v, '0'), '.') : $v,
            default => $v,
        };
    }

    /** MySQL reordena las claves y agrega espacios; PostgreSQL deja el texto tal cual. */
    private function jsonCanonico(string $v): string
    {
        $d = json_decode($v, true);

        if ($d === null && strtolower(trim($v)) !== 'null') {
            return $v;
        }

        return json_encode($this->ordenarClaves($d), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function ordenarClaves(mixed $x): mixed
    {
        if (! is_array($x)) {
            return $x;
        }

        $x = array_map(fn ($y) => $this->ordenarClaves($y), $x);

        if (! array_is_list($x)) {
            ksort($x, SORT_STRING);
        }

        return $x;
    }

    /** Para los fallos después de copiar: solo el código, porque el texto del error puede traer datos. */
    private function codigo(Throwable $e): string
    {
        return $e->getCode() ? " (código {$e->getCode()})" : '';
    }

    /** Sin la sentencia SQL (trae datos): solo la primera línea del error de la base. */
    private function mensaje(Throwable $e): string
    {
        $m = ($e->getPrevious() ?? $e)->getMessage();

        // Algunos errores repiten lo que se les configuró: la contraseña nunca sale.
        foreach ([$this->origen ?? null, $this->destino ?? null] as $c) {
            if ($clave = (string) $c?->getConfig('password')) {
                $m = str_replace($clave, '***', $m);
            }
        }

        return mb_substr(trim(strtok($m, "\n")), 0, 300);
    }
}
