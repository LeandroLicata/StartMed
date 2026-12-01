<?php

namespace Tests\Feature;

use App\Http\Controllers\Portal\AccesoController;
use App\Models\Persona;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_raiz_muestra_el_home_con_acceso_a_ambos_portales(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Portal del paciente')
            ->assertSee('Portal del personal')
            ->assertSee(route('portal.ingresar'), false)
            ->assertSee(route('login'), false);
    }

    /**
     * En un navegador la raiz no ve la sesion del paciente (SesionPorArea la
     * guarda en la cookie del portal). Lo que lo lleva a su portal es el boton
     * del home: /portal/ingresar redirige a quien ya entro.
     */
    public function test_un_paciente_con_sesion_llega_a_su_portal_desde_el_home(): void
    {
        $this->seed();
        $this->seed(DemoSeeder::class);

        $maria = Persona::where('documento', AccesoController::DOCUMENTO_DEMO)->firstOrFail();

        $this->actingAs($maria, 'paciente')
            ->get('/')
            ->assertOk()
            ->assertSee(route('portal.ingresar'), false);

        $this->get(route('portal.ingresar'))
            ->assertRedirect(route('portal.inicio'));
    }
}
