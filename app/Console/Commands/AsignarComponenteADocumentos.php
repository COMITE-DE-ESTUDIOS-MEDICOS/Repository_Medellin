<?php

namespace App\Console\Commands;

use App\Enums\AccionAuditoria;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Scopes\ComponenteScope;
use App\Services\Auditor;
use App\Services\ContextoDependencia;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * DOC-37 (plan-documentos, «El comando de llenado»): pone el componente a lo que ya existía en Documentos.
 *
 * - Sin --aplicar hace todo, lo muestra y lo deshace: la revisión y la ejecución son el mismo código.
 * - Todo va en una transacción; con cualquier duda o diferencia se deshace y termina con error (CA-15, CA-25).
 * - Solo toca lo que está vacío: la segunda corrida cambia cero. Escribe con la base directo (sin modelos,
 *   sin filtros de dependencia ni de componente): no cambia «última modificación» ni toca archivos.
 * - Imprime solo cantidades e identificadores, nunca nombres de personas ni de documentos.
 */
class AsignarComponenteADocumentos extends Command
{
    protected $signature = 'documentos:asignar-componente
        {--aplicar : Guarda los cambios (exige el sitio en mantenimiento). Sin esto solo revisa y deshace}
        {--carpeta=* : ID:componente de una carpeta principal y todo lo que contiene (lista de PA-06)}';

    protected $description = 'Asigna el componente a las carpetas, documentos, enlaces, recepciones, grupos y auditoría que aún no lo tienen';

    /** tabla => columna del componente */
    private const TABLAS = [
        'carpetas' => 'componente_id',
        'documentos' => 'componente_id',
        'enlaces_carga' => 'componente_dueno_id',
        'recepciones' => 'componente_id',
        'grupos_custodia' => 'componente_id',
    ];

    /** tabla del módulo => columnas que apuntan a un documento (el componente es el de la fila) */
    private const EVIDENCIAS = [
        'marcaciones' => ['documento_id'],
        'derivaciones' => ['soporte_documento_id', 'evidencia1_documento_id', 'evidencia2_documento_id', 'evidencia3_documento_id'],
        'supervisiones' => ['evidencia1_documento_id', 'evidencia2_documento_id'],
        'casos_cctv' => ['soporte_documento_id', 'evidencia1_documento_id', 'evidencia2_documento_id', 'evidencia3_documento_id'],
    ];

    public function handle(): int
    {
        $aplicar = (bool) $this->option('aplicar');

        if ($aplicar && ! app()->isDownForMaintenance()) {
            $this->error('Para aplicar el sitio debe estar en mantenimiento (php artisan down). No se cambió nada.');

            return self::FAILURE;
        }

        DB::beginTransaction();

        try {
            $lista = $this->listaDeCarpetas();
            $evidencias = $this->evidencias();
            $dependencias = $this->dependenciasPendientes();

            foreach ($dependencias as $dependenciaId) {
                $this->llenar($dependenciaId, $lista, $evidencias, $aplicar);
            }

            // D7: la auditoría vieja de una dependencia con un solo dueño se llena aunque lo demás ya esté lleno.
            $soloAuditoria = DB::table('auditorias')->whereNull('componente_id')->whereNotNull('dependencia_id')
                ->whereNotIn('dependencia_id', $dependencias)->distinct()->pluck('dependencia_id')->sort()->values()->all();
            $llenadas = 0;
            foreach ($soloAuditoria as $dependenciaId) {
                $llenadas += $this->llenarAuditoria($dependenciaId, $aplicar) ? 1 : 0;
            }

            if ($dependencias === [] && $llenadas === 0) {
                $this->info('Nada pendiente: cero cambios.');
            }

            $aplicar ? DB::commit() : DB::rollBack();
        } catch (DomainException $e) {
            DB::rollBack();
            $this->error('Se detuvo: '.$e->getMessage());
            $this->error('No se cambió nada.');

            return self::FAILURE;
        } catch (Throwable $e) {
            DB::rollBack();
            report($e);
            $this->error('Falló a la mitad ('.class_basename($e).'). Se deshizo todo; no se cambió nada.');

            return self::FAILURE;
        }

        $this->info($aplicar ? 'Aplicado.' : 'Revisión: no se cambió nada. Corra con --aplicar para guardar.');

        return self::SUCCESS;
    }

