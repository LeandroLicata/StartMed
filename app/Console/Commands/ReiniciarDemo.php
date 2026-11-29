<?php

namespace App\Console\Commands;

use Database\Seeders\DemoSeeder;
use Database\Seeders\ExpedienteSeeder;
use Database\Seeders\HistorialSeeder;
use Illuminate\Console\Command;

/**
 * Deja la base de demostracion como nueva: borra todo, migra y siembra los
 * catalogos, el admin y los datos demo con fechas relativas a hoy.
 *
 * Existe porque la demo publica (Render) no puede sembrarse sola:
 *  - DatabaseSeeder corre DemoSeeder solo en `local`, y el contenedor corre
 *    en `production`;
 *  - correr DemoSeeder en cada arranque no sirve: las cirugias se identifican
 *    por paciente + fecha relativa a hoy, asi que cada dia sumaria cirugias
 *    nuevas en vez de reutilizar las de ayer, y el plan gratis reinicia el
 *    contenedor seguido.
 * Se corre a mano antes de presentar, desde una maquina con las credenciales
 * de la base (que vive fuera de Render): ver el README.
 *
 * Borra TODO lo que haya en esa base, por eso muestra a que servidor y base
 * apunta y pide confirmacion. Solo tiene sentido en una base de datos ficticios.
 */
class ReiniciarDemo extends Command
{
    protected $signature = 'demo:reiniciar {--force : No pedir confirmacion}';

    protected $description = 'Borra la base y la vuelve a sembrar con los datos de demostracion';

    public function handle(): int
    {
        $conexion = config('database.default');
        $base = config("database.connections.$conexion.database");
        $servidor = config("database.connections.$conexion.host", '(archivo)');

        $this->warn("Se va a BORRAR toda la base «{$base}» en «{$servidor}» ({$conexion}) y sembrar la demo de nuevo.");
        $this->line('Usuarios, cirugías, archivos cargados y auditoría incluidos. No se puede deshacer.');

        // Los secretos de la verificacion en dos pasos se cifran con la
        // APP_KEY de ESTE proceso. Si no es la del servidor que va a leer la
        // base, alli no se pueden descifrar y las cuentas demo no pueden
        // entrar. Se muestra el final para compararlo con el del servidor.
        $this->warn(sprintf(
            'Los secretos de la verificación en dos pasos se cifran con la APP_KEY de este entorno (termina en «…%s»). Tiene que ser la misma que usa el servidor.',
            substr((string) config('app.key'), -4),
        ));

        if (! $this->option('force') && ! $this->confirm('¿Es una base de datos ficticios y querés seguir?')) {
            $this->info('No se hizo nada.');

            return self::FAILURE;
        }

        $this->call('migrate:fresh', ['--force' => true]);

        // Catalogos y admin. En `local` DatabaseSeeder ya siembra la demo.
        $this->call('db:seed', ['--force' => true]);

        if (! app()->environment('local')) {
            foreach ([DemoSeeder::class, ExpedienteSeeder::class, HistorialSeeder::class] as $seeder) {
                $this->call('db:seed', ['--class' => $seeder, '--force' => true]);
            }
        }

        $this->info('Demo lista: los paneles de las pantallas de ingreso ya ofrecen las cuentas demo.');

        return self::SUCCESS;
    }
}
