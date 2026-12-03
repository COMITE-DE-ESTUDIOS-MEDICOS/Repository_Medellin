<?php

namespace Database\Seeders;

use App\Enums\AccionAuditoria;
use App\Models\Cie10;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\IdentidadUsuarioHc;
use App\Models\Pais;
use App\Models\User;
use App\Models\UsuarioHc;
use App\Services\Auditor;
use App\Services\ContextoDependencia;
use App\Services\FichasUsuariosHc;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Fichas de Usuarios HC INVENTADAS para probar la lista, la búsqueda, la corrección y la
 * caracterización a mano (DOC-26). Solo en local: los nombres y los documentos son ficticios
 * (documentos 92000000x, apellido con «(DEMO)») y cuelgan de «DEMO · Básica» y «DEMO ·
 * Estabilización». No hay fotos de personas: la de muestra es una silueta dibujada.
 *
 *   php artisan db:seed --class=DemoUsuariosHcSeeder
 *
 * Complementa a DemoIngresosEgresosSeeder (documentos 91000000x): usan los mismos dos
 * componentes y se pueden correr en cualquier orden y varias veces. Aquí solo se AGREGA
 * el módulo «Usuarios HC» a los que el componente ya tenga.
 *
 * Usa FichasUsuariosHc de verdad, actuando como el superadministrador, para que el
 * historial, las identidades anteriores y la auditoría queden como en el uso real. Una
 * ficha que ya existe (por su documento, o por su nombre si no tiene) no se vuelve a tocar.
 */
class DemoUsuariosHcSeeder extends Seeder
{
    private const COMPONENTES = ['basica' => 'DEMO · Básica', 'estabilizacion' => 'DEMO · Estabilización'];

