<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>StartMed · Hospital Universitario</title>

    <link rel="icon" href="{{ asset('favicon.png') }}" type="image/png">

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    {{-- Velos fotográficos direccionales del Home (vertical en móvil, horizontal en escritorio). --}}
    <style>
        .home-scrim-hero {
            background: linear-gradient(
                180deg,
                rgba(0, 29, 56, 0.90) 0%,
                rgba(0, 44, 82, 0.84) 58%,
                rgba(0, 29, 56, 0.92) 100%
            );
        }

        .home-scrim-paciente {
            background: linear-gradient(
                180deg,
                rgba(251, 248, 241, 0.94) 0%,
                rgba(251, 248, 241, 0.88) 100%
            );
        }

        .home-scrim-personal {
            background: linear-gradient(
                180deg,
                rgba(246, 249, 252, 0.94) 0%,
                rgba(246, 249, 252, 0.88) 100%
            );
        }

        @media (min-width: 1024px) {
            .home-scrim-hero {
                background: linear-gradient(
                    90deg,
                    rgba(0, 29, 56, 0.96) 0%,
                    rgba(0, 44, 82, 0.90) 34%,
                    rgba(0, 55, 100, 0.62) 52%,
                    rgba(0, 44, 82, 0.18) 70%,
                    rgba(0, 29, 56, 0.08) 100%
                );
            }

            .home-scrim-paciente {
                background: linear-gradient(
                    90deg,
                    rgba(251, 248, 241, 0.98) 0%,
                    rgba(251, 248, 241, 0.96) 43%,
                    rgba(251, 248, 241, 0.78) 56%,
                    rgba(251, 248, 241, 0.10) 71%,
                    rgba(251, 248, 241, 0) 86%
                );
            }

            .home-scrim-personal {
                background: linear-gradient(
                    90deg,
                    rgba(246, 249, 252, 0.98) 0%,
                    rgba(246, 249, 252, 0.96) 42%,
                    rgba(246, 249, 252, 0.78) 54%,
                    rgba(246, 249, 252, 0.10) 68%,
                    rgba(246, 249, 252, 0) 82%
                );
            }
        }
    </style>
</head>
<body class="min-h-screen bg-white text-hu-gris">

@php
    $direccionHospital = config('portal.direccion_hospital') ?: 'Paso de los Andes 3051, Ciudad de Mendoza';
@endphp

