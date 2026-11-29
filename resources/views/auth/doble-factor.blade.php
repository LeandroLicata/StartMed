@extends('layouts.guest')

@section('titulo', 'Código de verificación')

@section('contenido')
    <div class="mb-8 space-y-1">
        <h1 class="titulo-corto text-xl text-hu-azul">Código de verificación</h1>
        <p class="text-sm text-hu-gris-medio">
            Abrí la app autenticadora de tu celular y tipeá el código de 6 dígitos de StartMed.
        </p>
    </div>

    <form method="POST" action="{{ route('login.doble-factor') }}" class="space-y-5">
        @csrf

        {{-- one-time-code: el navegador y el gestor de contrasenas lo
             reconocen como codigo de verificacion y no lo guardan. Sin
             inputmode numerico: los codigos de recuperacion llevan letras. --}}
        <x-input
            nombre="codigo"
            etiqueta="Código"
            autocomplete="one-time-code"
            maxlength="20"
            placeholder="123456"
            ayuda="¿Perdiste el celular? Tipeá uno de tus códigos de recuperación."
            autofocus
            requerido
        />

        <x-boton class="w-full">Verificar</x-boton>
    </form>

    <p class="mt-8 text-center text-xs text-hu-gris-medio">
        El código cambia cada 30 segundos.
        <a href="{{ route('login') }}" class="font-semibold text-hu-azul underline">Volver al inicio de sesión</a>
    </p>
@endsection
