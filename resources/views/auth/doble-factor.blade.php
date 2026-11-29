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

    @if ($qrDemo)
        <details class="mt-6 rounded-2xl border border-hu-gris-suave bg-white text-sm text-hu-gris">
            <summary class="cursor-pointer px-4 py-3 font-semibold text-hu-azul">
                Es una cuenta demo: ¿todavía no tenés el código en la app?
            </summary>
            <div class="flex items-center gap-3 border-t border-hu-gris-suave px-4 py-4">
                <div class="shrink-0 rounded-xl border border-hu-gris-suave bg-white p-2">{!! $qrDemo !!}</div>
                <p class="text-xs text-hu-gris-medio">
                    Escaneá este QR con tu app autenticadora, o cargá la clave a mano:
                    <span class="mt-1 block font-mono text-hu-azul break-all">{{ $secretoDemo }}</span>
                </p>
            </div>
        </details>
    @endif

    <p class="mt-8 text-center text-xs text-hu-gris-medio">
        El código cambia cada 30 segundos.
        <a href="{{ route('login') }}" class="font-semibold text-hu-azul underline">Volver al inicio de sesión</a>
    </p>
@endsection
