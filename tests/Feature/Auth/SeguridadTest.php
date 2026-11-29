<?php

namespace Tests\Feature\Auth;

use App\Http\Controllers\SeguridadController;
use App\Models\Auditoria;
use App\Models\Persona;
use App\Models\Personal;
use App\Models\Rol;
use App\Models\TipoDocumento;
use App\Models\Usuario;
use App\Support\Auditor;
use App\Support\DobleFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class SeguridadTest extends TestCase
{
    use RefreshDatabase;

    private function crearUsuario(): Usuario
    {
        $tipoDocumento = TipoDocumento::firstOrCreate(['nombreTipoDocumento' => 'DNI']);

        $persona = Persona::create([
            'tipo_documento_id' => $tipoDocumento->idTipoDocumento,
            'documento' => '30000001',
            'apellidos' => 'Perez',
            'nombres' => 'Ana',
        ]);

        $personal = Personal::create(['idPersona' => $persona->idPersona]);
        $personal->roles()->attach(
            Rol::firstOrCreate(['nombreRol' => 'Gestor de quirófano'])->idRol,
            ['fechaHoraAsignacionRolPersonal' => now()],
        );

        return Usuario::create([
            'idPersonal' => $personal->idPersonal,
            'nombreUsuario' => 'aperez',
            'passwordUsuario' => 'secreto123',
        ]);
    }

    private function codigo(Usuario $usuario): string
    {
        return (new Google2FA)->getCurrentOtp($usuario->fresh()->secretoDobleFactorUsuario);
    }

    /**
     * Activa el segundo factor por la pantalla y devuelve los codigos de
     * recuperacion que se le mostraron.
     *
     * @return list<string>
     */
    private function activar(Usuario $usuario): array
    {
        $this->actingAs($usuario)->post(route('seguridad.iniciar'), ['password' => 'secreto123']);
        $respuesta = $this->post(route('seguridad.confirmar'), ['codigo' => $this->codigo($usuario)]);

        return $respuesta->getSession()->get(SeguridadController::CODIGOS);
    }

    public function test_la_pantalla_requiere_sesion_y_se_ve_sin_rol(): void
    {
        $this->get(route('seguridad'))->assertRedirect(route('login'));

        $this->actingAs($this->crearUsuario())
            ->get(route('seguridad'))
            ->assertOk()
            ->assertSee('Verificación en dos pasos')
            ->assertSee('Desactivada');
    }

    public function test_iniciar_pide_la_contrasena(): void
    {
        $usuario = $this->crearUsuario();

        $this->actingAs($usuario)
            ->post(route('seguridad.iniciar'), ['password' => 'otra'])
            ->assertSessionHasErrors('password');

        $this->assertNull($usuario->fresh()->secretoDobleFactorUsuario);
    }

    public function test_iniciar_muestra_el_qr_pero_todavia_no_activa(): void
    {
        $usuario = $this->crearUsuario();

        $this->actingAs($usuario)
            ->post(route('seguridad.iniciar'), ['password' => 'secreto123'])
            ->assertRedirect(route('seguridad'));

        $usuario->refresh();
        $this->assertNotNull($usuario->secretoDobleFactorUsuario);
        $this->assertFalse($usuario->tieneDobleFactor());

        // El QR va en SVG dentro de la pagina, no como imagen de un servicio externo.
        $this->get(route('seguridad'))
            ->assertOk()
            ->assertSee('<svg', false)
            ->assertSee(DobleFactor::secretoLegible($usuario->secretoDobleFactorUsuario));

        // Mientras no confirma, el login no pide codigo: un QR mal escaneado no lo deja afuera.
        $this->post('/logout');
        $this->post('/login', ['nombreUsuario' => 'aperez', 'password' => 'secreto123'])
            ->assertRedirect(route('inicio'));
    }

    public function test_un_codigo_que_no_coincide_no_activa(): void
    {
        $usuario = $this->crearUsuario();
        $this->actingAs($usuario)->post(route('seguridad.iniciar'), ['password' => 'secreto123']);

        $incorrecto = $this->codigo($usuario) === '000000' ? '111111' : '000000';

        $this->post(route('seguridad.confirmar'), ['codigo' => $incorrecto])
            ->assertSessionHasErrors('codigo');

        $this->assertFalse($usuario->fresh()->tieneDobleFactor());
    }

    public function test_confirmar_activa_entrega_codigos_y_queda_auditado(): void
    {
        $usuario = $this->crearUsuario();
        $codigos = $this->activar($usuario);

        $usuario->refresh();
        $this->assertTrue($usuario->tieneDobleFactor());
        $this->assertCount(DobleFactor::CANTIDAD_RECUPERACION, $codigos);
        $this->assertSame(DobleFactor::CANTIDAD_RECUPERACION, DobleFactor::codigosRestantes($usuario));

        // En la base queda el hash, nunca el codigo en claro.
        foreach ($codigos as $codigo) {
            $this->assertNotContains($codigo, $usuario->codigosRecuperacionDobleFactorUsuario);
        }

        $this->assertDatabaseHas('Auditoria', [
            'accionAuditoria' => Auditor::DOBLE_FACTOR,
            'idRegistroAuditoria' => $usuario->idUsuario,
        ]);

        // Los codigos se ven una vez: el siguiente pedido ya no los trae.
        $this->get(route('seguridad'))->assertOk();
        $this->get(route('seguridad'))->assertDontSee($codigos[0]);
    }

    public function test_despues_de_activar_el_login_pide_el_codigo(): void
    {
        $usuario = $this->crearUsuario();
        $this->activar($usuario);
        $this->post('/logout');

        $this->post('/login', ['nombreUsuario' => 'aperez', 'password' => 'secreto123'])
            ->assertRedirect(route('login.doble-factor'));
        $this->assertGuest();
    }

    public function test_un_codigo_de_recuperacion_entra_una_sola_vez(): void
    {
        $usuario = $this->crearUsuario();
        $codigos = $this->activar($usuario);
        $this->post('/logout');

        // Como lo copie la persona: en mayusculas y sin guion.
        $copiado = strtoupper(str_replace('-', '', $codigos[0]));

        $this->post('/login', ['nombreUsuario' => 'aperez', 'password' => 'secreto123']);
        $this->post(route('login.doble-factor'), ['codigo' => $copiado])
            ->assertRedirect(route('inicio'))
            ->assertSessionHas('aviso');
        $this->assertAuthenticatedAs($usuario);
        $this->assertSame(DobleFactor::CANTIDAD_RECUPERACION - 1, DobleFactor::codigosRestantes($usuario->fresh()));

        $this->post('/logout');
        $this->post('/login', ['nombreUsuario' => 'aperez', 'password' => 'secreto123']);
        $this->post(route('login.doble-factor'), ['codigo' => $codigos[0]])
            ->assertSessionHasErrors('codigo');
        $this->assertGuest();
    }

    public function test_regenerar_invalida_los_codigos_anteriores(): void
    {
        $usuario = $this->crearUsuario();
        $viejos = $this->activar($usuario);

        $nuevos = $this->post(route('seguridad.codigos'), ['password' => 'secreto123'])
            ->getSession()->get(SeguridadController::CODIGOS);

        $this->assertCount(DobleFactor::CANTIDAD_RECUPERACION, $nuevos);
        $this->post('/logout');

        $this->post('/login', ['nombreUsuario' => 'aperez', 'password' => 'secreto123']);
        $this->post(route('login.doble-factor'), ['codigo' => $viejos[0]])->assertSessionHasErrors('codigo');
        $this->post(route('login.doble-factor'), ['codigo' => $nuevos[0]])->assertRedirect(route('inicio'));
    }

    public function test_desactivar_pide_la_contrasena_y_borra_todo(): void
    {
        $usuario = $this->crearUsuario();
        $this->activar($usuario);

        $this->delete(route('seguridad.desactivar'), ['password' => 'otra'])
            ->assertSessionHasErrors('password');
        $this->assertTrue($usuario->fresh()->tieneDobleFactor());

        $this->delete(route('seguridad.desactivar'), ['password' => 'secreto123'])
            ->assertRedirect(route('seguridad'));

        $usuario->refresh();
        $this->assertFalse($usuario->tieneDobleFactor());
        $this->assertNull($usuario->secretoDobleFactorUsuario);
        $this->assertNull($usuario->codigosRecuperacionDobleFactorUsuario);
        $this->assertSame(2, Auditoria::where('accionAuditoria', Auditor::DOBLE_FACTOR)->count());
    }

    public function test_cancelar_una_activacion_a_medio_hacer_no_pide_contrasena(): void
    {
        $usuario = $this->crearUsuario();
        $this->actingAs($usuario)->post(route('seguridad.iniciar'), ['password' => 'secreto123']);

        $this->delete(route('seguridad.desactivar'))->assertRedirect(route('seguridad'));

        $this->assertNull($usuario->fresh()->secretoDobleFactorUsuario);
    }

    public function test_una_cuenta_demo_no_puede_cambiar_su_segundo_factor(): void
    {
        $usuario = $this->crearUsuario();
        $usuario->forceFill([
            'secretoDobleFactorUsuario' => config('doble_factor.secreto_demo'),
            'fechaConfirmacionDobleFactorUsuario' => now(),
        ])->save();

        $this->actingAs($usuario)
            ->get(route('seguridad'))
            ->assertOk()
            ->assertSee('cuenta de demostración');

        $this->delete(route('seguridad.desactivar'), ['password' => 'secreto123'])->assertSessionHasErrors('demo');
        $this->post(route('seguridad.codigos'), ['password' => 'secreto123'])->assertSessionHasErrors('demo');

        $this->assertTrue(DobleFactor::esCuentaDemo($usuario->fresh()));
    }
}
