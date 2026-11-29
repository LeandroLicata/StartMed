<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Segundo factor de autenticacion (TOTP, app autenticadora) para el staff.
 *
 * - secretoDobleFactorUsuario: el secreto compartido con la app del usuario.
 *   `text` porque se guarda cifrado (cast `encrypted` en Usuario): el valor
 *   cifrado ocupa varias veces lo que el secreto en claro.
 * - fechaConfirmacionDobleFactorUsuario: el segundo factor esta activo solo si
 *   esta cargada. Al activarlo se guarda el secreto primero y se confirma con
 *   el primer codigo, para que un QR escaneado mal no deje al usuario afuera.
 * - codigosRecuperacionDobleFactorUsuario: codigos de un solo uso por si se
 *   pierde el celular, tambien cifrados.
 *
 * Migracion aparte porque produccion ya esta migrada. Todo nullable: un
 * usuario sin segundo factor entra como hasta ahora.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('Usuario', function (Blueprint $table) {
            $table->text('secretoDobleFactorUsuario')->nullable()->after('passwordUsuario');
            $table->dateTime('fechaConfirmacionDobleFactorUsuario')->nullable()->after('secretoDobleFactorUsuario');
            $table->text('codigosRecuperacionDobleFactorUsuario')->nullable()->after('fechaConfirmacionDobleFactorUsuario');
        });
    }

    public function down(): void
    {
        Schema::table('Usuario', function (Blueprint $table) {
            $table->dropColumn([
                'secretoDobleFactorUsuario',
                'fechaConfirmacionDobleFactorUsuario',
                'codigosRecuperacionDobleFactorUsuario',
            ]);
        });
    }
};