    /** @return array<int,int> carpeta => componente, de --carpeta=ID:componente (id o slug del componente) */
    private function listaDeCarpetas(): array
    {
        $lista = [];

        foreach ((array) $this->option('carpeta') as $par) {
            [$carpetaId, $clave] = array_pad(explode(':', (string) $par, 2), 2, '');
            $carpeta = ctype_digit($carpetaId) ? DB::table('carpetas')->find((int) $carpetaId) : null;

            throw_if($carpeta === null || $clave === '', new DomainException("--carpeta={$par}: debe ser ID:componente de una carpeta que existe."));

            $componente = Componente::withoutGlobalScopes()->where('dependencia_id', $carpeta->dependencia_id)
                ->where(ctype_digit($clave) ? 'id' : 'slug', $clave)->first();

            throw_if($componente === null, new DomainException("--carpeta={$par}: ese componente no existe en la dependencia de la carpeta."));
            throw_if($carpeta->componente_id !== null && (int) $carpeta->componente_id !== $componente->id,
                new DomainException("--carpeta={$par}: la carpeta {$carpeta->id} ya tiene otro componente."));

            throw_if(isset($lista[$carpeta->id]) && $lista[$carpeta->id] !== $componente->id,
                new DomainException("--carpeta={$par}: la carpeta {$carpeta->id} aparece con dos componentes distintos."));

            $lista[$carpeta->id] = $componente->id;
        }

        return $lista;
    }

    /** @return array<int,list<int>> documento => componentes de los registros de módulos que lo guardan */
    private function evidencias(): array
    {
        $mapa = [];

        foreach (self::EVIDENCIAS as $tabla => $columnas) {
            foreach ($columnas as $columna) {
                // DB::table ve también las derivaciones eliminadas (SoftDeletes).
                foreach (DB::table($tabla)->whereNotNull($columna)->get([$columna.' as doc', 'componente_id as comp']) as $fila) {
                    $mapa[$fila->doc][(int) $fila->comp] = (int) $fila->comp;
                }
            }
        }

        return array_map('array_values', $mapa);
    }

    /** Dependencias con algo sin componente en las cinco tablas. La auditoría sola no cuenta: se llena donde hay dueño. */
    private function dependenciasPendientes(): array
    {
        $ids = [];

        foreach (self::TABLAS as $tabla => $columna) {
            $ids = array_merge($ids, DB::table($tabla)->whereNull($columna)->distinct()->pluck('dependencia_id')->all());
        }

        $ids = array_unique($ids);
        sort($ids);

        return $ids;
    }

