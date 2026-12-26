<?php

namespace Tests\Feature\Compatibilidad;

use App\Models\Documento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PhpToken;
use Tests\TestCase;

/**
 * DOC-39 (PA-04): toda búsqueda de texto pasa por `whereTexto` / `orWhereTexto`. Revisión estática de
 * `app/` y `routes/`, porque un `like` directo funciona en las pruebas y es muy lento en PostgreSQL.
 * No ve el SQL armado por partes ni el de `vendor`.
 */
class BusquedaPorLaMacroTest extends TestCase
{
    use RefreshDatabase;

    /** Archivo => cuántas veces aparece «like»: la macro, y lo que no busca lo que teclea una persona. */
    private const EXCEPCIONES = [
        'app/Providers/AppServiceProvider.php' => 2,              // la macro
        'app/Livewire/IngresosEgresos/Cierres.php' => 2,          // filtros de año y mes
        'app/Notifications/DerivacionPendiente.php' => 2,         // retirar avisos, sobre notifications.data
        'app/Console/Commands/SimularDiaTurnos.php' => 2,         // los «SIM%»
        'app/Console/Commands/SimularSemanaTurnos.php' => 1,      // los «SIM%»
        'routes/console.php' => 1,                                // «image/%»
    ];

    public function test_ca01_ninguna_busqueda_usa_like_fuera_de_la_macro(): void
    {
        $archivos = [];
        foreach (['app', 'routes'] as $carpeta) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($carpeta), \FilesystemIterator::SKIP_DOTS)) as $archivo) {
                if ($archivo->getExtension() === 'php') {
                    $ruta = str_replace('\\', '/', substr($archivo->getPathname(), strlen(base_path()) + 1));
                    $archivos[$ruta] = file_get_contents($archivo->getPathname());
                }
            }
        }

        $this->assertArrayHasKey('app/Models/Documento.php', $archivos);
        $this->assertSame([], $this->faltas($archivos),
            'Las búsquedas van por whereTexto / orWhereTexto, y una columna de Filament con ->searchable() lleva su query:.');

        // Y el revisor detecta cada falta.
        $muestra = fn (string $codigo) => $this->faltas(['muestra.php' => '<?php '.$codigo], []);

        $this->assertNotSame([], $muestra('$q->where(\'nombre\', \'like\', $t);'));
        $this->assertNotSame([], $muestra('$q->whereRaw("lower({$c}) ILIKE ?", [$t]);'));
        $this->assertNotSame([], $muestra('$q->orWhereLike(\'nombre\', $t);'));
        $this->assertNotSame([], $muestra('TextColumn::make(\'nombre\')->label(__(\'x\'))->searchable()->sortable();'));
        $this->assertNotSame([], $muestra('TextColumn::make(\'nombre\')->searchable(isIndividual: true);'));
        $this->assertNotSame([], $muestra('Select::make(\'a\')->relationship(\'a\', \'nombre\')->searchable();'));
        $this->assertNotSame([], $muestra('SelectFilter::make(\'a\')->searchable()->relationship(\'a\', \'nombre\');'));
        // Una más en un archivo exceptuado también falla.
        $this->assertNotSame([], $this->faltas(['a.php' => '<?php $q->where(\'a\', \'like\', 1)->where(\'b\', \'like\', 2);'], ['a.php' => 1]));

        // Y no confunde lo que está bien.
        $this->assertSame([], $muestra('// un like en un comentario
            $q->whereTexto(\'nombre\', $t);
            TextColumn::make(\'nombre\')->searchable(query: fn ($query, $search) => $query);
            $table->searchable()->searchUsing($f);
            Select::make(\'a\')->options([])->searchable();
            Select::make(\'b\')->relationship(\'b\', \'n\')->searchable()->getSearchResultsUsing($f);'));
    }

    public function test_ca01_en_postgresql_la_macro_compara_con_unaccent(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('En los demás motores la macro es la consulta de siempre.');
        }

        // Sin unaccent todo sigue dando lo mismo, por la intercalación, pero muy lento (PA-04).
        foreach ([null, '!'] as $escape) {
            $sql = DB::table('documentos')->whereTexto('nombre', '%a%', $escape)->toSql();

            $this->assertStringContainsString('lower(unaccent("nombre"::text collate "default")) like ', $sql);
            $this->assertStringContainsString('lower(string_agg(', $sql);
        }
    }

    public function test_ca02_lo_que_unaccent_vuelve_signo_de_patron_se_busca_como_texto(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('La extensión unaccent solo existe en PostgreSQL.');
        }

        // Todos los caracteres de Unicode de los que unaccent saca ! % _ o \, sin lista escrita a mano.
        $signos = array_column(DB::select(
            "select chr(i) as c from generate_series(161, 65535) as i
              where i not between 55296 and 57343 and unaccent(chr(i)) ~ '[!%_\\\\\\\\]'"
        ), 'c');
        $this->assertContains('¡', $signos);

        $halla = fn (string $texto, string $patron, ?string $escape) => DB::query()
            ->fromRaw('(select cast(? as text) as x) as t', [$texto])->whereTexto('x', $patron, $escape)->exists();

        foreach ($signos as $c) {
            // Como lo arman los buscadores: unos escapan (documentos y columnas) y otros no.
            foreach ([[Documento::patronLike("a{$c}b"), Documento::ESCAPE_LIKE], ["%a{$c}b%", null]] as [$patron, $escape]) {
                $this->assertTrue($halla("a{$c}b", $patron, $escape), "«{$c}» no se encuentra a sí mismo.");
                $this->assertFalse($halla('axyzb', $patron, $escape), "«{$c}» actúa como comodín.");
            }
        }
    }

    /**
     * @param  array<string, string>  $archivos  ruta => código
     * @param  array<string, int>  $excepciones
     * @return list<string>
     */
    private function faltas(array $archivos, array $excepciones = self::EXCEPCIONES): array
    {
        $faltas = [];

        foreach ($archivos as $ruta => $codigo) {
            $t = array_values(array_filter(PhpToken::tokenize($codigo), fn (PhpToken $x) => ! $x->isIgnorable()));
            $likes = 0;

            foreach ($t as $i => $token) {
                if ($token->is([T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE])) {
                    $likes += preg_match_all('/\bi?like\b/i', $token->text);
                } elseif ($token->is(T_STRING) && preg_match('/^(or)?where(not)?like$/i', $token->text)) {
                    $likes++;
                } elseif ($token->is(T_DOUBLE_COLON) && ($t[$i + 1]->text ?? '') === 'make') {
                    $clase = class_basename($t[$i - 1]->text);
                    $cadena = $this->cadena($t, $i + 2);

                    if (str_ends_with($clase, 'Column') && ($cadena['searchable'] ?? 'query:') !== 'query:') {
                        $faltas[] = "{$ruta}:{$token->line} {$clase} con ->searchable() sin query:";
                    }
                    if (in_array($clase, ['Select', 'SelectFilter'], true) && isset($cadena['relationship'], $cadena['searchable'])
                        && ! isset($cadena['getSearchResultsUsing'])) {
                        $faltas[] = "{$ruta}:{$token->line} {$clase} con relationship y searchable sin getSearchResultsUsing";
                    }
                }
            }

            if ($likes !== ($excepciones[$ruta] ?? 0)) {
                $faltas[] = "{$ruta}: {$likes} «like», se esperaban ".($excepciones[$ruta] ?? 0);
            }
        }

        return $faltas;
    }

    /**
     * Los métodos encadenados tras el paréntesis de make(), con sus dos primeros elementos
     * («query:» si el primer argumento se llama así).
     *
     * @param  list<PhpToken>  $t
     * @return array<string, string>
     */
    private function cadena(array $t, int $i): array
    {
        $metodos = [];

        while (($t[$i]->text ?? '') === '(') {
            for ($abiertos = 0; isset($t[$i]); $i++) {
                if (in_array($t[$i]->text, ['(', '[', '{', '${'], true)) {
                    $abiertos++;
                } elseif (in_array($t[$i]->text, [')', ']', '}'], true) && --$abiertos === 0) {
                    break;
                }
            }

            if (! ($t[$i + 1] ?? null)?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR])) {
                break;
            }

            $metodos[$t[$i + 2]->text] = ($t[$i + 4]->text ?? '').($t[$i + 5]->text ?? '');
            $i += 3;
        }

        return $metodos;
    }
}