<div class="flex min-h-screen flex-col">

    {{-- Cabecera institucional limpia --}}
    <header class="shrink-0 border-b border-hu-gris-suave/70 bg-white">
        <div class="flex h-16 items-center px-5 sm:px-10 lg:h-[68px] lg:px-[72px]">
            <a href="{{ route('inicio') }}" class="inline-flex items-center gap-4">
                <img
                    src="{{ asset('img/logo-hu.svg') }}"
                    alt="Hospital Universitario"
                    class="h-8 w-auto sm:h-9"
                >
                <span class="h-5 w-px bg-hu-gris-suave" aria-hidden="true"></span>
                <span class="titulo-corto text-[13px] tracking-[0.1em] text-hu-azul">StartMed</span>
            </a>
        </div>
    </header>

    {{-- Hero panorámico con fotografía de quirófano --}}
    <section class="relative shrink-0 overflow-hidden bg-[#002342] lg:h-[432px]">
        <img
            src="{{ asset('img/home/hero-quirofano.jpg') }}"
            alt=""
            aria-hidden="true"
            class="pointer-events-none absolute inset-0 h-full w-full object-cover object-[75%_50%] lg:object-[62%_54%]"
        >
        <div class="home-scrim-hero pointer-events-none absolute inset-0" aria-hidden="true"></div>

        <div class="relative z-10 flex h-full max-w-[760px] flex-col justify-center px-5 py-10 sm:px-10 sm:py-12 lg:px-[72px] lg:py-0">
            <p class="mb-4 inline-flex items-center gap-2.5 text-[11px] font-semibold uppercase tracking-[0.18em] text-[#E8CF9F]">
                <span class="h-0.5 w-5.5 bg-hu-dorado" aria-hidden="true"></span>
                Gestión quirúrgica
            </p>

            <h1 class="mb-4 text-3xl font-black leading-[1.09] tracking-[-0.02em] text-white drop-shadow-[0_2px_18px_rgba(0,20,40,0.35)] sm:text-4xl lg:text-[44px]">
                Gestión de cirugías del<br class="hidden sm:inline"> Hospital Universitario.
            </h1>

            <p class="mb-7 max-w-[540px] text-sm leading-relaxed text-white/90 sm:text-[15.5px]">
                Un espacio claro y seguro para acompañar al paciente en su preparación prequirúrgica
                y coordinar quirófanos, estudios y autorizaciones.
            </p>

            <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center sm:gap-3.5">
                <a
                    href="{{ route('portal.ingresar') }}"
                    class="inline-flex items-center justify-center gap-2.5 rounded-full bg-hu-dorado px-7 py-3.5 text-sm font-semibold text-[#002140] shadow-[0_8px_22px_rgba(0,21,43,0.32)] transition-colors hover:bg-[#d4b27d]"
                >
                    Ingresar como paciente
                    <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                </a>

                <a
                    href="{{ route('login') }}"
                    class="inline-flex items-center justify-center gap-2.5 rounded-full border-[1.5px] border-white/75 bg-[#00203E]/45 px-6 py-3 text-sm font-semibold text-white backdrop-blur-xs transition-colors hover:border-white hover:bg-white/15"
                >
                    Ingresar como personal
                    <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                </a>
            </div>
        </div>
    </section>

    {{-- Columnas editoriales de ambos portales --}}
    <main class="grid flex-1 lg:min-h-[338px] lg:grid-cols-2">

        {{-- Portal del paciente --}}
        <section class="relative flex flex-col justify-between overflow-hidden border-b border-[#E2DDD2] bg-[#FAF6EE] px-5 py-7 sm:px-10 lg:border-r lg:border-b-0 lg:py-7 lg:pr-10 lg:pl-[64px]">
            <img
                src="{{ asset('img/home/portal-paciente.jpg') }}"
                alt=""
                aria-hidden="true"
                class="pointer-events-none absolute inset-0 h-full w-full object-cover object-[86%_22%]"
            >
            <div class="home-scrim-paciente pointer-events-none absolute inset-0" aria-hidden="true"></div>

            <div class="relative z-10 flex h-full flex-col justify-between lg:max-w-[348px]">
                <div>
                    <div class="mb-4 border-b border-hu-dorado/35 pb-2.5">
                        <h2 class="mb-0.5 text-[11.5px] font-black uppercase tracking-[0.14em] text-[#8A6833]">
                            Portal del paciente
                        </h2>
                        <p class="text-xs font-semibold text-[#6E7075]">
                            Ingreso con DNI y enlace por correo
                        </p>
                    </div>

                    <ol class="space-y-3.5">
                        <li class="grid grid-cols-[28px_1fr] items-baseline gap-2">
                            <span class="text-xs font-black tracking-wide text-[#B48D52]">01</span>
                            <div>
                                <p class="mb-0.5 text-[13px] font-semibold leading-snug text-[#162130]">
                                    Fecha, equipo e indicaciones de preparación
                                </p>
                                <p class="text-xs leading-relaxed text-[#4D535B]">
                                    Confirmá asistencia y revisá pautas de ayuno e higiene desde tu celular.
                                </p>
                            </div>
                        </li>

                        <li class="grid grid-cols-[28px_1fr] items-baseline gap-2">
                            <span class="text-xs font-black tracking-wide text-[#B48D52]">02</span>
                            <div>
                                <p class="mb-0.5 text-[13px] font-semibold leading-snug text-[#162130]">
                                    Carga digital de estudios prequirúrgicos
                                </p>
                                <p class="text-xs leading-relaxed text-[#4D535B]">
                                    Subí resultados en PDF o imagen para revisión previa al turno.
                                </p>
                            </div>
                        </li>

                        <li class="grid grid-cols-[28px_1fr] items-baseline gap-2">
                            <span class="text-xs font-black tracking-wide text-[#B48D52]">03</span>
                            <div>
                                <p class="mb-0.5 text-[13px] font-semibold leading-snug text-[#162130]">
                                    Cuestionario preanestésico y consentimiento
                                </p>
                                <p class="text-xs leading-relaxed text-[#4D535B]">
                                    Completá los pasos previos online con trazabilidad y resguardo.
                                </p>
                            </div>
                        </li>
                    </ol>
                </div>

                <a
                    href="{{ route('portal.ingresar') }}"
                    class="mt-5 inline-flex w-fit items-center gap-2 text-[13px] font-semibold text-hu-azul transition-colors hover:text-hu-azul-claro"
                >
                    Ir al Portal del Paciente
                    <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                </a>
            </div>
        </section>

        {{-- Portal del personal --}}
        <section class="relative flex flex-col justify-between overflow-hidden bg-[#F4F8FB] px-5 py-7 sm:px-10 lg:py-7 lg:pr-10 lg:pl-[48px]">
            <img
                src="{{ asset('img/home/portal-personal.jpg') }}"
                alt=""
                aria-hidden="true"
                class="pointer-events-none absolute inset-0 h-full w-full object-cover object-[92%_18%]"
            >
            <div class="home-scrim-personal pointer-events-none absolute inset-0" aria-hidden="true"></div>

            <div class="relative z-10 flex h-full flex-col justify-between lg:max-w-[366px]">
                <div>
                    <div class="mb-4 border-b border-hu-azul/12 pb-2.5">
                        <h2 class="mb-0.5 text-[11.5px] font-black uppercase tracking-[0.14em] text-hu-azul">
                            Portal del personal
                        </h2>
                        <p class="text-xs font-semibold text-[#6E7075]">
                            Usuario institucional
                        </p>
                    </div>

                    <ol class="space-y-3.5">
                        <li class="grid grid-cols-[28px_1fr] items-baseline gap-2">
                            <span class="text-xs font-black tracking-wide text-hu-azul">01</span>
                            <div>
                                <p class="mb-0.5 text-[13px] font-semibold leading-snug text-[#162130]">
                                    Programación de quirófanos y autorizaciones
                                </p>
                                <p class="text-xs leading-relaxed text-[#4D535B]">
                                    Agenda, obras sociales, pedidos de materiales, hemoderivados e hisopados.
                                </p>
                            </div>
                        </li>

                        <li class="grid grid-cols-[28px_1fr] items-baseline gap-2">
                            <span class="text-xs font-black tracking-wide text-hu-azul">02</span>
                            <div>
                                <p class="mb-0.5 text-[13px] font-semibold leading-snug text-[#162130]">
                                    Paneles clínicos especializados
                                </p>
                                <p class="text-xs leading-relaxed text-[#4D535B]">
                                    Vistas dedicadas para Cirujanos, Anestesistas y Dirección médica.
                                </p>
                            </div>
                        </li>

                        <li class="grid grid-cols-[28px_1fr] items-baseline gap-2">
                            <span class="text-xs font-black tracking-wide text-hu-azul">03</span>
                            <div>
                                <p class="mb-0.5 text-[13px] font-semibold leading-snug text-[#162130]">
                                    Administración, catálogos y auditoría
                                </p>
                                <p class="text-xs leading-relaxed text-[#4D535B]">
                                    Control de usuarios, plantillas de consentimientos, precios y trazabilidad.
                                </p>
                            </div>
                        </li>
                    </ol>
                </div>

                <a
                    href="{{ route('login') }}"
                    class="mt-5 inline-flex w-fit items-center gap-2 text-[13px] font-semibold text-hu-azul transition-colors hover:text-hu-azul-claro"
                >
                    Ir al Portal del Personal
                    <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                </a>
            </div>
        </section>

    </main>

    {{-- Pie institucional --}}
    <footer class="shrink-0 border-t border-[#E2E5EA] bg-white px-5 py-4 sm:px-10 lg:px-[72px]">
        <div class="flex flex-col gap-2.5 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-hu-gris">
                <span class="font-semibold text-hu-azul">Hospital Universitario</span>
                <span class="size-1 rounded-full bg-hu-dorado" aria-hidden="true"></span>
                <span>Universidad Nacional de Cuyo</span>
                <span class="hidden size-1 rounded-full bg-hu-dorado sm:inline-block" aria-hidden="true"></span>
                <span class="inline-flex items-center gap-1.5 text-[#6B6B6E]">
                    <svg class="size-3.5 shrink-0 text-hu-dorado" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                    {{ $direccionHospital }}
                </span>
            </div>

            <p class="text-xs text-[#6B6B6E] lg:text-right">
                ¿Te gustó nuestro trabajo?
                <a
                    href="https://leandrolicata.github.io/startmed-enlaces/"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-1 font-semibold text-hu-azul underline decoration-hu-dorado/80 underline-offset-4 transition-colors hover:text-hu-azul-claro hover:decoration-hu-azul"
                >
                    Hacé clic acá para ver nuestro perfil
                    <svg class="size-3 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                </a>
            </p>
        </div>
    </footer>

</div>

</body>
</html>