    /**
     * [componente, tipo, documento, nombres, apellidos, alias, ficha, caracterización, dato anterior,
     * con foto, fallecida [fecha, causa]].
     * La caracterización usa los códigos de UsuarioHc::CAMPOS; 'cie10' y 'pais' se
     * resuelven con los catálogos si tienen filas.
     */
    private const FICHAS = [
        ['basica', 'CC', '920000001', ['Nubia', 'Estela'], ['Peña', '(DEMO)'], null, 'DEMO-120', [
            'fecha_nacimiento' => '1978-03-14', 'fecha_ingreso_sistema' => '2024-02-10',
            'calle_anios' => 6, 'calle_meses' => 3, 'calle_semanas' => 0,
            'escolaridad' => 'secundaria', 'sustancias' => ['alcohol', 'tabaco', 'basuco'],
            'red_apoyo' => 'si', 'nivel_apoyo' => 'apoyo_emocional', 'clasificacion' => 'habitante_de_calle',
            'sexo' => 'F', 'orientacion_sexual' => 'heterosexual', 'comuna' => '10', 'eps' => 'savia_salud',
            'listado_censal' => 'si', 'proteccion_infancia' => 'no', 'discapacidad' => ['psicosocial', 'fisica'],
            'cedula_fisica' => 'si', 'portabilidad' => 'no', 'codigo_900' => 'no', 'oxigeno_dependiente' => 'no',
            'autonomia' => 'autonomo', 'independencia' => 'independiente',
            'pais' => 'Colombia', 'cie10' => true,
        ]],
        // Mismo primer nombre y primer apellido que la anterior: para ver el aviso de parecidos.
        ['basica', 'CC', '920000002', ['Nubia'], ['Peña', '(DEMO)'], 'Nubi', null, [
            'fecha_nacimiento' => '1990-11-02', 'calle_anios' => 0, 'calle_meses' => 8,
            'escolaridad' => 'primaria', 'sustancias' => ['no_consume'], 'sexo' => 'F', 'comuna' => '3',
            'discapacidad' => ['ninguna'],
        ]],
        // Sin documento y sin caracterización.
        ['basica', 'SD', null, ['José', 'Ángel'], ['Zuluaga', '(DEMO)'], 'Chepe', null, []],
        ['estabilizacion', 'TI', '920000004', ['Camila'], ['Ñungo', '(DEMO)'], null, 'DEMO-204', [
            'fecha_nacimiento' => '2008-07-21', 'escolaridad' => 'bachiller', 'sexo' => 'F',
            'red_apoyo' => 'no', 'nivel_apoyo' => 'sin_red', 'clasificacion' => 'riesgo_calle',
        ]],
        ['estabilizacion', 'PPT', '920000005', ['Yeferson', 'David'], ['Rojas', '(DEMO)'], null, null, [
            'fecha_nacimiento' => '1995-05-30', 'calle_anios' => 1, 'sustancias' => ['marihuana', 'perico'],
            'sexo' => 'M', 'orientacion_sexual' => 'no_responde', 'eps' => 'sin_afiliacion',
            'pais' => 'Venezuela', 'autonomia' => 'heteronomo', 'independencia' => 'supervision',
        ]],
        ['basica', 'PAS', '920000006', ['Óscar'], ['Núñez', '(DEMO)'], null, null, [
            'fecha_nacimiento' => '1969-12-25', 'calle_anios' => 12, 'escolaridad' => 'tecnico',
            'sustancias' => ['alcohol'], 'sexo' => 'M', 'comuna' => '13', 'oxigeno_dependiente' => 'si',
            'independencia' => 'ayuda_parcial', 'cie10' => true,
        ]],
        ['estabilizacion', 'CE', '920000007', ['María', 'Fernanda'], ['Ibáñez', '(DEMO)'], 'Mafe', 'DEMO-307', [
            'fecha_nacimiento' => '1983-09-09', 'escolaridad' => 'profesional', 'sexo' => 'F',
            'orientacion_sexual' => 'bisexual', 'pais' => 'Ecuador',
        ]],
        // Se crea con un nombre y un documento equivocados y se corrige: queda la identidad anterior.
        // Buscar «wilson» o «920000081» la encuentra con la marca «coincide con un dato anterior».
        ['estabilizacion', 'CC', '920000008', ['Wilmer', 'Andrés'], ['Ospina', '(DEMO)'], null, null, [
            'fecha_nacimiento' => '1986-01-17', 'sexo' => 'M', 'clasificacion' => 'habitante_en_calle',
        ], ['Wilson', '920000081']],
        // La de la foto de muestra.
        ['basica', 'CC', '920000009', ['Rubiela'], ['Ñáñez', '(DEMO)'], null, null, [
            'fecha_nacimiento' => '1975-06-05', 'calle_anios' => 3, 'sexo' => 'F', 'escolaridad' => 'primaria',
        ], null, true],
        ['basica', 'RC', '920000010', ['Sofía'], ['Acevedo', '(DEMO)'], null, null, [
            'fecha_nacimiento' => '2014-04-12', 'sexo' => 'F',
        ]],
        // Fallecidas (v1.3): la primera con causa, escrita desde «Corregir»; la segunda sin causa, como
        // la deja un egreso por Fallecimiento (muestra «No informada»). El último dato: [fecha, causa].
        ['basica', 'CC', '920000011', ['Gloria'], ['Patiño', '(DEMO)'], null, null, [
            'fecha_nacimiento' => '1961-08-30', 'sexo' => 'F',
        ], null, null, ['2026-10-05', 'Paro cardiorrespiratorio']],
        ['estabilizacion', 'CC', '920000012', ['Hernando'], ['Quintero', '(DEMO)'], null, null, [
            'fecha_nacimiento' => '1957-02-19', 'sexo' => 'M',
        ], null, null, ['2026-09-18', null]],
    ];

