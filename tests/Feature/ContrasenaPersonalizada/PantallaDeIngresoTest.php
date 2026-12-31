<?php

namespace Tests\Feature\ContrasenaPersonalizada;

use Tests\TestCase;

/** DOC-35, PWD-09: CA-18. */
class PantallaDeIngresoTest extends TestCase
{
    public function test_doc35_ca18_la_pantalla_de_ingreso_dice_a_quien_pedir_ayuda(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertSee('¿Es tu primera vez o no recuerdas tu contraseña? Pídele a tu coordinación que te ayude a ponerla.');
    }
}
