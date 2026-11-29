<?php

/*
 * Usuarios de demostracion que se ofrecen en la pantalla de login.
 * Ver App\Support\UsuariosDemo.
 */
return [

    /*
     * Interruptor general. Aunque quede en true, el panel solo muestra
     * cuentas que existen, estan activas y tienen el secreto publico de la
     * demo (config/doble_factor.php), que solo les pone DemoSeeder: en una
     * instalacion real no hay ninguna, y el panel no aparece.
     */
    'mostrar_en_login' => (bool) env('DEMO_LOGIN', true),

    /*
     * Cuentas que se ofrecen, en este orden, con la contrasena que les pone
     * DemoSeeder (o DatabaseSeeder para `admin`). El rol no va aca: se lee de
     * la base, para que no pueda quedar desactualizado.
     */
    'usuarios' => [
        'gonzalez' => 'demo1234',
        'perez' => 'demo1234',
        'ramos' => 'demo1234',
        'admin' => 'admin1234',
    ],

];
