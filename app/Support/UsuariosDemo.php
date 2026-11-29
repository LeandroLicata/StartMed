<?php

namespace App\Support;

use App\Http\Controllers\Portal\AccesoController;
use App\Models\Persona;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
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
     * Pacientes demo que el portal ofrece, con su proxima cirugia.
     *
     * @return Collection<int, array{documento: string, nombre: string, proxima: ?string}>
     */
    public static function pacientesParaPortal(): Collection
    {
        if (! config('demo.mostrar_en_login')) {
            return collect();
        }

        $personas = self::consultaPacientes()
            ->whereIn('documento', config('demo.pacientes', []))
            ->with(['cirugias' => fn ($q) => $q
                ->where('fechaHoraCirugia', '>=', today())
                ->orderBy('fechaHoraCirugia')
                ->with('tipoCirugia')])
            ->get()
            ->keyBy('documento');

        return collect(config('demo.pacientes', []))
            ->filter(fn (string $documento) => $personas->has($documento))
            ->map(function (string $documento) use ($personas) {
                $persona = $personas[$documento];
                $cirugia = $persona->cirugias->first();

                return [
                    'documento' => $documento,
                    'nombre' => $persona->nombre_completo,
                    'proxima' => $cirugia
                        ? ($cirugia->tipoCirugia?->nombreTipoCirugia ?? 'Cirugía').' · '.$cirugia->fechaHoraCirugia->translatedFormat('j \d\e F')
                        : null,
                ];
            })
            ->values();
    }

    /**
     * El paciente demo con ese DNI, si de verdad es de demostracion: esta en
     * la lista, activo, con DNI y con email del dominio reservado. Es la unica
     * comprobacion que hace la entrada directa al portal.
     */
    public static function pacienteDemo(string $documento): ?Persona
    {
        if (! config('demo.mostrar_en_login') || ! in_array($documento, config('demo.pacientes', []), true)) {
            return null;
        }

        $personas = self::consultaPacientes()->where('documento', $documento)->get();

        // Igual que el acceso por email: nunca "alguna" de varias personas.
        return $personas->count() === 1 ? $personas->first() : null;
    }

    /**
     * @return Builder<Persona>
     */
    private static function consultaPacientes(): Builder
    {
        return Persona::query()
            ->whereNull('fechaHoraBajaPersona')
            ->whereHas('tipoDocumento', fn ($q) => $q->where('nombreTipoDocumento', AccesoController::TIPO_DOCUMENTO))
            ->where('contacto_email_direccion', 'like', '%@'.config('demo.dominio_pacientes'));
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
