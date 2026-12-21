<?php

namespace App\Services;

use App\Enums\RolDependencia;
use App\Models\Aviso;
use App\Models\Dependencia;
use App\Models\User;
use App\Notifications\AvisoDelSistema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Manda avisos por la campana: a una dependencia (todos o ciertos roles) o
 * a todo el sistema. Los de cada versión salen de CHANGELOG.md.
 */
class Avisos
{
    /**
     * @param  list<string>|null  $roles  valores de RolDependencia; null = todos
     * @param  list<int>|null  $componentes  DOC-25: ids de componentes; null = todos (los de versión)
     */
    public function enviar(string $titulo, string $mensaje, ?Dependencia $dependencia = null, ?array $roles = null, ?User $autor = null, ?string $version = null, ?array $componentes = null): Aviso
    {
        $destinatarios = $this->destinatarios($dependencia, $roles, $componentes);

        // Uno de dependencia que no le llega a nadie no se guarda como «enviado».
        if ($dependencia !== null && $destinatarios->isEmpty()) {
            throw ValidationException::withMessages([
                'componentes' => 'Con lo que marcaste, el aviso no le llega a nadie. Revisa los componentes y los roles.',
            ]);
        }

        $aviso = Aviso::create([
            'dependencia_id' => $dependencia?->id,
            'titulo' => $titulo,
            'mensaje' => $mensaje,
            'version' => $version,
            'roles' => $roles ?: null,
            'destinatarios' => $destinatarios->count(),
            'enviado_por' => $autor?->id,
        ]);

        // Por tandas: con todo el sistema de destinatario no se cargan miles
        // de notificaciones de una sola vez en memoria.
        $destinatarios->chunk(200)->each(fn ($tanda) => Notification::send($tanda, new AvisoDelSistema($aviso)));

        return $aviso;
    }

    /**
     * El aviso de la versión desplegada, si CHANGELOG.md tiene su sección y
     * aún no se anunció. Devuelve null si no hay nada que decir.
     */
    public function anunciarVersion(string $version, string $changelog): ?Aviso
    {
        if (Str::contains($version, ['-dev', '-beta']) || Aviso::where('version', $version)->exists()) {
            return null;
        }

        $novedades = $this->seccionDe($version, $changelog);

        if ($novedades === null) {
            return null;
        }

        // Todo o nada: si el reparto falla a la mitad, no queda como «anunciada».
        return DB::transaction(fn () => $this->enviar("Documenta se actualizó a {$version}", $novedades, version: $version));
    }

    /** DOC-38: la primera sección «## vN.N» del CHANGELOG.md (la de «Sin publicar» se salta sola), o null. */
    public function versionDe(string $changelog): ?string
    {
        return preg_match('/^##[ \t]+(v\d+\.\d+)(?=\s|$)/m', $changelog, $m) ? $m[1] : null;
    }

    /**
     * La versión de pruebas: la propia si es mayor que la de producción; si no, la siguiente
     * a la de producción. Con «-beta.K». Null si no se puede leer la de producción.
     */
    public function versionDePruebas(string $changelog, string $deProduccion, int $k): ?string
    {
        $produccion = $this->versionDe($deProduccion);

        if ($produccion === null) {
            return null;
        }

        $propia = $this->versionDe($changelog);
        $numero = $propia !== null && $this->comparar($propia, $produccion) > 0
            ? $propia
            : preg_replace_callback('/^v(\d+)\.(\d+)$/', fn ($m) => "v{$m[1]}.".($m[2] + 1), $produccion);

        return "{$numero}-beta.{$k}";
    }

    /** La mayor versión anunciada (se compara como número, no como texto), o null si no hay. */
    public function ultimaAnunciada(): ?string
    {
        return Aviso::whereNotNull('version')->pluck('version')
            ->reduce(fn ($mayor, $v) => $mayor === null || $this->comparar($v, $mayor) > 0 ? $v : $mayor);
    }

    /** Cuántas viñetas hay en «Sin publicar» (los subtítulos no cuentan). */
    public function sinPublicar(string $changelog): int
    {
        if (! preg_match('/^##\s+Sin publicar[^\n]*\n(.*?)(?=^##\s|\z)/ms', $changelog, $m)) {
            return 0;
        }

        return preg_match_all('/^[ \t]*[-*•][ \t]+/mu', $m[1]);
    }

    /** v2.10 > v2.9. */
    public function comparar(string $a, string $b): int
    {
        return version_compare(ltrim($a, 'v'), ltrim($b, 'v'));
    }

    /**
     * El texto bajo «## v2.4» hasta el siguiente «## », en una línea:
     * las viñetas se unen con «·», que es como cabe en la campana.
     */
    public function seccionDe(string $version, string $changelog): ?string
    {
        // Seguido de espacio o fin de línea, no de \b: entre «v2.» y «4» hay
        // límite de palabra, y «v2.» se habría tomado por «v2.4».
        $patron = '/^##\s+'.preg_quote($version, '/').'(?=[ \t]|$)[^\n]*\n(.*?)(?=^##\s|\z)/ms';

        if (! preg_match($patron, $changelog, $coincidencia)) {
            return null;
        }

        $lineas = collect(preg_split('/\R/', $coincidencia[1]))
            // Sin marcas de formato. El guion de la viñeta se quita con /u: ltrim trabaja por byte y dañaba letras como «“».
            ->map(fn ($linea) => trim(preg_replace('/^[-*•]\s+/u', '', trim(str_replace(['**', '`'], '', $linea)))))
            ->filter();

        return $lineas->isEmpty() ? null : $lineas->join(' · ');
    }

    protected function destinatarios(?Dependencia $dependencia, ?array $roles, ?array $componentes = null)
    {
        if ($dependencia === null) {
            return User::where('activo', true)->get();
        }

        $usuarios = $dependencia->usuarios()->where('activo', true);

        // Sobre la relación y no dentro de when(): ahí llega la consulta suelta,
        // que no sabe de la tabla intermedia, y el filtro no hacía nada útil.
        if ($roles) {
            $usuarios->wherePivotIn('rol', $roles);
        }

        // DOC-25 (plan D10; P-04 respondida por Edwar el 2026-11-24): los
        // usuarios de esos componentes y Administración, que no tiene componente
        // y lo recibe como antes (los roles marcados se siguen respetando).
        if ($componentes) {
            $usuarios->where(fn ($q) => $q->whereIn('dependencia_usuario.componente_id', $componentes)
                ->orWhere('dependencia_usuario.rol', RolDependencia::Administracion->value));
        }

        return $usuarios->get();
    }
}
