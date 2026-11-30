@extends('layouts.portal')

{{--
    La puerta del portal: el paciente pone su DNI y le llega un enlace de un solo
    uso por correo. La respuesta es la misma exista o no el DNI (ver
    AccesoController::solicitar), asi que esta pantalla no puede decir mas que eso.
--}}

@section('titulo', 'Ingresar')
@section('pantalla-ingreso', true)

@section('contenido')
    <div class="overflow-hidden rounded-2xl border border-white/50 bg-white/95 shadow-2xl backdrop-blur-md">
        {{-- Detalle dorado superior de marca institucional --}}
        <div class="h-1.5 w-full bg-hu-dorado"></div>

        <form method="POST" action="{{ route('portal.acceso.solicitar') }}" class="flex flex-col gap-6 p-6 sm:p-8">
            @csrf

            <div class="space-y-4 text-center">
                <a href="{{ route('portal.ingresar') }}" class="inline-block transition-opacity hover:opacity-95" aria-label="Hospital Universitario">
                    <img
                        src="{{ asset('img/logo-hu.svg') }}"
                        alt="Hospital Universitario"
                        class="mx-auto h-11 w-auto"
                    >
                </a>

                <div class="mx-auto h-1 w-12 rounded-full bg-hu-dorado"></div>

                <div class="space-y-2">
                    <h1 class="titulo-corto text-xl text-hu-azul">Portal del paciente</h1>
                    <p class="text-sm leading-relaxed text-hu-gris">
                        Ingresá tu DNI y te enviamos un enlace al correo que tenemos registrado.
                    </p>
                </div>
            </div>

            <x-input
                nombre="documento"
                etiqueta="DNI"
                inputmode="numeric"
                autocomplete="off"
                placeholder="Sin puntos ni espacios"
                requerido
            />

            <div class="flex flex-col gap-3 pt-1">
                <x-boton class="w-full justify-center">Enviar enlace</x-boton>
            </div>

            <p class="text-center text-xs text-hu-gris-medio">
                El enlace vence en 15 minutos y sirve una sola vez.
            </p>

            <p class="text-center text-xs">
                <a href="{{ route('inicio') }}" class="font-semibold text-hu-azul hover:underline">
                    ← Volver al inicio
                </a>
            </p>
        </form>

        {{-- Fuera del formulario del DNI (no se anidan formularios). Plegado
             por defecto y solo con pacientes demo de verdad: ver
             App\Support\UsuariosDemo::pacientesParaPortal(). --}}
        @if ($pacientesDemo->isNotEmpty())
            <details id="demo" class="group border-t border-hu-gris-suave text-sm text-hu-gris" @if (request('demo')) open @endif>
                <summary class="cursor-pointer list-none px-6 py-4 font-semibold text-hu-azul sm:px-8">
                    <span class="flex items-center justify-between gap-2">
                        ¿Querés probar el portal? Pacientes de demostración
                        <span aria-hidden="true" class="text-hu-gris-medio transition group-open:rotate-180">▾</span>
                    </span>
                </summary>

                <div class="space-y-3 px-6 pb-6 sm:px-8">
                    <p class="text-xs text-hu-gris-medio">
                        Entrás directo, sin correo. Son datos ficticios y los comparte todo el que prueba la demo.
                    </p>

                    <ul class="divide-y divide-hu-gris-suave">
                        @foreach ($pacientesDemo as $paciente)
                            <li class="flex items-center justify-between gap-3 py-2">
                                <div class="min-w-0">
                                    <p class="font-semibold text-hu-azul">{{ $paciente['nombre'] }}</p>
                                    <p class="truncate text-xs text-hu-gris-medio">
                                        DNI {{ $paciente['documento'] }}@if ($paciente['proxima']) · {{ $paciente['proxima'] }}@endif
                                    </p>
                                </div>
                                <form method="POST" action="{{ route('portal.entrar-demo', $paciente['documento']) }}">
                                    @csrf
                                    <x-boton variante="contorno" forma="grupo">Entrar</x-boton>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </details>
        @endif
    </div>
@endsection
