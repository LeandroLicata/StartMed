/*
 * Barra lateral en pantallas chicas: abrirla y cerrarla. En escritorio la
 * barra es estatica y esto no hace nada.
 */
const barra = document.getElementById('barra-lateral');
const fondo = document.getElementById('fondo-menu');
const abrir = document.getElementById('abrir-menu');

if (barra && fondo && abrir) {
    const mostrar = (visible) => {
        barra.classList.toggle('-translate-x-full', !visible);
        fondo.classList.toggle('hidden', !visible);
        abrir.setAttribute('aria-expanded', String(visible));
    };

    abrir.addEventListener('click', () => mostrar(true));

    document
        .querySelectorAll('[data-cerrar-menu]')
        .forEach((el) => el.addEventListener('click', () => mostrar(false)));

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') mostrar(false);
    });
}

/*
 * Confirmacion antes de una accion destructiva, en reemplazo del confirm() del
 * navegador. Un formulario la pide declarando sus textos:
 *
 *     <form method="POST" action="..."
 *           data-confirmar="Se puede reactivar despues."
 *           data-confirmar-titulo="Dar de baja «Hemograma»"
 *           data-confirmar-accion="Dar de baja">
 *
 * <dialog> ya resuelve foco, Escape y fondo inerte, asi que aca solo queda
 * mover el texto y volver a enviar el formulario si el usuario acepta.
 */
const dialogo = document.getElementById('dialogo-confirmar');

if (dialogo && typeof dialogo.showModal === 'function') {
    const titulo = dialogo.querySelector('#dialogo-confirmar-titulo');
    const detalle = dialogo.querySelector('[data-dialogo-detalle]');
    const aceptar = dialogo.querySelector('[data-dialogo-aceptar]');
    const cancelar = dialogo.querySelector('[data-dialogo-cancelar]');

    let pendiente = null;

    document.addEventListener('submit', (e) => {
        const formulario = e.target;

        // `confirmado` lo ponemos nosotros al reenviar: evita el bucle.
        if (!formulario.dataset.confirmar || formulario.dataset.confirmado) {
            return;
        }

        e.preventDefault();
        pendiente = formulario;

        titulo.textContent = formulario.dataset.confirmarTitulo ?? '¿Confirmás la acción?';
        detalle.textContent = formulario.dataset.confirmar;
        aceptar.textContent = formulario.dataset.confirmarAccion ?? 'Confirmar';

        dialogo.showModal();
        cancelar.focus();
    });

    aceptar.addEventListener('click', () => {
        const formulario = pendiente;
        dialogo.close();

        if (formulario) {
            formulario.dataset.confirmado = '1';
            formulario.requestSubmit();
        }
    });

    cancelar.addEventListener('click', () => dialogo.close());

    // Cubre tambien el cierre con Escape, que no pasa por el boton.
    dialogo.addEventListener('close', () => {
        pendiente = null;
    });

    // Click en el fondo oscuro: el target es el propio <dialog>.
    dialogo.addEventListener('click', (e) => {
        if (e.target === dialogo) dialogo.close();
    });
}

/*
 * Asistente de uso (components/asistente.blade.php). El historial vive en
 * sessionStorage y viaja entero en cada pedido: el servidor no guarda nada.
 * La respuesta llega en streaming como texto plano y se pinta con
 * textContent, nunca como HTML, asi que lo que devuelva el modelo no puede
 * inyectar marcado en la pagina.
 */
const asistente = document.getElementById('asistente');

