<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Collection;

#[Fillable(['idPersonal', 'nombreUsuario', 'passwordUsuario', 'fechaBajaUsuario'])]
/*
 * Las columnas del segundo factor no son fillable a proposito: se escriben
 * solo con forceFill desde el flujo de activacion (y DemoSeeder), nunca desde
 * un formulario.
 */
#[Hidden(['passwordUsuario', 'secretoDobleFactorUsuario', 'codigosRecuperacionDobleFactorUsuario'])]
class Usuario extends Authenticatable
{
    protected $table = 'Usuario';

    protected $primaryKey = 'idUsuario';

    /**
     * El esquema no tiene created_at / updated_at.
     */
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'passwordUsuario' => 'hashed',
            'fechaBajaUsuario' => 'datetime',
            // Cifrados con APP_KEY: quien lea la base no puede generar codigos.
            // Rotar APP_KEY sin re-cifrar obliga a reactivar el segundo factor.
            'secretoDobleFactorUsuario' => 'encrypted',
            'fechaConfirmacionDobleFactorUsuario' => 'datetime',
            'codigosRecuperacionDobleFactorUsuario' => 'encrypted:array',
        ];
    }

    /**
     * El guard de sesion busca la contrasena aca en vez de en `password`.
     */
    public function getAuthPassword(): string
    {
        return $this->passwordUsuario;
    }

    /**
     * `Usuario` no tiene columna remember_token, asi que se deshabilita el
     * "recordarme". Devolver null hace que el SessionGuard lo saltee.
     */
    public function getRememberTokenName(): ?string
    {
        return null;
    }

    public function estaDadoDeBaja(): bool
    {
        return $this->fechaBajaUsuario !== null;
    }

    /**
     * Si el login le pide el codigo de la app autenticadora. Un secreto sin
     * confirmar no cuenta: es una activacion a medio hacer.
     */
    public function tieneDobleFactor(): bool
    {
        return $this->tieneSecretoDobleFactor()
            && $this->fechaConfirmacionDobleFactorUsuario !== null;
    }

    /**
     * Si hay un secreto guardado, mirando el valor crudo de la columna: no lo
     * descifra. Asi un secreto que no se puede descifrar (cifrado con otra
     * APP_KEY) sigue contando como segundo factor activo: el login lo pide y
     * no entra nadie sin codigo. Leer el secreto en si se hace solo con
     * DobleFactor::secreto(), que no rompe la pantalla si falla.
     */
    public function tieneSecretoDobleFactor(): bool
    {
        return ($this->getAttributes()['secretoDobleFactorUsuario'] ?? null) !== null;
    }

    /**
     * Nombres de los roles vigentes del usuario.
     *
     * @return Collection<int, string>
     */
    public function roles(): Collection
    {
        return $this->personal?->rolesVigentes->pluck('nombreRol') ?? collect();
    }

    /**
     * El administrador entra a todas las secciones sin necesidad de tener
     * asignado cada rol funcional. Es la pregunta de permiso: la usa el
     * middleware `rol` y cualquier vista que decida si algo se puede hacer.
     */
    public function tieneRol(string ...$roles): bool
    {
        $propios = $this->roles();

        return $propios->contains('Administrador')
            || $propios->intersect($roles)->isNotEmpty();
    }

    /**
     * Los roles asignados de verdad, sin el comodin del administrador.
     *
     * Es la pregunta de pertenencia, no la de permiso: el menu se arma con
     * esta para que un administrador no vea las secciones operativas de todos
     * los demas. Si ademas tiene el rol funcional, las ve; poder entrar por
     * URL lo sigue resolviendo `tieneRol`.
     */
    public function tieneRolPropio(string ...$roles): bool
    {
        return $this->roles()->intersect($roles)->isNotEmpty();
    }

    /**
     * Si puede modificar esta cirugia, ademas de poder entrar a la pantalla.
     *
     * El gestor de quirofano (y el administrador, por el comodin de `tieneRol`)
     * modifica cualquiera: organizar las cirugias es su trabajo. Cirujano y
     * anestesista, solo aquellas en las que son el titular; tener el rol no
     * alcanza, porque si no cualquier cirujano editaba la cirugia de otro.
     *
     * `$rolesDelEquipo` dice cuales de esos dos roles admite la accion: una
     * accion que el anestesista no puede hacer no se habilita porque el
     * usuario sea el anestesista titular de la cirugia.
     *
     * Es la unica copia de la regla: la aplica el middleware
     * `cirugia.del.equipo` en las rutas y la consulta la vista del expediente
     * para no mostrar botones que darian 403.
     */
    public function puedeModificarCirugia(Cirugia $cirugia, string ...$rolesDelEquipo): bool
    {
        if ($this->tieneRol('Gestor de quirófano')) {
            return true;
        }

        $idPersonal = $this->personal?->idPersonal;

        if ($idPersonal === null) {
            return false;
        }

        $titulares = [
            'Cirujano' => $cirugia->idPersonalCirujano,
            'Anestesista' => $cirugia->idPersonalAnestesista,
        ];

        foreach ($rolesDelEquipo as $rol) {
            if (isset($titulares[$rol])
                && (int) $titulares[$rol] === (int) $idPersonal
                && $this->tieneRolPropio($rol)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Panel al que se manda al usuario despues de iniciar sesion. Cada rol
     * tiene el suyo, asi que no se puede mandar a todos al mismo lado.
     *
     * Devuelve null si el usuario no tiene ningun rol que le de acceso.
     */
    public function rutaInicial(): ?string
    {
        return match (true) {
            // Va primero: tieneRol() da true en cualquier consulta para un
            // administrador, asi que si no, aterrizaria en el tablero de gestion.
            $this->tieneRol('Administrador') => 'admin.inicio',
            $this->tieneRol('Gestor de quirófano', 'Dirección médica') => 'dashboard',
            $this->tieneRol('Cirujano') => 'cirujano',
            $this->tieneRol('Anestesista') => 'anestesista',
            default => null,
        };
    }

    public function personal(): BelongsTo
    {
        return $this->belongsTo(Personal::class, 'idPersonal', 'idPersonal');
    }
}