    private function llenar(int $dep, array $lista, array $evidencias, bool $aplicar): void
    {
        $this->line("Dependencia {$dep}:");

        $antes = $this->totales($dep);

        // 1. El dueño: el único componente con Documentos. No se busca por el nombre «Calle».
        $conDocumentos = $this->conDocumentos($dep);
        throw_if($conDocumentos->count() !== 1, new DomainException(
            "dependencia {$dep} tiene datos sin componente y ".($conDocumentos->isEmpty() ? 'ningún componente' : $conDocumentos->count().' componentes').' con Documentos; se necesita exactamente uno.'
        ));
        $dueno = $conDocumentos->first();

        $carpetas = DB::table('carpetas')->where('dependencia_id', $dep)->get(['id', 'carpeta_id', 'componente_id'])->keyBy('id');
        $documentos = DB::table('documentos')->where('dependencia_id', $dep)->get(['id', 'carpeta_id', 'componente_id']);

        // 3. Documentos con registro de un módulo: toman el de ese registro. Dos componentes: se detiene.
        $docComp = [];
        foreach ($documentos->whereNull('componente_id') as $d) {
            $comps = $evidencias[$d->id] ?? [];
            throw_if(count($comps) > 1, new DomainException("el documento {$d->id} pertenece a registros de dos componentes."));
            $comps && $docComp[$d->id] = $comps[0];
        }

        // 4 y 5. Carpetas: la lista de PA-06 (con todo lo que contienen), si no, la de sus evidencias, si no, el dueño.
        $hijas = $carpetas->groupBy('carpeta_id');
        $explicita = [];
        // La entrada más específica (la carpeta más profunda) gana: se propaga de la menos a la más profunda.
        $enLista = array_filter($lista, fn ($c, $id) => $carpetas->has($id), ARRAY_FILTER_USE_BOTH);
        $profundidad = function (int $id) use ($carpetas): int {
            for ($n = 0; ($id = $carpetas[$id]->carpeta_id ?? null) !== null; $n++);

            return $n;
        };
        uksort($enLista, fn ($a, $b) => $profundidad($a) <=> $profundidad($b));
        foreach ($enLista as $id => $componente) {
            $explicita[$id] = $componente;
            $this->descendientes($id, $hijas, $componente, $explicita);
        }

        $pendientesPorCarpeta = $documentos->whereNull('componente_id')->groupBy('carpeta_id');
        $carpetaComp = [];
        foreach ($carpetas as $c) {
            if ($c->componente_id !== null) {
                $carpetaComp[$c->id] = (int) $c->componente_id;

                continue;
            }

            if (isset($explicita[$c->id])) {
                $carpetaComp[$c->id] = $explicita[$c->id];

                continue;
            }

            $de = [];
            $otros = 0;
            foreach ($pendientesPorCarpeta->get($c->id, []) as $d) {
                isset($docComp[$d->id]) ? $de[$docComp[$d->id]] = $docComp[$d->id] : $otros++;
            }

            throw_if(count($de) > 1, new DomainException("la carpeta {$c->id} guarda evidencias de dos componentes."));
            $de = array_values($de);
            $mezcla = $de !== [] && $de[0] !== $dueno->id;
            throw_if($mezcla && $otros > 0, new DomainException("la carpeta {$c->id} mezcla evidencias de otro componente con otros documentos."));
            $carpetaComp[$c->id] = $mezcla ? $de[0] : $dueno->id;
        }

        // 6. Los demás documentos toman el de su carpeta; los de la raíz, el dueño.
        foreach ($documentos->whereNull('componente_id') as $d) {
            $docComp[$d->id] ??= $d->carpeta_id ? ($carpetaComp[$d->carpeta_id] ?? $dueno->id) : $dueno->id;
        }

        // 7. Enlaces (el de su carpeta), recepciones (el de su documento o, si no, el de su enlace), grupos y auditoría (el dueño).
        $cambios = [
            'carpetas' => $this->grupos($carpetas->whereNull('componente_id')->keys(), $carpetaComp),
            'documentos' => $this->grupos(collect(array_keys($docComp)), $docComp),
        ];

        $todoDoc = $documentos->mapWithKeys(fn ($d) => [$d->id => $docComp[$d->id] ?? (int) $d->componente_id]);
        $enlaceComp = DB::table('enlaces_carga')->where('dependencia_id', $dep)->get(['id', 'carpeta_id', 'componente_dueno_id'])
            ->mapWithKeys(fn ($e) => [$e->id => $e->componente_dueno_id !== null ? (int) $e->componente_dueno_id : ($e->carpeta_id ? ($carpetaComp[$e->carpeta_id] ?? $dueno->id) : $dueno->id)]);
        $cambios['enlaces_carga'] = $this->grupos(DB::table('enlaces_carga')->where('dependencia_id', $dep)->whereNull('componente_dueno_id')->pluck('id'), $enlaceComp->all());

        $recepcionComp = DB::table('recepciones')->where('dependencia_id', $dep)->whereNull('componente_id')->get(['id', 'documento_id', 'enlace_carga_id'])
            ->mapWithKeys(fn ($r) => [$r->id => $todoDoc[$r->documento_id] ?? $enlaceComp[$r->enlace_carga_id] ?? $dueno->id]);
        $cambios['recepciones'] = $this->grupos($recepcionComp->keys(), $recepcionComp->all());

        foreach ($cambios as $tabla => $porComponente) {
            foreach ($porComponente as $componente => $ids) {
                foreach (array_chunk($ids, 500) as $trozo) {
                    DB::table($tabla)->whereIn('id', $trozo)->whereNull(self::TABLAS[$tabla])->update([self::TABLAS[$tabla] => $componente]);
                }
            }
        }

        $cambios['grupos_custodia'] = [$dueno->id => DB::table('grupos_custodia')->where('dependencia_id', $dep)->whereNull('componente_id')->pluck('id')->all()];
        DB::table('grupos_custodia')->where('dependencia_id', $dep)->whereNull('componente_id')->update(['componente_id' => $dueno->id]);

        $auditoria = DB::table('auditorias')->where('dependencia_id', $dep)->whereNull('componente_id')->update(['componente_id' => $dueno->id]);

        // 8. Comprueba contra la base ya cambiada. Cualquier diferencia lanza y se deshace todo.
        $this->comprobar($dep, $antes);

        $cantidades = ['auditoria' => $auditoria];
        foreach ($cambios as $tabla => $porComponente) {
            $cantidades[$tabla] = array_sum(array_map('count', $porComponente));
            $this->line("  {$tabla}: {$cantidades[$tabla]} de {$antes[$tabla]} asignados".($porComponente ? ' ('.collect($porComponente)->map(fn ($ids, $c) => 'componente '.$c.': '.count($ids))->implode(', ').')' : ''));
        }
        $this->line("  auditoría: {$auditoria} registros viejos marcados con el componente {$dueno->id}");
        $this->avisarMiembrosDeOtroComponente($dep, $dueno->id);

        // 9. Con --aplicar, deja el registro de auditoría con las cantidades.
        if ($aplicar) {
            app(ContextoDependencia::class)->establecer(Dependencia::withoutGlobalScopes()->find($dep));
            app(Auditor::class)->registrar(AccionAuditoria::DocumentosAsignados, $dueno, 'Asignó el componente a lo que ya existía en Documentos', $cantidades);
            app(ContextoDependencia::class)->establecer(null);
        }
    }

