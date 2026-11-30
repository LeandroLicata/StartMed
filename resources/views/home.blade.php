<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>StartMed · Hospital Universitario</title>

    <link rel="icon" href="{{ asset('favicon.png') }}" type="image/png">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@24,400,0..1,0&icon_names=arrow_forward,check_circle,medical_services,person&display=block">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-hu-gris-tenue/40 text-hu-gris">

<div class="flex min-h-screen flex-col">

    {{-- Cabecera institucional --}}
    <header class="relative overflow-hidden bg-hu-azul text-white">
        <div class="pointer-events-none absolute inset-0 opacity-15" aria-hidden="true">
            <img
                src="{{ asset('img/portal-fondo.svg') }}"
                alt=""
                class="h-full w-full object-cover"
            >
        </div>

        <div class="relative mx-auto flex max-w-5xl flex-col items-center px-6 py-12 text-center sm:py-16">
            <img
                src="{{ asset('img/logo-hu-blanco.svg') }}"
                alt="Hospital Universitario"
                class="h-14 w-auto sm:h-16"
            >

            <div class="mt-6 h-1 w-16 rounded-full bg-hu-dorado"></div>

            <h1 class="titulo-corto mt-5 text-3xl tracking-tight text-white sm:text-4xl">
                StartMed
            </h1>

            <p class="mt-3 max-w-2xl text-sm leading-relaxed text-white/80 sm:text-base">
                Sistema de gestión de cirugías del Hospital Universitario (UNCuyo).
                Elegí el portal correspondiente para ingresar.
            </p>
        </div>
    </header>

    {{-- Selector de portales --}}
    <main class="mx-auto flex w-full max-w-5xl flex-1 items-center px-6 py-10 sm:py-14">
        <div class="grid w-full gap-6 md:grid-cols-2">

            {{-- Portal del paciente --}}
            <section class="group flex flex-col justify-between overflow-hidden rounded-2xl border border-hu-gris-suave/80 bg-white shadow-sm transition-all hover:-translate-y-0.5 hover:border-hu-dorado hover:shadow-lg">
                <div>
                    <div class="h-1.5 w-full bg-hu-dorado"></div>

                    <div class="p-6 sm:p-8">
                        <div class="flex items-center gap-3">
                            <span class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-hu-dorado-tenue text-hu-azul">
                                <x-icono nombre="person" class="text-2xl" relleno />
                            </span>
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-widest text-hu-gris-medio">Pacientes</p>
                                <h2 class="titulo-corto text-xl text-hu-azul">Portal del paciente</h2>
                            </div>
                        </div>

                        <p class="mt-4 text-sm leading-relaxed text-hu-gris">
                            Ingresá con tu DNI para consultar la información de tu cirugía y completar
                            los pasos previos desde tu celular o computadora.
                        </p>

                        <ul class="mt-5 space-y-2 text-sm text-hu-gris">
                            <li class="flex items-start gap-2">
                                <x-icono nombre="check_circle" class="mt-0.5 text-base text-hu-dorado" relleno />
                                <span>Ver fecha, horario, equipo y preparación (ayuno e higiene)</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <x-icono nombre="check_circle" class="mt-0.5 text-base text-hu-dorado" relleno />
                                <span>Subir resultados de estudios prequirúrgicos</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <x-icono nombre="check_circle" class="mt-0.5 text-base text-hu-dorado" relleno />
                                <span>Completar cuestionario preanestésico y firmar consentimiento</span>
                            </li>
                        </ul>
                    </div>
                </div>

                <div class="border-t border-hu-gris-suave/60 bg-hu-gris-tenue/30 px-6 py-4 sm:px-8">
                    <x-boton :href="route('portal.ingresar')" class="w-full justify-center" icono="arrow_forward">
                        Ingresar como paciente
                    </x-boton>
                </div>
            </section>

            {{-- Portal del personal / staff --}}
            <section class="group flex flex-col justify-between overflow-hidden rounded-2xl border border-hu-gris-suave/80 bg-white shadow-sm transition-all hover:-translate-y-0.5 hover:border-hu-azul hover:shadow-lg">
                <div>
                    <div class="h-1.5 w-full bg-hu-azul"></div>

                    <div class="p-6 sm:p-8">
                        <div class="flex items-center gap-3">
                            <span class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-hu-azul-tenue text-hu-azul">
                                <x-icono nombre="medical_services" class="text-2xl" relleno />
                            </span>
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-widest text-hu-gris-medio">Personal del hospital</p>
                                <h2 class="titulo-corto text-xl text-hu-azul">Portal de empleados</h2>
                            </div>
                        </div>

                        <p class="mt-4 text-sm leading-relaxed text-hu-gris">
                            Acceso interno con usuario institucional y verificación en dos pasos para
                            todo el equipo quirúrgico y administrativo.
                        </p>

                        <ul class="mt-5 space-y-2 text-sm text-hu-gris">
                            <li class="flex items-start gap-2">
                                <x-icono nombre="check_circle" class="mt-0.5 text-base text-hu-azul" relleno />
                                <span>Gestión de quirófanos, agenda, autorizaciones y pacientes</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <x-icono nombre="check_circle" class="mt-0.5 text-base text-hu-azul" relleno />
                                <span>Paneles de Cirujanos, Anestesistas y Dirección médica</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <x-icono nombre="check_circle" class="mt-0.5 text-base text-hu-azul" relleno />
                                <span>Administración de usuarios, catálogos, precios y auditoría</span>
                            </li>
                        </ul>
                    </div>
                </div>

                <div class="border-t border-hu-gris-suave/60 bg-hu-gris-tenue/30 px-6 py-4 sm:px-8">
                    <x-boton :href="route('login')" variante="secundario" class="w-full justify-center" icono="arrow_forward">
                        Ingresar como personal
                    </x-boton>
                </div>
            </section>

        </div>
    </main>

    {{-- Pie institucional --}}
    <footer class="border-t border-hu-gris-suave/70 bg-white px-6 py-4 text-center text-xs text-hu-gris-medio">
        StartMed · Gestión de cirugías · Hospital Universitario — Universidad Nacional de Cuyo
    </footer>

</div>

</body>
</html>