    public function run(ContextoDependencia $contexto, FichasUsuariosHc $fichas, Auditor $auditor): void
    {
        // Datos inventados: nunca en producción (db:seed --force se salta la confirmación).
        if (app()->isProduction()) {
            $this->command?->error('Este seeder es solo para local: en producción no se corre.');

            return;
        }

        $dependencia = Dependencia::where('slug', 'inclusion-social')->first();
        $autor = User::where('es_superadmin', true)->orderBy('id')->first();

        if (! $dependencia || ! $autor) {
            $this->command?->error('Hace falta la dependencia «inclusion-social» y un superadministrador. No se creó nada.');

            return;
        }

        $contexto->establecer($dependencia);
        $componentes = collect(self::COMPONENTES)->map(fn (string $nombre, string $clave) => $this->componente($dependencia, $clave, $nombre));
        $conGd = function_exists('imagecreatetruecolor') && function_exists('imagejpeg');
        $creadas = 0;

        // Los servicios autorizan con Gate: se actúa como el superadministrador.
        Auth::setUser($autor);
        try {
            foreach (self::FICHAS as $fila) {
                [$clave, $tipo, $documento, $nombres, $apellidos, $alias, $numeroFicha, $carac, $antes, $foto, $fallecida] = array_pad($fila, 11, null);
                $contexto->establecerComponente($componentes[$clave]);

                if ($this->yaExiste($dependencia, array_filter([$documento, $antes[1] ?? null]), implode(' ', [...$nombres, ...$apellidos]))) {
                    continue;
                }

                $conFoto = ($foto ?? false) && $conGd;
                if (($foto ?? false) && ! $conGd) {
                    $this->command?->warn('Sin la extensión GD no se genera la foto de muestra.');
                }

                // Si el número de ficha ya lo usa otra ficha de la dependencia, se crea sin él.
                if ($numeroFicha !== null && UsuarioHc::withoutGlobalScopes()->where('dependencia_id', $dependencia->id)
                    ->where('ficha_normalizada', UsuarioHc::normalizarCodigo($numeroFicha))->exists()) {
                    $this->command?->warn("La ficha {$numeroFicha} ya la usa otra persona: se crea sin número de ficha.");
                    $numeroFicha = null;
                }

                $datos = [
                    'tipo_documento' => $tipo, 'numero_documento' => $documento, 'numero_ficha' => $numeroFicha,
                    'primer_nombre' => $nombres[0], 'segundo_nombre' => $nombres[1] ?? null,
                    'primer_apellido' => $apellidos[0], 'segundo_apellido' => $apellidos[1] ?? null, 'alias' => $alias,
                ];
                // Con identidad anterior, se crea con el nombre y el documento equivocados.
                $inicial = $antes === null ? $datos : [...$datos, 'primer_nombre' => $antes[0], 'numero_documento' => $antes[1]];

                // Una ficha entera o nada: si algo falla, la transacción la deshace y el archivo se borra.
                $fichas->protegiendoArchivos(fn () => DB::transaction(function () use ($fichas, $auditor, $dependencia, $componentes, $clave, $inicial, $datos, $antes, $carac, $conFoto, $autor, $fallecida) {
                    $ficha = new UsuarioHc($inicial + [
                        'dependencia_id' => $dependencia->id,
                        'tipo_documento_texto' => config("repositorio.usuarios_hc.tipos_documento.opciones.{$inicial['tipo_documento']}"),
                        'estado_vital' => UsuarioHc::VIVA,
                        'creado_por' => $autor->id,
                    ]);
                    $ficha->componente_registro_id = $componentes[$clave]->id;
                    $ficha->save();

                    if ($conFoto) {
                        $fichas->ponerFotoInicial($ficha, $this->silueta());
                    }
                    $auditor->registrar(AccionAuditoria::UsuarioHcCreado, $ficha, "Creó la ficha de {$ficha->nombre_completo}");

                    if ($antes !== null) {
                        $fichas->corregir($ficha, $datos, (int) $ficha->revision, 'Corrección de demostración: nombre y documento mal escritos.');
                    }
                    $this->caracterizar($fichas, $ficha, $carac);

                    if ($fallecida !== null) {
                        [$fecha, $causa] = $fallecida;
                        $revision = (int) $ficha->fresh()->revision;
                        if ($causa !== null) {
                            $fichas->corregir($ficha, ['estado_vital' => UsuarioHc::FALLECIDA, 'fecha_fallecimiento' => $fecha,
                                'causa_fallecimiento' => $causa], $revision, 'Certificado de defunción (demostración).');
                        } else {
                            $fichas->cambiarEstadoVital($ficha, UsuarioHc::FALLECIDA, Carbon::parse($fecha), 'Egreso por fallecimiento (demostración).');
                        }
                    }
                }));
                $creadas++;
            }
        } finally {
            Auth::guard()->forgetUser();
        }

        $this->command?->info("Listo: {$creadas} ficha(s) nuevas (las que ya estaban no se tocaron).");
        $this->command?->line('Entra con el selector de componente a «DEMO · Básica» o «DEMO · Estabilización» y abre Usuarios HC. Prueba:');
        $this->command?->line('  · buscar «demo120» (ficha con guion), «peña» y «pena» (tildes y ñ), «chepe» (alias), «wilson» o «920000081» (dato anterior);');
        $this->command?->line('  · «Nubia Peña» dos veces: el aviso de parecidos al crear; «José Ángel»: sin documento;');
        $this->command?->line('  · «Editar» en Rubiela (foto de muestra), la caracterización de la primera Nubia Peña (ficha DEMO-120, llena, con historial) y la de José Ángel (vacía).');
    }