    /** Componentes con Documentos de la dependencia. Los eliminados no cuentan (SoftDeletes); solo se quita el filtro por usuario. */
    private function conDocumentos(int $dep)
    {
        return Componente::withoutGlobalScope(ComponenteScope::class)->where('dependencia_id', $dep)->get()
            ->filter(fn (Componente $c) => $c->tieneModulo('documentos'))->values();
    }

    /** Solo auditoría vieja: si la dependencia tiene un único dueño, se marca; si no, se deja (no bloquea). */
    private function llenarAuditoria(int $dep, bool $aplicar): bool
    {
        $duenos = $this->conDocumentos($dep);
        if ($duenos->count() !== 1) {
            return false;
        }

        $n = DB::table('auditorias')->where('dependencia_id', $dep)->whereNull('componente_id')->update(['componente_id' => $duenos[0]->id]);
        $this->line("Dependencia {$dep}:");
        $this->line("  auditoría: {$n} registros viejos marcados con el componente {$duenos[0]->id}");

        if ($aplicar) {
            app(ContextoDependencia::class)->establecer(Dependencia::withoutGlobalScopes()->find($dep));
            app(Auditor::class)->registrar(AccionAuditoria::DocumentosAsignados, $duenos[0], 'Asignó el componente a lo que ya existía en Documentos', ['auditoria' => $n]);
            app(ContextoDependencia::class)->establecer(null);
        }

        return true;
    }

    /** Pone $componente a todas las carpetas bajo $id (las ya llenas no se tocan: se ignoran al asignar). */
    private function descendientes(int $id, $hijas, int $componente, array &$explicita): void
    {
        foreach ($hijas->get($id, []) as $hija) {
            $explicita[$hija->id] = $componente;
            $this->descendientes($hija->id, $hijas, $componente, $explicita);
        }
    }

    /** @return array<int,list<int>> componente => ids */
    private function grupos($ids, array $componentes): array
    {
        $grupos = [];
        foreach ($ids as $id) {
            $grupos[$componentes[$id]][] = $id;
        }

        return $grupos;
    }

