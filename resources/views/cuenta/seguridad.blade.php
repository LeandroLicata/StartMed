@extends('layouts.app')

@section('titulo', 'Seguridad')
@section('subtitulo', 'Tu cuenta · '.$usuario->nombreUsuario)

@section('contenido')
    <div class="max-w-3xl space-y-6">

        @error('demo')
            <x-alerta tipo="aviso">{{ $message }}</x-alerta>
        @enderror

        {{-- Codigos de recuperacion recien generados: vienen en un flash y no
             se pueden volver a ver, porque en la base solo queda su hash. --}}
        @if ($codigosNuevos)
            <x-tarjeta titulo="Tus códigos de recuperación" icono="key">
                <div class="space-y-4">
                    <p class="text-sm text-hu-gris">
                        Guardalos en un lugar seguro, fuera de esta computadora (impresos o en un gestor de contraseñas).
                        Si perdés el celular, cada uno te deja entrar <strong>una sola vez</strong> en lugar del código de la app.
                        <strong>No se vuelven a mostrar.</strong>
                    </p>

                    <ul class="grid grid-cols-2 gap-2 rounded-xl bg-hu-azul-tenue p-4 font-mono text-sm text-hu-azul sm:grid-cols-4">
                        @foreach ($codigosNuevos as $codigo)
                            <li>{{ $codigo }}</li>
                        @endforeach
                    </ul>
                </div>
            </x-tarjeta>
        @endif

        <x-tarjeta titulo="Verificación en dos pasos" icono="shield">
            @if ($esDemo)
                <div class="space-y-3 text-sm text-hu-gris">
                    <p>
                        <x-estado tono="exito" icono="check_circle">Activa</x-estado>
                    </p>
                    <p>
                        Es una <strong>cuenta de demostración</strong>: comparte un código con las demás cuentas demo, así
                        cualquiera que pruebe el sistema puede entrar. Por eso no se puede desactivar ni cambiar desde acá.
                    </p>
                </div>

            @elseif ($pendiente)
                {{-- Paso 2 de la activacion: escanear y confirmar con el primer codigo. --}}
                <div class="space-y-5">
                    <ol class="list-decimal space-y-1 pl-5 text-sm text-hu-gris">
                        <li>Abrí la app autenticadora (Google Authenticator, Microsoft Authenticator, 2FAS…).</li>
                        <li>Tocá <strong>+</strong> y escaneá este QR.</li>
                        <li>Tipeá abajo el código de 6 dígitos que aparece en la app.</li>
                    </ol>

                    <div class="flex flex-col items-center gap-4 sm:flex-row sm:items-start">
                        <div class="rounded-xl border border-hu-gris-suave bg-white p-3">
                            {!! $qr !!}
                        </div>

                        <div class="space-y-1 text-sm">
                            <p class="text-hu-gris-medio">¿No podés escanear? Cargá esta clave a mano («basada en el tiempo»):</p>
                            <p class="font-mono text-base break-all text-hu-azul">{{ $secretoLegible }}</p>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('seguridad.confirmar') }}" class="space-y-4">
                        @csrf
                        <x-input
                            nombre="codigo"
                            etiqueta="Código de la app"
                            inputmode="numeric"
                            autocomplete="one-time-code"
                            maxlength="7"
                            placeholder="123456"
                            autofocus
                            requerido
                        />

                        <div class="flex flex-wrap gap-3">
                            <x-boton icono="check_circle">Activar</x-boton>
                        </div>
                    </form>

                    <form method="POST" action="{{ route('seguridad.desactivar') }}">
                        @csrf
                        @method('DELETE')
                        <x-boton variante="fantasma" icono="close">Cancelar</x-boton>
                    </form>
                </div>

            @elseif ($usuario->tieneDobleFactor())
                <div class="space-y-6">
                    <div class="space-y-1 text-sm text-hu-gris">
                        <p><x-estado tono="exito" icono="check_circle">Activa</x-estado></p>
                        <p>
                            Activa desde el {{ $usuario->fechaConfirmacionDobleFactorUsuario->format('d/m/Y') }}.
                            Te quedan <strong>{{ $restantes }}</strong> códigos de recuperación.
                        </p>
                    </div>

                    <form method="POST" action="{{ route('seguridad.codigos') }}" class="space-y-3">
                        @csrf
                        <input type="hidden" name="formulario" value="codigos">
                        <h3 class="text-sm font-semibold text-hu-azul">Generar códigos de recuperación nuevos</h3>
                        <p class="text-xs text-hu-gris-medio">Si perdiste los que tenías o te quedan pocos. Los anteriores dejan de valer.</p>
                        <x-input
                            nombre="password"
                            id="password-codigos"
                            etiqueta="Tu contraseña"
                            tipo="password"
                            autocomplete="current-password"
                            :enviado="old('formulario') === 'codigos'"
                            requerido
                        />
                        <x-boton variante="contorno" icono="key">Generar códigos nuevos</x-boton>
                    </form>

                    <form
                        method="POST"
                        action="{{ route('seguridad.desactivar') }}"
                        class="space-y-3 border-t border-hu-gris-suave pt-6"
                        data-confirmar-titulo="Desactivar la verificación en dos pasos"
                        data-confirmar="Tu cuenta vuelve a quedar protegida solo por la contraseña."
                        data-confirmar-accion="Desactivar"
                    >
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="formulario" value="desactivar">
                        <h3 class="text-sm font-semibold text-hu-azul">Desactivar</h3>
                        <x-input
                            nombre="password"
                            id="password-desactivar"
                            etiqueta="Tu contraseña"
                            tipo="password"
                            autocomplete="current-password"
                            :enviado="old('formulario') === 'desactivar'"
                            requerido
                        />
                        <x-boton variante="peligro" icono="delete">Desactivar</x-boton>
                    </form>
                </div>

            @else
                {{-- Paso 1: confirmar la contrasena y generar el secreto. --}}
                <form method="POST" action="{{ route('seguridad.iniciar') }}" class="space-y-4">
                    @csrf
                    <div class="space-y-2 text-sm text-hu-gris">
                        <p><x-estado tono="neutro">Desactivada</x-estado></p>
                        <p>
                            Con la verificación en dos pasos, además de la contraseña el sistema te pide un código de la app
                            autenticadora de tu celular. Si alguien consigue tu contraseña, sin tu celular no puede entrar.
                        </p>
                    </div>

                    <x-input
                        nombre="password"
                        etiqueta="Tu contraseña"
                        tipo="password"
                        autocomplete="current-password"
                        ayuda="Para confirmar que sos vos."
                        requerido
                    />

                    <x-boton icono="smartphone">Configurar la app</x-boton>
                </form>
            @endif
        </x-tarjeta>
    </div>
@endsection
