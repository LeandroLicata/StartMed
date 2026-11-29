<?php

namespace Tests\Feature\Auth;

use App\Models\Usuario;
use App\Support\UsuariosDemo;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class UsuariosDemoLoginTest extends TestCase
{
    use RefreshDatabase;

    private function sembrarDemo(): void
    {
        $this->seed();
        $this->seed(DemoSeeder::class);
    }

    public function test_con_la_demo_sembrada_el_login_ofrece_las_cuentas_y_el_qr(): void
    {
        $this->sembrarDemo();

        $respuesta = $this->get('/login')->assertOk();

        $respuesta->assertSee('Usuarios de demostración')
            ->assertSee('<svg', false)
            ->assertSee(UsuariosDemo::secretoLegible());

        foreach (config('demo.usuarios') as $usuario => $clave) {
            $respuesta->assertSee($usuario)->assertSee($clave);
        }

        // El rol sale de la base.
        $respuesta->assertSee('Gestor de quirófano')->assertSee('Anestesista');
    }

    /**
     * Una instalacion real: `admin` existe (DatabaseSeeder corre en todos los
     * entornos) pero sin el secreto demo. Su contrasena no puede aparecer.
     */
    public function test_sin_cuentas_demo_no_aparece_nada_aunque_el_interruptor_este_prendido(): void
    {
        $this->seed();
        $this->assertTrue(config('demo.mostrar_en_login'));

        $this->get('/login')
            ->assertOk()
            ->assertDontSee('Usuarios de demostración')
            ->assertDontSee('admin1234');
    }

    public function test_una_cuenta_configurada_sin_el_secreto_demo_no_se_publica(): void
    {
        $this->sembrarDemo();

        // Alguien le cambio el segundo factor al admin: ya no es una cuenta demo.
        Usuario::where('nombreUsuario', 'admin')->firstOrFail()->forceFill([
            'secretoDobleFactorUsuario' => 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP',
        ])->save();

        $this->get('/login')
            ->assertOk()
            ->assertSee('gonzalez')
            ->assertDontSee('admin1234');
    }

    public function test_una_cuenta_demo_dada_de_baja_no_se_ofrece(): void
    {
        $this->sembrarDemo();
        Usuario::where('nombreUsuario', 'perez')->update(['fechaBajaUsuario' => now()]);

        $nombres = UsuariosDemo::paraLogin()->pluck('usuario');

        $this->assertNotContains('perez', $nombres);
        $this->assertContains('gonzalez', $nombres);
    }

    public function test_el_interruptor_apagado_lo_oculta(): void
    {
        $this->sembrarDemo();
        config(['demo.mostrar_en_login' => false]);

        $this->get('/login')->assertOk()->assertDontSee('Usuarios de demostración');
    }

    /**
     * Si alguien cambia una contrasena en DemoSeeder y no en la config, el
     * login ofreceria una que no anda.
     */
    public function test_las_contrasenas_de_la_config_son_las_que_siembra_la_demo(): void
    {
        $this->sembrarDemo();

        foreach (config('demo.usuarios') as $nombre => $clave) {
            $usuario = Usuario::where('nombreUsuario', $nombre)->firstOrFail();
            $this->assertTrue(Hash::check($clave, $usuario->passwordUsuario), $nombre);
        }
    }

    public function test_entrar_desde_el_panel_pasa_por_la_contrasena_y_el_codigo(): void
    {
        $this->sembrarDemo();

        $this->post('/login', ['nombreUsuario' => 'gonzalez', 'password' => 'demo1234'])
            ->assertRedirect(route('login.doble-factor'));
        $this->assertGuest();

        // La pantalla del codigo vuelve a ofrecer el QR a quien no lo escaneo.
        $this->get(route('login.doble-factor'))
            ->assertOk()
            ->assertSee('Es una cuenta demo')
            ->assertSee('<svg', false);

        $this->post(route('login.doble-factor'), [
            'codigo' => (new Google2FA)->getCurrentOtp(config('doble_factor.secreto_demo')),
        ])->assertRedirect(route('inicio'));

        $this->assertAuthenticatedAs(Usuario::where('nombreUsuario', 'gonzalez')->first());
    }

    public function test_la_pantalla_del_codigo_no_muestra_el_qr_demo_a_una_cuenta_real(): void
    {
        $this->sembrarDemo();

        $usuario = Usuario::where('nombreUsuario', 'perez')->firstOrFail();
        $usuario->forceFill(['secretoDobleFactorUsuario' => 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'])->save();

        $this->post('/login', ['nombreUsuario' => 'perez', 'password' => 'demo1234']);

        $this->get(route('login.doble-factor'))
            ->assertOk()
            ->assertDontSee('Es una cuenta demo')
            ->assertDontSee(UsuariosDemo::secretoLegible());
    }
}
