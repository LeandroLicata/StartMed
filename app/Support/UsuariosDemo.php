<?php

namespace App\Support;

use App\Models\Usuario;
use Illuminate\Support\Collection;

/**
 * Los usuarios de demostracion que la pantalla de login ofrece para probar el
 * sistema, con su contrasena y el QR de su segundo factor compartido.
 *
 * Mostrar una contrasena en una pagina publica solo es aceptable si la cuenta
 * es de demostracion. Por eso no alcanza con que el nombre este en
 * `config('demo.usuarios')`: la cuenta tiene que tener el secreto publico de
 * la demo, que solo le pone DemoSeeder. Asi una instalacion real, donde
 * `admin` existe con otra contrasena y sin ese secreto, nunca lo publica
 * aunque el interruptor quede prendido.
 */
final class UsuariosDemo
{
    /**
     * @return Collection<int, array{usuario: string, clave: string, nombre: string, roles: string}>
     */
    public static function paraLogin(): Collection
    {
        $configurados = config('demo.usuarios', []);

        if (! config('demo.mostrar_en_login') || $configurados === [] || blank(config('doble_factor.secreto_demo'))) {
            return collect();
        }

        $usuarios = Usuario::query()
            ->with('personal.persona', 'personal.rolesVigentes')
            ->whereIn('nombreUsuario', array_keys($configurados))
            ->whereNull('fechaBajaUsuario')
            ->get()
            ->filter(fn (Usuario $usuario) => DobleFactor::esCuentaDemo($usuario))
            ->keyBy('nombreUsuario');

        // En el orden de la config, no en el de la base.
        return collect($configurados)
            ->filter(fn ($clave, $nombre) => $usuarios->has($nombre))
            ->map(fn (string $clave, string $nombre) => [
                'usuario' => $nombre,
                'clave' => $clave,
                'nombre' => $usuarios[$nombre]->personal?->persona?->nombre_completo ?? $nombre,
                'roles' => $usuarios[$nombre]->roles()->join(', '),
            ])
            ->values();
    }

    /**
     * QR del secreto compartido de las cuentas demo: escaneado una vez, la
     * app genera codigos validos para todas.
     */
    public static function qr(int $tamano = 160): string
    {
        return DobleFactor::qrSvg(DobleFactor::urlOtpauth('demo', config('doble_factor.secreto_demo')), $tamano);
    }

    public static function secretoLegible(): string
    {
        return DobleFactor::secretoLegible(config('doble_factor.secreto_demo'));
    }
}
