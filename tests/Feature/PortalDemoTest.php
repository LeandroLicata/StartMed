<?php

namespace Tests\Feature;

use App\Http\Controllers\Portal\AccesoController;
use App\Models\Persona;
use App\Models\Usuario;
use App\Support\UsuariosDemo;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalDemoTest extends TestCase
{
    use RefreshDatabase;

    private function sembrarDemo(): void
    {
        $this->seed();
        $this->seed(DemoSeeder::class);
    }

    public function test_la_puerta_del_portal_ofrece_los_pacientes_demo(): void
    {
        $this->sembrarDemo();

        $respuesta = $this->get(route('portal.ingresar'))->assertOk()->assertSee('Pacientes de demostración');

        foreach (config('demo.pacientes') as $documento) {
            $respuesta->assertSee($documento);
        }

        $respuesta->assertSee('García, María', false);
    }

    public function test_sin_pacientes_demo_o_con_el_interruptor_apagado_no_aparece(): void
    {
        $this->seed();
        $this->get(route('portal.ingresar'))->assertOk()->assertDontSee('Pacientes de demostración');

        $this->seed(DemoSeeder::class);
        config(['demo.mostrar_en_login' => false]);
        $this->get(route('portal.ingresar'))->assertOk()->assertDontSee('Pacientes de demostración');
    }

    public function test_el_seeder_les_pone_el_email_del_dominio_reservado(): void
    {
        $this->sembrarDemo();

        foreach (config('demo.pacientes') as $documento) {
            $email = Persona::where('documento', $documento)->value('contacto_email_direccion');
            $this->assertStringEndsWith('@example.com', $email, $documento);
        }
    }

    public function test_entrar_como_paciente_demo_abre_su_portal_sin_correo(): void
    {
        $this->sembrarDemo();

        $this->post(route('portal.entrar-demo', AccesoController::DOCUMENTO_DEMO))
            ->assertRedirect(route('portal.inicio'));

        $maria = Persona::where('documento', AccesoController::DOCUMENTO_DEMO)->first();
        $this->assertAuthenticatedAs($maria, 'paciente');
        $this->assertGuest('web');

        $this->get(route('portal.inicio'))->assertOk();
    }

    public function test_entrar_es_solo_por_post(): void
    {
        $this->sembrarDemo();

        $this->get('/portal/entrar-demo/'.AccesoController::DOCUMENTO_DEMO)->assertMethodNotAllowed();
        $this->assertGuest('paciente');
    }

    public function test_un_dni_fuera_de_la_lista_da_404_aunque_exista(): void
    {
        $this->sembrarDemo();

        // Ana Rodríguez es paciente del seeder, pero no está en la lista demo.
        $this->post(route('portal.entrar-demo', '35678211'))->assertNotFound();
        $this->assertGuest('paciente');
    }

    /**
     * Si alguien agrega a la lista el DNI de un paciente real, su email no es
     * del dominio reservado y la entrada no lo deja pasar.
     */
    public function test_un_paciente_de_la_lista_con_email_real_no_entra(): void
    {
        $this->sembrarDemo();
        Persona::where('documento', '14320876')->update(['contacto_email_direccion' => 'luis@gmail.com']);

        $this->post(route('portal.entrar-demo', '14320876'))->assertNotFound();
        $this->assertGuest('paciente');
        $this->assertNotContains('14320876', UsuariosDemo::pacientesParaPortal()->pluck('documento'));
    }

    public function test_un_paciente_demo_dado_de_baja_no_entra(): void
    {
        $this->sembrarDemo();
        Persona::where('documento', '20114523')->update(['fechaHoraBajaPersona' => now()]);

        $this->post(route('portal.entrar-demo', '20114523'))->assertNotFound();
    }

    public function test_con_el_interruptor_apagado_la_entrada_da_404(): void
    {
        $this->sembrarDemo();
        config(['demo.mostrar_en_login' => false]);

        $this->post(route('portal.entrar-demo', AccesoController::DOCUMENTO_DEMO))->assertNotFound();
    }

    public function test_el_login_del_staff_lleva_al_portal_demo(): void
    {
        $this->sembrarDemo();

        $this->get('/login')->assertOk()->assertSee(route('portal.ingresar', ['demo' => 1]), false);
    }

    public function test_reiniciar_la_demo_pide_confirmacion_y_si_no_se_da_no_toca_nada(): void
    {
        $this->seed();

        $this->artisan('demo:reiniciar')
            ->expectsConfirmation('¿Es una base de datos ficticios y querés seguir?', 'no')
            ->assertFailed();

        $this->assertTrue(Usuario::where('nombreUsuario', 'admin')->exists());
        $this->assertFalse(Usuario::where('nombreUsuario', 'gonzalez')->exists());
    }
}
