<?php

/*
 * Segundo factor de autenticacion del staff (TOTP). Ver App\Support\DobleFactor.
 */
return [

    /*
     * Cuantos pasos de 30 s antes y despues del actual se aceptan. Con 1, un
     * codigo vale ~1:30 en total: cubre un reloj de celular algo desfasado y
     * el tiempo de tipearlo.
     */
    'ventana' => 1,

    /*
     * Minutos que tiene el usuario para tipear el codigo despues de poner bien
     * la contrasena. Pasado ese tiempo vuelve a empezar por la contrasena.
     */
    'minutos_pendiente' => 5,

    /*
     * Codigos incorrectos seguidos que se toleran por usuario antes de
     * bloquear el segundo paso durante `minutos_bloqueo`.
     */
    'intentos' => 5,
    'minutos_bloqueo' => 15,

    /*
     * Secreto PUBLICO de las cuentas de demostracion. DemoSeeder se lo asigna
     * a los usuarios demo (nunca a la cuenta real `panel`), y su QR se muestra
     * para que cualquiera que pruebe la demo genere codigos validos.
     *
     * Es publico a proposito: esas cuentas ya tienen la contrasena publicada
     * (demo1234). Por eso una cuenta con este secreto no tiene bloqueo por
     * intentos ni anti-reuso de codigos: no protegerian nada, y en una
     * presentacion harian que la gente del publico se bloquee entre si.
     *
     * Base32, 32 caracteres. Vacio desactiva el modo demo.
     */
    'secreto_demo' => env('DOBLE_FACTOR_SECRETO_DEMO', 'STARTMEDDEMOHUUNCUYO2FAPRUEBA234'),

];
