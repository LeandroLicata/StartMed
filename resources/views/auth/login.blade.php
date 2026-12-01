@extends('layouts.guest')

@section('titulo', 'Ingresar')

@section('contenido')
    <div class="mb-6">
        <a href="{{ route('inicio') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-hu-azul hover:underline">
            ← Volver al inicio
        </a>
    </div>

    <div class="mb-8 space-y-1">
        <h1 class="titulo-corto text-xl text-hu-azul">Ingresar</h1>
        <p class="text-sm text-hu-gris-medio">Accedé con tu usuario del hospital.</p>
    </div>

    <form method="POST" action="{{ route('login') }}" class="space-y-5">
        @csrf

        <x-input
            nombre="nombreUsuario"
            etiqueta="Usuario"
            autocomplete="username"
            autofocus
            requerido
        />

        <x-input
            nombre="password"
            etiqueta="Contraseña"
            tipo="password"
            autocomplete="current-password"
            requerido
        />

        <x-boton class="w-full">Ingresar</x-boton>
    </form>

    {{-- Plegado por defecto para no competir con el login real. Solo aparece
         si hay cuentas demo de verdad (ver App\Support\UsuariosDemo). --}}
    @if ($usuariosDemo->isNotEmpty())
        <details class="group mt-8 rounded-2xl border border-hu-gris-suave bg-white">
            <summary class="cursor-pointer list-none px-4 py-3 text-sm font-semibold text-hu-azul">
                <span class="flex items-center justify-between gap-2">
                    ¿Querés probar el sistema? Usuarios de demostración
                    <span aria-hidden="true" class="text-hu-gris-medio transition group-open:rotate-180">▾</span>
                </span>
            </summary>

            <div class="space-y-5 border-t border-hu-gris-suave px-4 py-4 text-sm text-hu-gris">
                <section class="space-y-2">
                    <h2 class="font-semibold text-hu-azul">1. Escaneá este QR una sola vez</h2>
                    <p class="text-xs text-hu-gris-medio">
                        Con Google Authenticator, Microsoft Authenticator u otra app. Sirve para todas las cuentas demo.
                    </p>
                    <div class="flex items-center gap-3">
                        <div class="shrink-0 rounded-xl border border-hu-gris-suave bg-white p-2">{!! $qrDemo !!}</div>
                        <p class="text-xs text-hu-gris-medio">
                            Sin cámara, cargá esta clave «basada en el tiempo»:
                            <span class="mt-1 block font-mono text-hu-azul break-all">{{ $secretoDemo }}</span>
                        </p>
                    </div>
                </section>

                <section class="space-y-2">
                    <h2 class="font-semibold text-hu-azul">2. Elegí con quién entrar</h2>
                    <ul class="divide-y divide-hu-gris-suave">
                        @foreach ($usuariosDemo as $demo)
                            <li class="flex items-center justify-between gap-3 py-2">
                                <div class="min-w-0">
                                    <p class="font-semibold text-hu-azul">{{ $demo['roles'] }}</p>
                                    <p class="truncate text-xs text-hu-gris-medio">
                                        {{ $demo['nombre'] }} ·
                                        <span class="font-mono">{{ $demo['usuario'] }}</span> /
                                        <span class="font-mono">{{ $demo['clave'] }}</span>
                                    </p>
                                </div>
                                {{-- El mismo POST que el formulario de arriba: pasa por la
                                     contraseña, el límite de intentos y el código. --}}
                                <form method="POST" action="{{ route('login') }}">
                                    @csrf
                                    <input type="hidden" name="nombreUsuario" value="{{ $demo['usuario'] }}">
                                    <input type="hidden" name="password" value="{{ $demo['clave'] }}">
                                    <x-boton variante="contorno" forma="grupo">Entrar</x-boton>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                </section>

                <section class="space-y-1">
                    <h2 class="font-semibold text-hu-azul">3. Tipeá el código que muestra la app</h2>
                    <p class="text-xs text-hu-gris-medio">Cambia cada 30 segundos.</p>
                </section>

                @if ($pacienteDemo)
                    <p class="border-t border-hu-gris-suave pt-4 text-xs">
                        ¿Y del lado del paciente?
                        <a href="{{ route('portal.ingresar', ['demo' => 1]) }}#demo" class="font-semibold text-hu-azul underline">
                            Probá el portal con un paciente demo
                        </a>
                    </p>
                @endif
            </div>
        </details>
    @endif

    <p class="mt-8 text-center text-xs text-hu-gris-medio">
        ¿Problemas para entrar? Comunicate con el área de sistemas.
    </p>
@endsection