    /**
     * ¿La ficha ya está? Por su documento (el de ahora o uno anterior) o, sin documento, por su
     * nombre completo (el de ahora o uno anterior): si alguien la corrigió a mano, no se duplica.
     * Con la dependencia explícita: en consola el scope no actúa.
     *
     * @param  list<string>  $documentos
     */
    private function yaExiste(Dependencia $dependencia, array $documentos, string $nombre): bool
    {
        $fichas = UsuarioHc::withoutGlobalScopes()->where('dependencia_id', $dependencia->id);
        [$campo, $valores] = $documentos !== []
            ? ['numero_documento', $documentos]
            : ['nombre_completo', [$nombre]];

        return (clone $fichas)->whereIn($campo, $valores)->exists()
            || IdentidadUsuarioHc::where('campo', $documentos !== [] ? IdentidadUsuarioHc::DOCUMENTO : IdentidadUsuarioHc::NOMBRE)
                ->whereIn('valor', $valores)
                ->whereIn('usuario_hc_id', (clone $fichas)->select('id'))
                ->exists();
    }

    /**
     * Los módulos no son fillable (DOC-25): van con forceFill. Se agrega el módulo, no se quita
     * ninguno. El nombre y «activo» solo se ponen al crearlo: si alguien lo desactivó, se respeta.
     */
    private function componente(Dependencia $dependencia, string $clave, string $nombre): Componente
    {
        $componente = Componente::withoutGlobalScopes()->firstOrNew(['dependencia_id' => $dependencia->id, 'slug' => "demo-{$clave}"]);
        if (! $componente->exists) {
            $componente->fill(['nombre' => $nombre, 'activo' => true]);
        }
        $componente->forceFill(['modulos' => array_values(array_unique([...($componente->modulos ?? []), 'usuarios_hc']))])->save();

        return $componente;
    }

    /** Llena la caracterización; la de DEMO-120 se corrige después, para dejar historial. */
    private function caracterizar(FichasUsuariosHc $fichas, UsuarioHc $ficha, array $carac): void
    {
        if ($carac === []) {
            return;
        }

        $datos = $this->conCatalogos($carac);
        $fichas->guardarCaracterizacion($ficha, $datos, (int) $ficha->fresh()->revision, null);

        if ($ficha->numero_ficha === 'DEMO-120') {
            $fichas->guardarCaracterizacion($ficha, ['escolaridad' => 'tecnico', 'nivel_apoyo' => 'apoyo_practico_limitado', 'calle_meses' => 5],
                (int) $ficha->fresh()->revision, 'Actualización de demostración: terminó un curso y cambió su red de apoyo.');
        }
    }

    /** Convierte 'pais' y 'cie10' en campos de catálogo, solo si la tabla tiene filas; si no, se omiten. */
    private function conCatalogos(array $carac): array
    {
        $pais = $carac['pais'] ?? null;
        $cie = $carac['cie10'] ?? false;
        unset($carac['pais'], $carac['cie10']);

        if ($pais !== null) {
            // Sin un país con ese nombre, el campo se omite: nada de poner otro país.
            $codigo = Pais::where('habilitado', 1)->where('nombre', $pais)->value('codigo');
            if ($codigo !== null) {
                $carac['nacionalidad'] = $codigo;
            }
        }

        if ($cie) {
            $codigos = Cie10::where('habilitado', 1)->orderBy('codigo')->limit(3)->pluck('codigo')->all();
            if ($codigos !== []) {
                $carac['diagnostico_psiquiatria'] = $codigos[0];
                $carac['otros_diagnosticos_psiquiatria'] = array_slice($codigos, 1, 1);
                $carac['diagnosticos_medicina_general'] = $codigos;
                $carac['diagnosticos_medicina_general_principal'] = $codigos[count($codigos) - 1];
            }
        }

        return $carac;
    }

    /** Una silueta de colores (cabeza y hombros) en JPEG. Nunca la foto de una persona. */
    private function silueta(): string
    {
        $img = imagecreatetruecolor(400, 500);
        imagefill($img, 0, 0, imagecolorallocate($img, 190, 210, 230));
        $cuerpo = imagecolorallocate($img, 70, 110, 160);
        imagefilledellipse($img, 200, 520, 340, 300, $cuerpo);
        imagefilledellipse($img, 200, 190, 170, 200, $cuerpo);
        imagestring($img, 5, 150, 20, 'FOTO DE MUESTRA', imagecolorallocate($img, 255, 255, 255));

        ob_start();
        imagejpeg($img, null, 85);

        return (string) ob_get_clean();
    }
}
