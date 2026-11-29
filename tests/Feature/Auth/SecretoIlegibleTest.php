<?php

namespace Tests\Feature\Auth;

use App\Models\Persona;
use App\Models\Personal;
use App\Models\Rol;
use App\Models\Usuario;
use App\Support\DobleFactor;
use App\Support\UsuariosDemo;
use Database\Seeders\DemoSeeder;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * Un secreto cifrado con otra APP_KEY: lo que pasa si la demo se siembra
 * desde una notebook contra la base del servidor sin la APP_KEY del servidor.
 * Tiene que fallar cerrado (nadie entra sin codigo) y sin romper pantallas.
 */
class SecretoIlegibleTest extends TestCase
{
    use RefreshDatabase;

    private function cifrarConOtraClave(Usuario $usuario, string $secreto): void
    {
        $otra = new Encrypter(Encrypter::generateKey('AES-256-CBC'), 'AES-256-CBC');

        DB::table('Usuario')->where('idUsuario', $usuario->idUsuario)->update([
            'secretoDobleFactorUsuario' => $otra->encryptString($secreto),
            'codigosRecuperacionDobleFactorUsuario' => $otra->encryptString(json_encode(['x'])),
            'fechaConfirmacionDobleFactorUsuario' => now(),
        ]);
    }

    private function sembrarConGonzalezIlegible(): Usuario
    {
        $this->seed();
        $this->seed(DemoSeeder::class);

        $gonzalez = Usuario::where('nombreUsuario', 'gonzalez')->firstOrFail();
        $this->cifrarConOtraClave($gonzalez, config('doble_factor.secreto_demo'));

        return $gonzalez->fresh();
    }

    public function test_la_pantalla_de_login_no_se_rompe_y_omite_esa_cuenta(): void
    {
        Log::spy();
        $this->sembrarConGonzalezIlegible();

        $this->get('/login')
            ->assertOk()
            ->assertSee('Usuarios de demostración')
            ->assertSee('perez');

        $this->assertNotContains('gonzalez', UsuariosDemo::paraLogin()->pluck('usuario'));
        Log::shouldHaveReceived('error')->withArgs(fn ($mensaje, $contexto) => str_contains($mensaje, 'APP_KEY')
            && ! str_contains(json_encode($contexto), config('doble_factor.secreto_demo')));
    }

    public function test_falla_cerrado_sigue_pidiendo_codigo_y_ninguno_entra(): void
    {
        $gonzalez = $this->sembrarConGonzalezIlegible();

        $this->assertTrue($gonzalez->tieneDobleFactor());
        $this->assertNull(DobleFactor::secreto($gonzalez));

        $this->post('/login', ['nombreUsuario' => 'gonzalez', 'password' => 'demo1234'])
            ->assertRedirect(route('login.doble-factor'));

        $this->get(route('login.doble-factor'))->assertOk();

        // Ni el codigo del secreto demo (que es el que tenia cifrado) entra.
        $this->post(route('login.doble-factor'), [
            'codigo' => (new Google2FA)->getCurrentOtp(config('doble_factor.secreto_demo')),
        ])->assertSessionHasErrors('codigo');

        $this->assertGuest();
    }

    public function test_el_admin_ve_la_edicion_y_puede_restablecerlo(): void
    {
        $gonzalez = $this->sembrarConGonzalezIlegible();
        $admin = $this->crearAdmin();

        $this->actingAs($admin)
            ->get(route('admin.usuarios.edit', $gonzalez))
            ->assertOk()
            ->assertSee('Restablecer');

        $this->delete(route('admin.usuarios.doble-factor', $gonzalez))->assertSessionHas('exito');

        $this->assertFalse($gonzalez->fresh()->tieneSecretoDobleFactor());
    }

    public function test_la_pantalla_seguridad_del_propio_usuario_no_se_rompe(): void
    {
        $gonzalez = $this->sembrarConGonzalezIlegible();

        $this->actingAs($gonzalez)->get(route('seguridad'))->assertOk();
    }

    /**
     * Un admin propio, sin el secreto demo: el `admin` sembrado lo tiene y
     * no puede restablecer cuentas demo... pero gonzalez ya no lo es.
     */
    private function crearAdmin(): Usuario
    {
        $persona = Persona::create([
            'tipo_documento_id' => DB::table('TipoDocumento')->where('nombreTipoDocumento', 'DNI')->value('idTipoDocumento'),
            'documento' => '39999999',
            'apellidos' => 'Admin',
            'nombres' => 'Otro',
        ]);
        $personal = Personal::create(['idPersona' => $persona->idPersona]);
        $personal->roles()->attach(
            Rol::where('nombreRol', 'Administrador')->value('idRol'),
            ['fechaHoraAsignacionRolPersonal' => now()],
        );

        return Usuario::create([
            'idPersonal' => $personal->idPersonal,
            'nombreUsuario' => 'admin2',
            'passwordUsuario' => 'secreto123',
        ]);
    }
}