    /** @return array<string,int> totales de las cinco tablas, los miembros de los grupos y la auditoría de la dependencia */
    private function totales(int $dep): array
    {
        $t = [];
        foreach (self::TABLAS as $tabla => $columna) {
            $t[$tabla] = DB::table($tabla)->where('dependencia_id', $dep)->count();
        }
        $t['miembros'] = DB::table('grupo_custodia_usuario as m')->join('grupos_custodia as g', 'g.id', '=', 'm.grupo_custodia_id')->where('g.dependencia_id', $dep)->count()
            + DB::table('carpeta_lider as l')->join('carpetas as c', 'c.id', '=', 'l.carpeta_id')->where('c.dependencia_id', $dep)->count();
        $t['auditorias'] = DB::table('auditorias')->where('dependencia_id', $dep)->count();

        return $t;
    }

    private function comprobar(int $dep, array $antes): void
    {
        foreach (self::TABLAS as $tabla => $columna) {
            $vacios = DB::table($tabla)->where('dependencia_id', $dep)->whereNull($columna)->count();
            throw_if($vacios > 0, new DomainException("quedaron {$vacios} registros de {$tabla} sin componente."));
        }
        throw_if(DB::table('auditorias')->where('dependencia_id', $dep)->whereNull('componente_id')->exists(), new DomainException('quedó auditoría sin componente.'));
        throw_if($this->totales($dep) !== $antes, new DomainException('los totales no coinciden con los de antes.'));

        $ids = fn ($consulta) => $consulta->pluck('x.id')->implode(', ');

        $d = DB::table('documentos as x')->join('carpetas as c', 'c.id', '=', 'x.carpeta_id')
            ->where('x.dependencia_id', $dep)->whereColumn('x.componente_id', '!=', 'c.componente_id');
        throw_if($d->exists(), new DomainException('hay documentos de otro componente que su carpeta (ids: '.$ids($d).').'));

        // Motivo 3: una subcarpeta en un componente distinto del de su carpeta.
        $s = DB::table('carpetas as x')->join('carpetas as p', 'p.id', '=', 'x.carpeta_id')
            ->where('x.dependencia_id', $dep)->whereColumn('x.componente_id', '!=', 'p.componente_id');
        throw_if($s->exists(), new DomainException('hay subcarpetas de otro componente que su carpeta (ids: '.$ids($s).'). Saque la subcarpeta a la raíz o muévala, y repita.'));

        // Motivo 4: una carpeta bajo un grupo de custodia de otro componente (p. ej. CCTV de otro equipo atada al grupo de Calle).
        $g = DB::table('carpetas as x')->join('grupos_custodia as g', 'g.id', '=', 'x.grupo_custodia_id')
            ->where('x.dependencia_id', $dep)->whereColumn('x.componente_id', '!=', 'g.componente_id');
        throw_if($g->exists(), new DomainException('hay carpetas de otro componente bajo un grupo de custodia ajeno (ids: '.$ids($g).'). Cámbieles el grupo en pantalla y repita.'));

        foreach (self::EVIDENCIAS as $tabla => $columnas) {
            foreach ($columnas as $columna) {
                $e = DB::table('documentos as x')->join($tabla.' as r', 'r.'.$columna, '=', 'x.id')
                    ->where('x.dependencia_id', $dep)->whereColumn('x.componente_id', '!=', 'r.componente_id');
                throw_if($e->exists(), new DomainException("hay evidencias de {$tabla} que no quedaron en el componente de su registro (documentos: ".$ids($e).').'));
            }
        }
    }

    /** D5: quien sigue en un grupo de custodia del dueño siendo de otro equipo ya no ve nada; solo se cuenta. */
    private function avisarMiembrosDeOtroComponente(int $dep, int $dueno): void
    {
        $n = DB::table('grupo_custodia_usuario as m')
            ->join('grupos_custodia as g', 'g.id', '=', 'm.grupo_custodia_id')
            ->join('dependencia_usuario as du', fn ($j) => $j->on('du.user_id', '=', 'm.user_id')->on('du.dependencia_id', '=', 'g.dependencia_id'))
            ->where('g.dependencia_id', $dep)->where('g.componente_id', $dueno)
            ->whereNotNull('du.componente_id')->where('du.componente_id', '!=', $dueno)->count();

        $n > 0 && $this->warn("  {$n} miembros de grupos de custodia son de otro componente: siguen en el grupo pero no verán nada.");
    }
}
