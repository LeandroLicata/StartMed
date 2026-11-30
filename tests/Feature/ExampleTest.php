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
            ->assertSee('Portal de empleados')
            ->assertSee(route('portal.ingresar'), false)
            ->assertSee(route('login'), false);
    }

    public function test_la_raiz_redirige_al_portal_si_el_paciente_ya_esta_autenticado(): void
    {
        $this->seed();
        $this->seed(DemoSeeder::class);

        $maria = Persona::where('documento', AccesoController::DOCUMENTO_DEMO)->firstOrFail();

        $this->actingAs($maria, 'paciente')
            ->get('/')
            ->assertRedirect(route('portal.inicio'));
    }
}
