<?php

namespace Tests;

use App\Models\User;
use Illuminate\Testing\TestResponse;

/** Las solicitudes de una tabla de Livewire por la ruta real, con sus middlewares (Livewire::test no los pasa). */
trait SolicitudesDeLivewire
{
    /** Abre la página de verdad y devuelve el estado que el navegador reenvía en cada clic. */
    private function estadoDeLaPagina(User $usuario, string $url, string $componente): string
    {
        $html = $this->actingAs($usuario)->get($url)->assertOk()->getContent();
        preg_match('/wire:snapshot="([^"]*'.preg_quote($componente, '/').'[^"]*)"/', $html, $estado);
        $this->assertNotEmpty($estado, 'La página no trae el componente.');

        return html_entity_decode($estado[1], ENT_QUOTES);
    }

    /**
     * La solicitud siguiente: una búsqueda en la tabla. La persona se vuelve a leer, como en
     * cada solicitud: sin eso decidiría una relación memorizada.
     */
    private function actualizarTabla(User $usuario, string $estado, string $busqueda): TestResponse
    {
        // Livewire recuerda la ruta entre solicitudes del mismo proceso y no repetiría los middlewares persistentes.
        app('livewire')->flushState();

        return $this->actingAs($usuario->fresh())
            ->withHeaders(['X-Livewire' => 'true'])
            ->postJson(app('livewire')->getUpdateUri(), [
                'components' => [['snapshot' => $estado, 'calls' => [], 'updates' => ['tableSearch' => $busqueda]]],
            ]);
    }
}
