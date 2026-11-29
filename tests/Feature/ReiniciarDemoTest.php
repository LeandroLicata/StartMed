<?php

namespace Tests\Feature;

use App\Models\Usuario;
use App\Support\UsuariosDemo;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

/**
 * Clase aparte con DatabaseMigrations y no RefreshDatabase: el comando corre
 * migrate:fresh, que no puede ejecutarse dentro de la transaccion con la que
 * RefreshDatabase envuelve cada test.
 */
class ReiniciarDemoTest extends TestCase
{
    use DatabaseMigrations;

    public function test_reiniciar_la_demo_borra_y_siembra_las_cuentas_demo(): void
    {
        $this->seed();
        Usuario::where('nombreUsuario', 'admin')->update(['fechaBajaUsuario' => now()]);

        $this->artisan('demo:reiniciar', ['--force' => true])->assertSuccessful();

        // La base se recreo: el admin vuelve activo y la demo esta sembrada.
        $this->assertNull(Usuario::where('nombreUsuario', 'admin')->value('fechaBajaUsuario'));
        $this->assertNotEmpty(UsuariosDemo::paraLogin());
        $this->assertCount(count(config('demo.pacientes')), UsuariosDemo::pacientesParaPortal());
    }
}
