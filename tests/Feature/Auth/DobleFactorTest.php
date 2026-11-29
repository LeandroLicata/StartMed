<?php

namespace Tests\Feature\Auth;

use App\Http\Controllers\Auth\DobleFactorController;
use App\Models\Persona;
use App\Models\Personal;
use App\Models\Rol;
use App\Models\TipoDocumento;
use App\Models\Usuario;
use App\Support\Auditor;
use App\Support\DobleFactor;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class DobleFactorTest extends TestCase
{
    use RefreshDatabase;

    private const SECRETO = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    private function crearUsuario(?string $secreto = self::SECRETO, bool $confirmado = true): Usuario
    {
        $tipoDocumento = TipoDocumento::firstOrCreate(['nombreTipoDocumento' => 'DNI']);

        $persona = Persona::create([
            'tipo_documento_id' => $tipoDocumento->idTipoDocumento,
            'documento' => (string) random_int(20000000, 49999999),
            'apellidos' => 'Perez',
            'nombres' => 'Ana',
        ]);

        $personal = Personal::create(['idPersona' => $persona->idPersona]);
        $personal->roles()->attach(
            Rol::firstOrCreate(['nombreRol' => 'Gestor de quirófano'])->idRol,
            ['fechaHoraAsignacionRolPersonal' => now()],
        );

        $usuario = Usuario::create([
            'idPersonal' => $personal->idPersonal,
            'nombreUsuario' => 'aperez',
            'passwordUsuario' => 'secreto123',
        ]);

        if ($secreto) {
            $usuario->forceFill([
                'secretoDobleFactorUsuario' => $secreto,
                'fechaConfirmacionDobleFactorUsuario' => $confirmado ? now() : null,
            ])->save();
        }

        return $usuario;
    }

    private function codigo(string $secreto = self::SECRETO): string
    {
        return (new Google2FA)->getCurrentOtp($secreto);
    }

    private function ponerContrasena(): void
    {
        $this->post('/login', ['nombreUsuario' => 'aperez', 'password' => 'secreto123']);
    }

    public function test_sin_segundo_factor_entra_directo_como_antes(): void
    {
        $usuario = $this->crearUsuario(secreto: null);

        $this->post('/login', ['nombreUsuario' => 'aperez', 'password' => 'secreto123'])
            ->assertRedirect(route('inicio'));

        $this->assertAuthenticatedAs($usuario);
    }

    public function test_un_secreto_sin_confirmar_no_pide_codigo(): void
    {
        $usuario = $this->crearUsuario(confirmado: false);

        $this->post('/login', ['nombreUsuario' => 'aperez', 'password' => 'secreto123'])
            ->assertRedirect(route('inicio'));

        $this->assertAuthenticatedAs($usuario);
    }

    public function test_con_segundo_factor_la_contrasena_sola_no_abre_la_sesion(): void
    {
        $this->crearUsuario();

        $this->post('/login', ['nombreUsuario' => 'aperez', 'password' => 'secreto123'])
            ->assertRedirect(route('login.doble-factor'));

        $this->assertGuest();
        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->get(route('login.doble-factor'))->assertOk()->assertSee('Código de verificación');
    }

    public function test_con_la_contrasena_incorrecta_no_llega_al_segundo_paso(): void
    {
        $this->crearUsuario();

        $this->post('/login', ['nombreUsuario' => 'aperez', 'password' => 'otra'])
            ->assertSessionHasErrors('nombreUsuario');

        $this->assertFalse(session()->has(DobleFactorController::SESION));
        $this->get(route('login.doble-factor'))->assertRedirect(route('login'));
    }

    public function test_el_codigo_correcto_abre_la_sesion_y_lleva_al_panel(): void
    {
        $usuario = $this->crearUsuario();
        $this->ponerContrasena();

        $this->post(route('login.doble-factor'), ['codigo' => $this->codigo()])
            ->assertRedirect(route('inicio'));

        $this->assertAuthenticatedAs($usuario);
        $this->assertFalse(session()->has(DobleFactorController::SESION));
    }

    public function test_acepta_el_codigo_con_espacio_como_lo_muestra_la_app(): void
    {
        $usuario = $this->crearUsuario();
        $this->ponerContrasena();

        $codigo = $this->codigo();
        $this->post(route('login.doble-factor'), ['codigo' => substr($codigo, 0, 3).' '.substr($codigo, 3)]);

        $this->assertAuthenticatedAs($usuario);
    }

    public function test_un_codigo_incorrecto_no_abre_la_sesion(): void
    {
        $this->crearUsuario();
        $this->ponerContrasena();

        $incorrecto = $this->codigo() === '000000' ? '111111' : '000000';

        $this->post(route('login.doble-factor'), ['codigo' => $incorrecto])
            ->assertSessionHasErrors('codigo');

        $this->assertGuest();
    }

    public function test_un_codigo_ya_usado_no_vuelve_a_servir(): void
    {
        $usuario = $this->crearUsuario();
        $codigo = $this->codigo();

        $this->ponerContrasena();
        $this->post(route('login.doble-factor'), ['codigo' => $codigo]);
        $this->assertAuthenticatedAs($usuario);

        $this->post('/logout');
        $this->ponerContrasena();

        $this->post(route('login.doble-factor'), ['codigo' => $codigo])
            ->assertSessionHasErrors('codigo');
        $this->assertGuest();
    }

    public function test_sin_contrasena_previa_no_se_puede_mandar_un_codigo(): void
    {
        $this->crearUsuario();

        $this->post(route('login.doble-factor'), ['codigo' => $this->codigo()])
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_el_paso_pendiente_vence(): void
    {
        $this->crearUsuario();
        $this->ponerContrasena();

        $this->travel(config('doble_factor.minutos_pendiente') + 1)->minutes();

        $this->post(route('login.doble-factor'), ['codigo' => $this->codigo()])
            ->assertRedirect(route('login'))
            ->assertSessionHas('aviso');

        $this->assertGuest();
        $this->assertFalse(session()->has(DobleFactorController::SESION));
    }

    public function test_si_lo_dan_de_baja_entre_los_dos_pasos_no_entra(): void
    {
        $usuario = $this->crearUsuario();
        $this->ponerContrasena();

        $usuario->update(['fechaBajaUsuario' => now()]);

        $this->post(route('login.doble-factor'), ['codigo' => $this->codigo()])
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_demasiados_codigos_incorrectos_bloquean_al_usuario(): void
    {
        $this->crearUsuario();
        $this->ponerContrasena();

        $incorrecto = $this->codigo() === '000000' ? '111111' : '000000';

        for ($i = 0; $i < config('doble_factor.intentos'); $i++) {
            $this->post(route('login.doble-factor'), ['codigo' => $incorrecto]);
        }

        // Ni siquiera el codigo correcto entra mientras dura el bloqueo.
        $this->post(route('login.doble-factor'), ['codigo' => $this->codigo()])
            ->assertRedirect(route('login'))
            ->assertSessionHas('aviso');

        $this->assertGuest();
    }

    public function test_una_cuenta_demo_acepta_el_mismo_codigo_dos_veces_y_no_se_bloquea(): void
    {
        $usuario = $this->crearUsuario(secreto: config('doble_factor.secreto_demo'));
        $this->assertTrue(DobleFactor::esCuentaDemo($usuario));

        $incorrecto = $this->codigo($usuario->secretoDobleFactorUsuario) === '000000' ? '111111' : '000000';
        $this->ponerContrasena();
        for ($i = 0; $i < config('doble_factor.intentos') + 2; $i++) {
            $this->post(route('login.doble-factor'), ['codigo' => $incorrecto]);
        }

        // Dos personas del publico con el mismo codigo en la misma ventana.
        $codigo = $this->codigo(config('doble_factor.secreto_demo'));

        $this->post(route('login.doble-factor'), ['codigo' => $codigo]);
        $this->assertAuthenticatedAs($usuario);

        $this->post('/logout');
        $this->ponerContrasena();
        $this->post(route('login.doble-factor'), ['codigo' => $codigo]);
        $this->assertAuthenticatedAs($usuario);
    }

    public function test_el_secreto_se_guarda_cifrado_y_no_se_serializa(): void
    {
        $usuario = $this->crearUsuario();

        $crudo = $usuario->fresh()->getRawOriginal('secretoDobleFactorUsuario');

        $this->assertNotSame(self::SECRETO, $crudo);
        $this->assertStringNotContainsString(self::SECRETO, $crudo);
        $this->assertSame(self::SECRETO, $usuario->fresh()->secretoDobleFactorUsuario);
        $this->assertArrayNotHasKey('secretoDobleFactorUsuario', $usuario->toArray());
    }

    public function test_el_secreto_no_entra_en_la_auditoria(): void
    {
        $usuario = $this->crearUsuario();
        $antes = Auditor::foto($usuario);

        $usuario->forceFill(['secretoDobleFactorUsuario' => DobleFactor::generarSecreto()])->save();

        $this->assertArrayNotHasKey('secretoDobleFactorUsuario', Auditor::diferencia($usuario, $antes));
    }

    public function test_el_seeder_demo_da_el_secreto_publico_a_las_cuentas_demo_y_no_a_la_real(): void
    {
        $this->seed();
        $this->seed(DemoSeeder::class);

        foreach (['admin', 'gonzalez', 'perez', 'lopez', 'ramos'] as $nombre) {
            $usuario = Usuario::where('nombreUsuario', $nombre)->firstOrFail();
            $this->assertTrue($usuario->tieneDobleFactor(), $nombre);
            $this->assertTrue(DobleFactor::esCuentaDemo($usuario), $nombre);
        }

        $panel = Usuario::where('nombreUsuario', 'like', '%@gmail.com')->firstOrFail();
        $this->assertFalse($panel->tieneDobleFactor());
    }
}