if (asistente) {
    const panel = document.getElementById('asistente-panel');
    const abrirAsistente = document.getElementById('asistente-abrir');
    const lista = document.getElementById('asistente-mensajes');
    const formulario = document.getElementById('asistente-form');
    const texto = document.getElementById('asistente-texto');
    const enviar = formulario.querySelector('button[type="submit"]');
    const botonAudio = document.getElementById('asistente-audio');
    const barraGrabando = document.getElementById('asistente-grabando');
    const tiempoGrabacion = document.getElementById('asistente-tiempo');
    const cancelarAudio = asistente.querySelector('[data-asistente-cancelar-audio]');
    const botonTts = asistente.querySelector('[data-asistente-tts]');
    const { url, token, clave, bienvenida } = asistente.dataset;
    const maxMensajes = Number(asistente.dataset.maxMensajes) || 20;
    const maxAudioSegundos = Number(asistente.dataset.maxAudioSegundos) || 30;

    const GENERICO = 'No pude responder ahora. Probá de nuevo en un rato.';

    // Los errores de Laravel llegan como JSON; los del asistente, como texto.
    const ERRORES = {
        401: 'Tu sesión terminó. Recargá la página para seguir.',
        419: 'La página estuvo abierta mucho tiempo. Recargá la página para seguir.',
        422: 'No pude procesar ese mensaje. Probá escribirlo más corto o empezá una conversación nueva.',
    };

    class ErrorAsistente extends Error {}

    const soportaTts = 'speechSynthesis' in window && typeof SpeechSynthesisUtterance === 'function';
    const soportaAudio = Boolean(navigator.mediaDevices?.getUserMedia) && typeof MediaRecorder === 'function';
    const claveTts = `${clave}:tts`;

    let ttsAutomatico = false;
    let botonHablando = null;

    if (soportaTts) {
        try {
            ttsAutomatico = sessionStorage.getItem(claveTts) === '1';
        } catch {
            ttsAutomatico = false;
        }
    } else if (botonTts) {
        botonTts.hidden = true;
    }

    if (!soportaAudio && botonAudio) {
        botonAudio.hidden = true;
    }

    const actualizarBotonTts = () => {
        if (!botonTts) return;

        botonTts.setAttribute('aria-pressed', String(ttsAutomatico));
        const etiqueta = ttsAutomatico ? 'Desactivar lectura en voz alta' : 'Activar lectura en voz alta';
        botonTts.title = etiqueta;
        botonTts.setAttribute('aria-label', etiqueta);
        botonTts.classList.toggle('text-hu-dorado', ttsAutomatico);
        botonTts.classList.toggle('text-white/70', !ttsAutomatico);

        const icono = botonTts.querySelector('.material-symbols-rounded');
        if (icono) icono.textContent = ttsAutomatico ? 'volume_up' : 'volume_off';
    };

    const marcarBotonHablar = (boton, hablando) => {
        if (!boton) return;

        const icono = boton.querySelector('.material-symbols-rounded');
        const etiqueta = boton.querySelector('[data-etiqueta-tts]');
        if (icono) icono.textContent = hablando ? 'stop' : 'volume_up';
        if (etiqueta) etiqueta.textContent = hablando ? 'Detener' : 'Escuchar';
        boton.setAttribute('aria-pressed', String(hablando));
    };

    const detenerLectura = () => {
        if (!soportaTts) return;

        window.speechSynthesis.cancel();
        marcarBotonHablar(botonHablando, false);
        botonHablando = null;
    };

    const vozEspanol = () => {
        const voces = window.speechSynthesis.getVoices();
        return voces.find((v) => /^es[-_](AR|419|UY)/i.test(v.lang))
            ?? voces.find((v) => /^es/i.test(v.lang))
            ?? null;
    };

    const hablar = (contenido, boton = null) => {
        if (!soportaTts || !contenido) return;

        const yaEstaba = boton && botonHablando === boton;
        detenerLectura();

        if (yaEstaba) return;

        const locucion = new SpeechSynthesisUtterance(contenido);
        locucion.lang = 'es-AR';
        const voz = vozEspanol();
        if (voz) locucion.voice = voz;

        botonHablando = boton;
        marcarBotonHablar(boton, true);

        const limpiar = () => {
            if (botonHablando === boton) {
                marcarBotonHablar(boton, false);
                botonHablando = null;
            }
        };

        locucion.onend = limpiar;
        locucion.onerror = limpiar;

        window.speechSynthesis.speak(locucion);
    };

    actualizarBotonTts();

    const leer = () => {
        try {
            const guardado = JSON.parse(sessionStorage.getItem(clave) ?? '[]');
            return Array.isArray(guardado) ? guardado : [];
        } catch {
            return [];
        }
    };

    const guardar = () => {
        try {
            sessionStorage.setItem(clave, JSON.stringify(mensajes));
        } catch {
            // Sin storage (navegacion privada estricta): la charla dura lo que la pagina.
        }
    };

    let mensajes = leer();

    const bajar = () => {
        lista.scrollTop = lista.scrollHeight;
    };

    /*
     * Botones «Ir a …». data-destinos es una lista blanca que arma el servidor
     * (DestinosAsistente): pantallas a las que este usuario puede entrar. Se
     * ofrece un boton por cada direccion de la lista que aparezca en la
     * respuesta; lo que el modelo invente no esta en la lista y no genera nada.
     */
    const destinos = (() => {
        try {
            const lista = JSON.parse(asistente.dataset.destinos ?? '{}');
            return lista && typeof lista === 'object' && !Array.isArray(lista) ? lista : {};
        } catch {
            return {};
        }
    })();

    const MAX_BOTONES = 3;
    const claveAbierto = `${clave}:abierto`;

    const escapar = (literal) => literal.replace(/[.*+?^$()|[\]\\{}]/g, '\\$&');

    // La direccion tiene que estar entera: /admin no matchea dentro de /admin/usuarios.
    const patronDe = (direccion) => new RegExp('(^|[^\\w/])' + escapar(direccion) + '(?![\\w/-])');

    const destinosEn = (contenido) => Object.keys(destinos)
        .map((direccion) => ({ direccion, posicion: contenido.search(patronDe(direccion)) }))
        .filter(({ direccion, posicion }) => posicion >= 0 && direccion !== window.location.pathname)
        .sort((a, b) => a.posicion - b.posicion)
        .slice(0, MAX_BOTONES)
        .map(({ direccion }) => direccion);

    const agregarBotones = (parrafo, contenido) => {
        const encontrados = destinosEn(contenido);

        if (encontrados.length === 0) return;

        const fila = document.createElement('div');
        fila.className = 'flex max-w-[85%] flex-wrap gap-1.5';

        encontrados.forEach((direccion) => {
            const enlace = document.createElement('a');
            enlace.href = direccion;
            enlace.className = 'inline-flex items-center gap-0.5 rounded-full border border-hu-azul/30 bg-white py-1 pl-3 pr-2 '
                + 'text-xs font-semibold text-hu-azul transition-colors hover:border-hu-dorado hover:bg-hu-azul-tenue';
            enlace.textContent = `Ir a ${destinos[direccion]}`;

            const flecha = document.createElement('span');
            flecha.className = 'material-symbols-rounded text-base';
            flecha.setAttribute('aria-hidden', 'true');
            flecha.textContent = 'chevron_right';
            enlace.append(flecha);

            // Al llegar a la otra pantalla, el panel se reabre con la charla.
            enlace.addEventListener('click', () => {
                try {
                    sessionStorage.setItem(claveAbierto, '1');
                } catch {
                    // Sin storage el panel simplemente arranca cerrado.
                }
            });

            fila.append(enlace);
        });

        parrafo.after(fila);
        bajar();
    };

    const agregarBotonEscuchar = (parrafo, contenido) => {
        if (!soportaTts || !contenido) return null;

        const boton = document.createElement('button');
        boton.type = 'button';
        boton.setAttribute('aria-pressed', 'false');
        boton.className = 'inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-medium '
            + 'text-hu-gris-medio transition-colors hover:bg-hu-azul-tenue hover:text-hu-azul';

        const icono = document.createElement('span');
        icono.className = 'material-symbols-rounded text-sm';
        icono.setAttribute('aria-hidden', 'true');
        icono.textContent = 'volume_up';

        const etiqueta = document.createElement('span');
        etiqueta.dataset.etiquetaTts = '';
        etiqueta.textContent = 'Escuchar';

        boton.append(icono, etiqueta);
        boton.addEventListener('click', () => hablar(contenido, boton));

        parrafo.after(boton);
        bajar();

        return boton;
    };

    const burbuja = (rol, contenido, error = false) => {
        const item = document.createElement('li');
        item.className = rol === 'usuario' ? 'flex justify-end' : 'flex flex-col items-start gap-1.5';

        const parrafo = document.createElement('p');
        parrafo.className = rol === 'usuario'
            ? 'max-w-[85%] whitespace-pre-line rounded-2xl rounded-br-sm bg-hu-azul px-3 py-2 text-sm text-white'
            : error
                ? 'max-w-[85%] whitespace-pre-line rounded-2xl rounded-bl-sm bg-red-50 px-3 py-2 text-sm text-red-700'
                : 'max-w-[85%] whitespace-pre-line rounded-2xl rounded-bl-sm bg-hu-gris-tenue px-3 py-2 text-sm text-hu-gris';
        parrafo.textContent = contenido;

        item.append(parrafo);
        lista.append(item);
        bajar();

        return parrafo;
    };

    const pintar = () => {
        detenerLectura();
        lista.replaceChildren();
        const bienvenidaParrafo = burbuja('asistente', bienvenida);
        agregarBotonEscuchar(bienvenidaParrafo, bienvenida);
        mensajes.forEach((mensaje) => {
            const parrafo = burbuja(mensaje.rol, mensaje.texto);

            if (mensaje.rol === 'asistente') {
                agregarBotonEscuchar(parrafo, mensaje.texto);
                agregarBotones(parrafo, mensaje.texto);
            }
        });
    };

    const mostrarAsistente = (visible) => {
        panel.hidden = !visible;
        abrirAsistente.setAttribute('aria-expanded', String(visible));

        if (!visible) {
            detenerLectura();
        } else {
            bajar();
            texto.focus();
        }
    };

    // Lo que viaja: los ultimos turnos, empezando siempre por el usuario.
    const historial = (listaMensajes = mensajes) => {
        let recorte = listaMensajes.slice(-maxMensajes);

        while (recorte.length > 0 && recorte[0].rol !== 'usuario') {
            recorte = recorte.slice(1);
        }

        return recorte;
    };

    const bloquearControles = (bloqueado) => {
        enviar.disabled = bloqueado;
        if (botonAudio) botonAudio.disabled = bloqueado;
    };

    const leerTranscripcion = (pedido) => {
        const crudo = pedido.headers.get('X-Asistente-Transcripcion');

        if (!crudo) return null;

        try {
            return decodeURIComponent(crudo).trim() || null;
        } catch {
            return null;
        }
    };

    const enviarAlAsistente = async ({ cuerpo, etiquetaUsuario, textoHistorial, leerSiTts = true }) => {
        detenerLectura();
        bloquearControles(true);
        const pregunta = burbuja('usuario', etiquetaUsuario);
        const respuesta = burbuja('asistente', '…');
        let textoUsuario = textoHistorial;

        try {
            const pedido = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    // JSON para que Laravel conteste 401/419/422 sin redirigir.
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': token,
                },
                body: JSON.stringify(cuerpo),
            });

            if (!pedido.ok) {
                const esTexto = (pedido.headers.get('Content-Type') ?? '').startsWith('text/plain');
                const detalle = esTexto ? (await pedido.text()).trim() : '';

                throw new ErrorAsistente(ERRORES[pedido.status] ?? (detalle || GENERICO));
            }

            // En un mensaje de voz, lo que entendio el modelo: reemplaza a la
            // etiqueta en la burbuja y en el historial, para que la repregunta
            // siguiente tenga contexto. Si no vino, queda la etiqueta.
            const transcripcion = leerTranscripcion(pedido);

            if (transcripcion) {
                pregunta.textContent = `🎤 ${transcripcion}`;
                textoUsuario = transcripcion;
            }

            const lector = pedido.body.getReader();
            const decodificador = new TextDecoder();
            let acumulado = '';

            for (;;) {
                const { done, value } = await lector.read();

                if (done) break;

                acumulado += decodificador.decode(value, { stream: true });
                respuesta.textContent = acumulado;
                bajar();
            }

            acumulado = (acumulado + decodificador.decode()).trim() || GENERICO;
            respuesta.textContent = acumulado;
            mensajes.push({ rol: 'usuario', texto: textoUsuario });
            mensajes.push({ rol: 'asistente', texto: acumulado });

            const botonEscuchar = agregarBotonEscuchar(respuesta, acumulado);
            agregarBotones(respuesta, acumulado);

            if (leerSiTts && ttsAutomatico) {
                hablar(acumulado, botonEscuchar);
            }
        } catch (error) {
            respuesta.parentElement.remove();
            burbuja('asistente', error instanceof ErrorAsistente ? error.message : GENERICO, true);
        } finally {
            guardar();
            bloquearControles(false);
            texto.focus();
        }
    };

    const preguntar = (pregunta) => {
        const historialConPregunta = historial([...mensajes, { rol: 'usuario', texto: pregunta }]);

        return enviarAlAsistente({
            cuerpo: { mensajes: historialConPregunta },
            etiquetaUsuario: pregunta,
            textoHistorial: pregunta,
        });
    };

    const preguntarAudio = (mimeType, datos, segundos) => {
        const etiqueta = `Mensaje de voz (${segundos}s)`;

        return enviarAlAsistente({
            cuerpo: {
                mensajes: historial(mensajes),
                audio: { mime_type: mimeType, datos },
            },
            etiquetaUsuario: `🎤 ${etiqueta}`,
            textoHistorial: etiqueta,
        });
    };

    // --- Grabacion de audio (MediaRecorder) -----------------------------------
    let grabador = null;
    let streamAudio = null;
    let fragmentosAudio = [];
    let timerGrabacion = null;
    let segundosGrabados = 0;
    let grabacionCancelada = false;

    const formatearTiempo = (seg) => `${Math.floor(seg / 60)}:${String(seg % 60).padStart(2, '0')}`;

    const elegirMimeAudio = () => {
        const candidatos = [
            'audio/webm;codecs=opus',
            'audio/webm',
            'audio/ogg;codecs=opus',
            'audio/mp4',
        ];

        return candidatos.find((tipo) => MediaRecorder.isTypeSupported(tipo)) ?? '';
    };

    const actualizarUiGrabacion = (grabando) => {
        if (barraGrabando) barraGrabando.hidden = !grabando;
        if (!botonAudio) return;

        const icono = botonAudio.querySelector('.material-symbols-rounded');
        if (icono) icono.textContent = grabando ? 'stop' : 'mic';

        const etiqueta = grabando ? 'Detener y enviar audio' : 'Grabar mensaje de voz';
        botonAudio.title = etiqueta;
        botonAudio.setAttribute('aria-label', etiqueta);
        botonAudio.classList.toggle('bg-red-600', grabando);
        botonAudio.classList.toggle('text-white', grabando);
        botonAudio.classList.toggle('border-red-600', grabando);
        botonAudio.classList.toggle('bg-white', !grabando);
        botonAudio.classList.toggle('text-hu-azul', !grabando);
        botonAudio.classList.toggle('border-hu-gris-suave', !grabando);
        enviar.disabled = grabando;
    };

    const limpiarGrabacion = () => {
        if (timerGrabacion) {
            clearInterval(timerGrabacion);
            timerGrabacion = null;
        }
        if (streamAudio) {
            streamAudio.getTracks().forEach((track) => track.stop());
            streamAudio = null;
        }
        grabador = null;
        fragmentosAudio = [];
        actualizarUiGrabacion(false);
    };

    const blobABase64 = (blob) => new Promise((resolve, reject) => {
        const lector = new FileReader();
        lector.onloadend = () => {
            const resultado = String(lector.result ?? '');
            const coma = resultado.indexOf(',');
            resolve(coma >= 0 ? resultado.slice(coma + 1) : resultado);
        };
        lector.onerror = () => reject(new Error('No pude leer el audio grabado.'));
        lector.readAsDataURL(blob);
    });

    const iniciarGrabacion = async () => {
        detenerLectura();

        try {
            streamAudio = await navigator.mediaDevices.getUserMedia({ audio: true });
        } catch {
            burbuja('asistente', 'No pude acceder al micrófono. Revisá los permisos del navegador.', true);
            return;
        }

        const mime = elegirMimeAudio();
        fragmentosAudio = [];
        segundosGrabados = 0;
        grabacionCancelada = false;

        try {
            grabador = mime ? new MediaRecorder(streamAudio, { mimeType: mime }) : new MediaRecorder(streamAudio);
        } catch {
            limpiarGrabacion();
            burbuja('asistente', 'Tu navegador no pudo iniciar la grabación de audio.', true);
            return;
        }

        grabador.addEventListener('dataavailable', (e) => {
            if (e.data && e.data.size > 0) fragmentosAudio.push(e.data);
        });

        grabador.addEventListener('stop', async () => {
            const cancelada = grabacionCancelada;
            const duracion = Math.max(1, segundosGrabados);
            const mimeFinal = (grabador?.mimeType || mime || 'audio/webm').split(';')[0];
            const blob = new Blob(fragmentosAudio, { type: mimeFinal });

            limpiarGrabacion();

            if (cancelada || blob.size === 0) return;

            try {
                const base64 = await blobABase64(blob);
                await preguntarAudio(mimeFinal, base64, duracion);
            } catch {
                burbuja('asistente', 'No pude procesar el audio grabado. Probá de nuevo.', true);
            }
        });

        grabador.start();
        actualizarUiGrabacion(true);
        if (tiempoGrabacion) tiempoGrabacion.textContent = formatearTiempo(0);

        timerGrabacion = setInterval(() => {
            segundosGrabados += 1;
            if (tiempoGrabacion) tiempoGrabacion.textContent = formatearTiempo(segundosGrabados);

            if (segundosGrabados >= maxAudioSegundos && grabador?.state === 'recording') {
                grabador.stop();
            }
        }, 1000);
    };

    if (botonAudio && soportaAudio) {
        botonAudio.addEventListener('click', () => {
            if (grabador?.state === 'recording') {
                grabador.stop();
            } else if (!enviar.disabled) {
                iniciarGrabacion();
            }
        });
    }

    if (cancelarAudio) {
        cancelarAudio.addEventListener('click', () => {
            if (grabador?.state === 'recording') {
                grabacionCancelada = true;
                grabador.stop();
            } else {
                limpiarGrabacion();
            }
        });
    }

    if (botonTts && soportaTts) {
        botonTts.addEventListener('click', () => {
            ttsAutomatico = !ttsAutomatico;
            if (!ttsAutomatico) detenerLectura();

            try {
                sessionStorage.setItem(claveTts, ttsAutomatico ? '1' : '0');
            } catch {
                // Sin storage, queda solo para esta pagina.
            }

            actualizarBotonTts();
        });
    }

    abrirAsistente.addEventListener('click', () => mostrarAsistente(panel.hidden));
    asistente.querySelector('[data-asistente-cerrar]').addEventListener('click', () => {
        if (grabador?.state === 'recording') {
            grabacionCancelada = true;
            grabador.stop();
        }
        mostrarAsistente(false);
    });

    asistente.querySelector('[data-asistente-reiniciar]').addEventListener('click', () => {
        if (grabador?.state === 'recording') {
            grabacionCancelada = true;
            grabador.stop();
        }
        mensajes = [];
        guardar();
        pintar();
        texto.focus();
    });

    formulario.addEventListener('submit', (e) => {
        e.preventDefault();
        const pregunta = texto.value.trim();

        if (!pregunta || enviar.disabled) return;

        texto.value = '';
        preguntar(pregunta);
    });

    // Enter envia; Shift+Enter baja de linea.
    texto.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
            e.preventDefault();
            formulario.requestSubmit();
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !panel.hidden) mostrarAsistente(false);
    });

    pintar();

    // Se llego aca desde un boton «Ir a …»: el panel sigue abierto.
    try {
        if (sessionStorage.getItem(claveAbierto) === '1') {
            sessionStorage.removeItem(claveAbierto);
            mostrarAsistente(true);
        }
    } catch {
        // Sin storage, arranca cerrado.
    }
}
