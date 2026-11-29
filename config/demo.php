<?php

/*
 * Cuentas de demostracion que se ofrecen en las pantallas de ingreso: el
 * login del staff y el del portal del paciente. Ver App\Support\UsuariosDemo.
 */
return [

    /*
     * Interruptor general, para las dos pantallas. Aunque quede en true, solo
     * se ofrecen cuentas que son de demostracion de verdad:
     *  - staff: tienen el secreto publico de la demo (config/doble_factor.php),
     *    que solo les pone DemoSeeder;
     *  - pacientes: tienen un email @example.com, un dominio reservado que no
     *    puede ser el de una persona real.
     * En una instalacion real no hay ninguna, y no aparece nada.
     */
    'mostrar_en_login' => (bool) env('DEMO_LOGIN', true),

    /*
     * Staff que se ofrece, en este orden, con la contrasena que le pone
     * DemoSeeder (o DatabaseSeeder para `admin`). El rol no va aca: se lee de
     * la base, para que no pueda quedar desactualizado.
     */
    'usuarios' => [
        'gonzalez' => 'demo1234',
        'perez' => 'demo1234',
        'ramos' => 'demo1234',
        'admin' => 'admin1234',
    ],

    /*
     * Pacientes (DNI) del portal que se ofrecen, en este orden. Varios a
     * proposito: en una presentacion todos comparten los mismos datos, y
     * repartir a la gente entre pacientes hace que se pisen menos. DemoSeeder
     * les pone un email @example.com si no tienen uno.
     */
    'pacientes' => [
        '28456789', // María García: una cirugía hoy y otra mañana (pide confirmar asistencia)
        '14320876', // Luis Ramírez: prótesis de rodilla en dos días
        '20114523', // Jorge Vidal: hernioplastia en cuatro días
    ],

    /*
     * Dominio que marca a un paciente como de demostracion. example.com esta
     * reservado (RFC 2606): ningun paciente real puede tener ese email.
     */
    'dominio_pacientes' => 'example.com',

];
