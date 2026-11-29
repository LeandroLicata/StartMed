<?php

namespace Tests\Feature\Auth;

use App\Http\Controllers\Auth\LoginController;
use App\Models\Persona;
use App\Models\Personal;
use App\Models\Rol;
use App\Models\TipoDocumento;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    private function crearUsuario(array $atributos = [], ?string $rol = 'Gestor de quirófano'): Usuario
    {
        $tipoDocumento = TipoDocumento::create(['nombreTipoDocumento' => 'DNI']);

        $persona = Persona::create([
            'tipo_documento_id' => $tipoDocumento->idTipoDocumento,
            'documento' => '30000000',
            'apellidos' => 'Perez',
            'nombres' => 'Ana',
        ]);

        $personal = Personal::create(['idPersona' => $persona->idPersona]);

        if ($rol) {
            $personal->roles()->attach(
                Rol::create(['nombreRol' => $rol])->idRol,
                ['fechaHoraAsignacionRolPersonal' => now()],
            );
        }

        return Usuario::create(array_merge([
            'idPersonal' => $personal->idPersonal,
            'nombreUsuario' => 'aperez',
            'passwordUsuario' => 'secreto123',
        ], $atributos));
    }

    public function test_el_formulario_de_login_se_muestra(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Ingresar');
    }

    public function test_un_usuario_puede_iniciar_sesion(): void
    {
        $usuario = $this->crearUsuario();

        $this->post('/login', [
            'nombreUsuario' => 'aperez',
            'password' => 'secreto123',
        ])->assertRedirect(route('inicio'));

        $this->assertAuthenticatedAs($usuario);
    }

    public function test_cada_rol_aterriza_en_su_propio_panel(): void
    {
        $gestor = $this->crearUsuario();
        $this->assertSame('dashboard', $gestor->rutaInicial());

        $this->actingAs($gestor)->get('/')->assertRedirect(route('dashboard'));
    }

    public function test_un_usuario_sin_roles_ve_una_explicacion_en_vez_de_un_403(): void
    {
        $usuario = $this->crearUsuario(rol: null);

        $this->assertNull($usuario->rutaInicial());

        $this->actingAs($usuario)->get('/')
            ->assertOk()
            ->assertSee('Todavía no tenés un rol asignado');

        // Y las secciones con rol siguen cerradas.
        $this->actingAs($usuario)->get('/dashboard')->assertForbidden();
    }

    /**
     * El rol `Paciente` sigue en el catalogo pero ya nada lo lee: los pacientes
     * entran por el guard `paciente`. Un usuario del staff que solo tenga ese
     * rol no puede romper la entrada: `rutaInicial()` da null y `/` muestra
     * `sin-acceso` en el mismo pedido, sin redireccionar (un redirect a `/`
     * seria un bucle).
     */
    public function test_un_usuario_solo_con_el_rol_paciente_aterriza_en_sin_acceso_sin_error_ni_bucle(): void
    {
        $usuario = $this->crearUsuario(rol: 'Paciente');

        $this->assertNull($usuario->rutaInicial());

        $respuesta = $this->actingAs($usuario)->get('/');
        $respuesta->assertOk()->assertViewIs('sin-acceso')->assertSee('Todavía no tenés un rol asignado');
        $this->assertNull($respuesta->headers->get('Location'));

        // El login completo, siguiendo redirecciones: si hubiera bucle, el cliente de pruebas no termina.
        auth()->logout();
        $this->followingRedirects()
            ->post('/login', ['nombreUsuario' => 'aperez', 'password' => 'secreto123'])
            ->assertOk()
            ->assertViewIs('sin-acceso');

        // Las secciones con rol siguen cerradas.
        $this->get('/dashboard')->assertForbidden();
    }

    public function test_la_maqueta_vieja_del_portal_ya_no_existe(): void
    {
        $this->actingAs($this->crearUsuario(rol: 'Paciente'));

        $this->get('/mi-salud')->assertNotFound();
        $this->get('/mi-salud/resumen')->assertNotFound();
        $this->post('/mi-salud/accion/estudio')->assertNotFound();
    }

    public function test_la_contrasena_se_guarda_hasheada(): void
    {
        $usuario = $this->crearUsuario();

        $this->assertNotSame('secreto123', $usuario->passwordUsuario);
        $this->assertTrue(password_verify('secreto123', $usuario->passwordUsuario));
    }

    public function test_no_se_puede_iniciar_sesion_con_contrasena_incorrecta(): void
    {
        $this->crearUsuario();

        $this->post('/login', [
            'nombreUsuario' => 'aperez',
            'password' => 'incorrecta',
        ])->assertSessionHasErrors('nombreUsuario');

        $this->assertGuest();
    }

    public function test_un_usuario_dado_de_baja_no_puede_iniciar_sesion(): void
    {
        $this->crearUsuario(['fechaBajaUsuario' => now()]);

        $this->post('/login', [
            'nombreUsuario' => 'aperez',
            'password' => 'secreto123',
        ])->assertSessionHasErrors('nombreUsuario');

        $this->assertGuest();
    }

    public function test_el_dashboard_requiere_autenticacion(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'));
    }

    public function test_un_usuario_autenticado_ve_el_dashboard(): void
    {
        $this->actingAs($this->crearUsuario())
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('aperez');
    }

    public function test_un_usuario_puede_cerrar_sesion(): void
    {
        $this->actingAs($this->crearUsuario())
            ->post('/logout')
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    /**
     * El caso de una demo o del wifi del hospital: mucha gente sale por la
     * misma IP. Con `throttle:6,1` el septimo login del minuto daba 429.
     */
    public function test_muchos_logins_correctos_desde_la_misma_ip_no_se_bloquean(): void
    {
        $usuario = $this->crearUsuario();

        for ($i = 0; $i < 20; $i++) {
            $this->post('/login', ['nombreUsuario' => 'aperez', 'password' => 'secreto123'])
                ->assertRedirect(route('inicio'));
            $this->assertAuthenticatedAs($usuario);
            $this->post('/logout');
        }
    }

    public function test_demasiadas_contrasenas_incorrectas_bloquean_ese_usuario_un_minuto(): void
    {
        // Sin congelar, el mensaje dice 59 o 60 segundos segun lo que tarde el test.
        $this->freezeTime();
        $this->crearUsuario();

        for ($i = 0; $i < LoginController::INTENTOS_FALLIDOS; $i++) {
            $this->post('/login', ['nombreUsuario' => 'aperez', 'password' => 'incorrecta']);
        }

        // Ni con la contrasena correcta, mientras dura la espera.
        $this->post('/login', ['nombreUsuario' => 'aperez', 'password' => 'secreto123'])
            ->assertSessionHasErrors(['nombreUsuario' => 'Demasiados intentos fallidos. Probá de nuevo en 60 segundos.']);
        $this->assertGuest();

        $this->travel(61)->seconds();

        $this->post('/login', ['nombreUsuario' => 'aperez', 'password' => 'secreto123'])
            ->assertRedirect(route('inicio'));
    }

    public function test_un_login_correcto_pone_en_cero_los_intentos_fallidos(): void
    {
        $usuario = $this->crearUsuario();

        for ($i = 0; $i < LoginController::INTENTOS_FALLIDOS - 1; $i++) {
            $this->post('/login', ['nombreUsuario' => 'aperez', 'password' => 'incorrecta']);
        }
        $this->post('/login', ['nombreUsuario' => 'aperez', 'password' => 'secreto123']);
        $this->post('/logout');

        // Si no se hubiera limpiado, este fallo seria el que bloquea.
        $this->post('/login', ['nombreUsuario' => 'aperez', 'password' => 'incorrecta']);
        $this->post('/login', ['nombreUsuario' => 'aperez', 'password' => 'secreto123'])
            ->assertRedirect(route('inicio'));
        $this->assertAuthenticatedAs($usuario);
    }

    public function test_el_bloqueo_de_un_usuario_no_afecta_a_otro_desde_la_misma_ip(): void
    {
        $this->crearUsuario();

        for ($i = 0; $i < LoginController::INTENTOS_FALLIDOS; $i++) {
            $this->post('/login', ['nombreUsuario' => 'otro', 'password' => 'incorrecta']);
        }

        $this->post('/login', ['nombreUsuario' => 'aperez', 'password' => 'secreto123'])
            ->assertRedirect(route('inicio'));
    }
}
