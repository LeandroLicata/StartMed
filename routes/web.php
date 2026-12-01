<?php

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\AuditoriaController;
use App\Http\Controllers\Admin\CatalogoController;
use App\Http\Controllers\Admin\ConsentimientoController;
use App\Http\Controllers\Admin\CuestionarioController;
use App\Http\Controllers\Admin\PersonaController;
use App\Http\Controllers\Admin\PrecioController;
use App\Http\Controllers\Admin\UsuarioController;
use App\Http\Controllers\AgendaController;
use App\Http\Controllers\AnestesistaController;
use App\Http\Controllers\AsistenteController;
use App\Http\Controllers\Auth\DobleFactorController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\CirugiaController;
use App\Http\Controllers\CirugiaCreacionController;
use App\Http\Controllers\CirujanoController;
use App\Http\Controllers\CoberturaPersonaController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DireccionController;
use App\Http\Controllers\PacienteController;
use App\Http\Controllers\Portal\AccesoController as PortalAccesoController;
use App\Http\Controllers\Portal\AsistenciaController as PortalAsistenciaController;
use App\Http\Controllers\Portal\CambioEmailController as PortalCambioEmailController;
use App\Http\Controllers\Portal\CirugiaController as PortalCirugiaController;
use App\Http\Controllers\Portal\ConsentimientoController as PortalConsentimientoController;
use App\Http\Controllers\Portal\ContactoController as PortalContactoController;
use App\Http\Controllers\Portal\DemoController as PortalDemoController;
use App\Http\Controllers\Portal\EstudioController as PortalEstudioController;
use App\Http\Controllers\Portal\PerfilController as PortalPerfilController;
use App\Http\Controllers\Portal\PreanestesicaController as PortalPreanestesicaController;
use App\Http\Controllers\PortalPacienteController;
use App\Http\Controllers\SeguridadController;
use Illuminate\Support\Facades\Route;

/*
 * Punto de entrada:
 * - Con sesion de staff, redirige al panel de su rol (o a sin-acceso si no tiene).
 * - Sin ella, muestra el home para elegir entre los dos portales.
 *
 * No mira la sesion del paciente, y no por olvido: SesionPorArea elige la
 * cookie por URL y '/' no es del portal, asi que aca esa sesion no existe. Un
 * paciente que ya entro ve el home y «Ingresar como paciente» lo deja en su
 * portal, porque /portal/ingresar redirige a quien ya tiene sesion.
 */
Route::get('/', function () {
    if ($usuario = auth('web')->user()) {
        return ($ruta = $usuario->rutaInicial())
            ? redirect()->route($ruta)
            : response()->view('sin-acceso');
    }

    return view('home');
})->name('inicio');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'mostrarFormulario'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:login');

    // Segundo paso: el codigo de la app autenticadora. `guest` porque la
    // sesion del guard se abre recien con el codigo correcto. Los limites
    // estan explicados en AppServiceProvider (`login`, `login-codigo`).
    Route::get('/login/codigo', [DobleFactorController::class, 'mostrar'])->name('login.doble-factor');
    Route::post('/login/codigo', [DobleFactorController::class, 'verificar'])->middleware('throttle:login-codigo');
});

// `auth:web` y no `auth` a secas: con el guard `paciente` en juego, el staff
// nombra el suyo para no depender de cual quedo como guard por defecto.
Route::middleware('auth:web')->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    // Seguridad de la propia cuenta (segundo factor). Sin `rol:`: es de cada
    // usuario, no de una seccion.
    Route::prefix('cuenta/seguridad')->name('seguridad')->controller(SeguridadController::class)->group(function () {
        Route::get('/', 'mostrar');
        Route::post('/doble-factor', 'iniciar')->name('.iniciar');
        Route::post('/doble-factor/confirmar', 'confirmar')->name('.confirmar');
        Route::post('/doble-factor/codigos', 'regenerarCodigos')->name('.codigos');
        Route::delete('/doble-factor', 'desactivar')->name('.desactivar');
    });

    // Asistente de uso: le explica a cada rol como se usa el sistema. No ve
    // datos del sistema; ver App\Support\Asistente\InstruccionesAsistente.
    Route::post('/asistente', [AsistenteController::class, 'staff'])
        ->middleware('throttle:asistente')
        ->name('asistente');

    Route::get('/dashboard', DashboardController::class)
        ->middleware('rol:Gestor de quirófano,Dirección médica')
        ->name('dashboard');

    Route::middleware('rol:Gestor de quirófano')->group(function () {
        Route::get('/pacientes/nuevo', [PacienteController::class, 'create'])->name('pacientes.create');
        Route::post('/pacientes', [PacienteController::class, 'store'])->name('pacientes.store');
        Route::get('/pacientes/{paciente}/editar', [PacienteController::class, 'edit'])->name('pacientes.edit');
        Route::put('/pacientes/{paciente}', [PacienteController::class, 'update'])->name('pacientes.update');

        Route::post('/personas/{persona}/obras-sociales', [CoberturaPersonaController::class, 'store'])
            ->name('personas.coberturas.store');
        Route::patch('/personas/{persona}/obras-sociales/{cobertura}/predeterminada', [CoberturaPersonaController::class, 'marcarPredeterminada'])
            ->whereNumber('cobertura')
            ->name('personas.coberturas.predeterminada');
        Route::patch('/personas/{persona}/obras-sociales/{cobertura}/baja', [CoberturaPersonaController::class, 'darDeBaja'])
            ->whereNumber('cobertura')
            ->name('personas.coberturas.baja');
    });

    Route::resource('pacientes', PacienteController::class)
        ->only(['index', 'show'])
        ->middleware('rol:Gestor de quirófano,Cirujano,Anestesista');

    Route::get('/cirujano', CirujanoController::class)
        ->middleware('rol:Cirujano')
        ->name('cirujano');

    // >>> NUEVA RUTA PARA EL HISTORIAL <<<
    Route::get('/cirujano/historial', [CirujanoController::class, 'historial'])
        ->middleware('rol:Cirujano,Anestesista')
        ->name('cirujano.historial');

    Route::get('/cirujano/agenda', [CirujanoController::class, 'agenda'])
        ->middleware('rol:Cirujano,Anestesista')
        ->name('cirujano.agenda');
    Route::get('/cirujano/agenda/{fecha}', [CirujanoController::class, 'agendaDia'])
        ->middleware('rol:Cirujano,Anestesista')
        ->name('cirujano.agenda.dia');
    // >>> NUEVA RUTA PARA VER EL DETALLE DE UNA CIRUGÍA <<<
    Route::get('/cirujano/cirugias/{cirugia}', [CirujanoController::class, 'detalle'])
        ->middleware('rol:Cirujano')
        ->name('cirujano.cirugias.detalle');

    Route::get('/anestesista', [AnestesistaController::class, 'index'])
        ->middleware('rol:Anestesista')
        ->name('anestesista');

    /*
     * CRUD de la evaluación pre-anestésica. La cirugía se resuelve por ruta y
     * el controlador valida que sea del anestesista que entra.
     */
    Route::middleware('rol:Anestesista')->prefix('anestesista')->name('anestesista.')->group(function () {
        Route::get('/{cirugia}/evaluar', [AnestesistaController::class, 'evaluar'])->name('evaluar');
        Route::post('/{cirugia}/evaluacion', [AnestesistaController::class, 'store'])->name('store');
        Route::get('/{cirugia}/evaluacion/editar', [AnestesistaController::class, 'editar'])->name('editar');
        Route::put('/{cirugia}/evaluacion', [AnestesistaController::class, 'update'])->name('update');
        Route::delete('/{cirugia}/evaluacion', [AnestesistaController::class, 'destroy'])->name('destroy');
    });

    Route::get('/direccion', DireccionController::class)
        ->middleware('rol:Dirección médica')
        ->name('direccion');

    // Alta de una cirugia nueva: buscar/dar de alta al paciente por DNI y
    // completar quirofano, equipo y cobertura. Exclusivo del gestor. Va antes
    // de '/cirugias/{cirugia}' para que 'nueva' no se interprete como un id.
    Route::middleware('rol:Gestor de quirófano')->group(function () {
        Route::get('/cirugias', [CirugiaController::class, 'index'])->name('cirugias.index');

        Route::get('/cirugias/nueva', [CirugiaCreacionController::class, 'buscar'])
            ->name('cirugias.crear');
        Route::post('/cirugias/nueva/paciente', [CirugiaCreacionController::class, 'crearPaciente'])
            ->name('cirugias.crear.paciente');
        Route::post('/cirugias/nueva/comprobar', [CirugiaCreacionController::class, 'comprobar'])
            ->name('cirugias.crear.comprobar');
        Route::post('/cirugias', [CirugiaCreacionController::class, 'store'])
            ->name('cirugias.store');

        Route::post('/cirugias/{cirugia}/reprogramar', [CirugiaController::class, 'reprogramar'])
            ->name('cirugias.reprogramar');

        Route::patch('/cirugias/{cirugia}/cancelar', [CirugiaController::class, 'cancelar'])
            ->name('cirugias.cancelar');

        Route::get('/agenda', [AgendaController::class, 'index'])->name('agenda');
        Route::get('/agenda/{fecha}', [AgendaController::class, 'dia'])
            ->where('fecha', '[0-9]{4}-[0-9]{2}-[0-9]{2}')
            ->name('agenda.dia');
    });

    /*
     * Escrituras sobre una cirugia. El rol deja entrar; `cirugia.del.equipo`
     * exige ademas que el cirujano (o el anestesista, donde la accion lo
     * admite) sea el titular de esa cirugia. El gestor modifica cualquiera.
     * Ver Usuario::puedeModificarCirugia(). Una escritura nueva sobre
     * `{cirugia}` va en uno de estos dos grupos, no en el de lecturas.
     */
    Route::middleware(['rol:Gestor de quirófano,Cirujano', 'cirugia.del.equipo:Cirujano'])->group(function () {
        Route::patch('/cirugias/{cirugia}/hisopado', [CirugiaController::class, 'actualizarHisopado'])
            ->name('cirugias.hisopado.actualizar');

        Route::patch('/cirugias/{cirugia}/hisopado/estado', [CirugiaController::class, 'actualizarEstadoHisopado'])
            ->name('cirugias.hisopado.estado');

        Route::post('/cirugias/{cirugia}/profilaxis', [CirugiaController::class, 'agregarProfilaxis'])
            ->name('cirugias.profilaxis.store');

        Route::patch('/cirugias/{cirugia}/autorizacion/estado', [CirugiaController::class, 'actualizarEstadoAutorizacion'])
            ->name('cirugias.autorizacion.estado');

        Route::post('/cirugias/{cirugia}/preparacion', [CirugiaController::class, 'guardarPreparacion'])
            ->name('cirugias.preparacion.guardar');

        Route::get('/cirugias/{cirugia}/api/personal-disponible', [CirugiaController::class, 'personalDisponible'])
            ->name('cirugias.personal.disponible');

        Route::patch('/cirugias/{cirugia}/personal', [CirugiaController::class, 'reasignarPersonal'])
            ->name('cirugias.personal.reasignar');
    });

    Route::middleware(['rol:Gestor de quirófano,Cirujano,Anestesista', 'cirugia.del.equipo:Cirujano,Anestesista'])->group(function () {
        // Dar de alta un requerimiento (implante, hemoderivados, hisopado) lo
        // puede cualquiera del equipo, igual que cargar lo que cuelga de el.
        // Cancelar y reprogramar siguen siendo solo del gestor.
        Route::patch('/cirugias/{cirugia}/requerimientos', [CirugiaController::class, 'agregarRequerimiento'])
            ->name('cirugias.requerimientos.agregar');

        Route::post('/cirugias/{cirugia}/estudios', [CirugiaController::class, 'agregarEstudio'])
            ->name('cirugias.estudios.store');

        Route::patch('/cirugias/{cirugia}/estudios/{estudio}', [CirugiaController::class, 'actualizarEstudio'])
            ->name('cirugias.estudios.update');

        Route::post('/cirugias/{cirugia}/hemoderivados', [CirugiaController::class, 'storePedidoHemoderivado'])
            ->name('cirugias.hemoderivados.store');

        Route::patch('/cirugias/{cirugia}/hemoderivados/{componente}/estado', [CirugiaController::class, 'actualizarEstadoComponenteHemoderivado'])
            ->name('cirugias.hemoderivados.componente.estado');

        Route::post('/cirugias/{cirugia}/materiales', [CirugiaController::class, 'storePedidoMaterial'])
            ->name('cirugias.materiales.store');

        Route::put('/cirugias/{cirugia}/materiales/{pedido}', [CirugiaController::class, 'updatePedidoMaterial'])
            ->name('cirugias.materiales.update');

        Route::delete('/cirugias/{cirugia}/materiales/{pedido}', [CirugiaController::class, 'destroyPedidoMaterial'])
            ->name('cirugias.materiales.destroy');
    });

    /*
     * Lecturas: el expediente se consulta sin ser el titular, asi que lo que
     * se ve en el tambien se descarga.
     */
    Route::middleware('rol:Gestor de quirófano,Cirujano')->group(function () {
        // Firma la descarga del adjunto recien al pedirla, igual que la de los
        // estudios. Ver App\Support\GestorDocumental.
        Route::get('/cirugias/{cirugia}/hisopado/archivo', [CirugiaController::class, 'verArchivoHisopado'])
            ->name('cirugias.hisopado.archivo');
    });

    Route::middleware('rol:Gestor de quirófano,Cirujano,Anestesista')->group(function () {
        // El resultado no se linkea directo al gestor documental: son datos de
        // salud, y una URL de Cloudinary en el HTML se comparte sin sesion. Esta
        // ruta firma la descarga recien al pedirla. Ver App\Support\GestorDocumental.
        Route::get('/cirugias/{cirugia}/estudios/{estudio}/archivo', [CirugiaController::class, 'verArchivoEstudio'])
            ->name('cirugias.estudios.archivo');

        Route::get('/cirugias/api/materiales/buscar', [CirugiaController::class, 'buscarMateriales'])
            ->name('cirugias.materiales.buscar');

        Route::get('/cirugias/api/materiales/{material}/proveedores', [CirugiaController::class, 'proveedoresMaterial'])
            ->name('cirugias.materiales.proveedores');
    });

    Route::get('/cirugias/{cirugia}', [CirugiaController::class, 'show'])
        ->name('cirugias.show');

    /*
     * Vista previa, para el staff, de lo que ve el paciente en su portal. Es
     * una pantalla del expediente: el paciente entra a su portal real por
     * `/portal` (guard `paciente`), no por aca.
     */
    Route::get('/cirugias/{cirugia}/portal-paciente', PortalPacienteController::class)
        ->name('cirugias.portal');

    /*
     * Administracion: la carga de los datos maestros que consumen el resto de
     * las secciones, y el alta de usuarios. Un solo controlador atiende las 26
     * tablas maestras; {catalogo} es el slug declarado en App\Support\Catalogos.
     */
    Route::middleware('rol:Administrador')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/', AdminController::class)->name('inicio');
        Route::get('auditoria', AuditoriaController::class)->name('auditoria');

        Route::get('catalogos/{catalogo}', [CatalogoController::class, 'index'])->name('catalogos.index');
        Route::get('catalogos/{catalogo}/nuevo', [CatalogoController::class, 'create'])->name('catalogos.create');
        Route::post('catalogos/{catalogo}', [CatalogoController::class, 'store'])->name('catalogos.store');
        Route::get('catalogos/{catalogo}/{registro}/editar', [CatalogoController::class, 'edit'])->name('catalogos.edit');
        Route::put('catalogos/{catalogo}/{registro}', [CatalogoController::class, 'update'])->name('catalogos.update');
        Route::delete('catalogos/{catalogo}/{registro}', [CatalogoController::class, 'destroy'])->name('catalogos.destroy');
        Route::post('catalogos/{catalogo}/{registro}/reactivar', [CatalogoController::class, 'restore'])->name('catalogos.restore');

        /*
         * Las plantillas de consentimiento no entran en el ABM generico: son
         * texto con vigencia, asi que se tratan por versiones.
         */
        Route::get('consentimientos', [ConsentimientoController::class, 'index'])->name('consentimientos.index');
        Route::get('consentimientos/{tipoCirugia}', [ConsentimientoController::class, 'show'])->name('consentimientos.show');
        Route::get('consentimientos/{tipoCirugia}/nueva', [ConsentimientoController::class, 'create'])->name('consentimientos.create');
        Route::post('consentimientos/{tipoCirugia}', [ConsentimientoController::class, 'store'])->name('consentimientos.store');
        Route::get('consentimientos/{tipoCirugia}/{version}/corregir', [ConsentimientoController::class, 'edit'])->name('consentimientos.edit');
        Route::put('consentimientos/{tipoCirugia}/{version}', [ConsentimientoController::class, 'update'])->name('consentimientos.update');
        Route::delete('consentimientos/{tipoCirugia}', [ConsentimientoController::class, 'destroy'])->name('consentimientos.destroy');

        /*
         * Precios por proveedor: MaterialProveedor es una relacion con
         * atributos, no un catalogo, y las unidades cuelgan de ella.
         */
        Route::get('precios', [PrecioController::class, 'index'])->name('precios.index');
        Route::get('precios/{material}', [PrecioController::class, 'show'])->name('precios.show');
        Route::post('precios/{material}/proveedores', [PrecioController::class, 'agregarProveedor'])->name('precios.proveedores.store');
        Route::delete('precios/{material}/proveedores/{vinculo}', [PrecioController::class, 'quitarProveedor'])->name('precios.proveedores.destroy');
        Route::post('precios/{material}/proveedores/{vinculo}/medidas', [PrecioController::class, 'agregarMedida'])->name('precios.medidas.store');
        Route::put('precios/{material}/proveedores/{vinculo}/medidas/{medida}', [PrecioController::class, 'actualizarMedida'])->name('precios.medidas.update');
        Route::patch('precios/{material}/proveedores/{vinculo}/medidas/{medida}/disponibilidad', [PrecioController::class, 'alternarMedida'])->name('precios.medidas.disponibilidad');
        Route::delete('precios/{material}/proveedores/{vinculo}/medidas/{medida}', [PrecioController::class, 'quitarMedida'])->name('precios.medidas.destroy');

        Route::get('usuarios', [UsuarioController::class, 'index'])->name('usuarios.index');
        Route::get('usuarios/nuevo', [UsuarioController::class, 'create'])->name('usuarios.create');
        Route::post('usuarios', [UsuarioController::class, 'store'])->name('usuarios.store');
        Route::get('usuarios/{usuario}/editar', [UsuarioController::class, 'edit'])->name('usuarios.edit');
        Route::put('usuarios/{usuario}', [UsuarioController::class, 'update'])->name('usuarios.update');
        Route::put('usuarios/{usuario}/clave', [UsuarioController::class, 'clave'])->name('usuarios.clave');
        Route::delete('usuarios/{usuario}/doble-factor', [UsuarioController::class, 'restablecerDobleFactor'])->name('usuarios.doble-factor');
        Route::delete('usuarios/{usuario}', [UsuarioController::class, 'destroy'])->name('usuarios.destroy');
        Route::post('usuarios/{usuario}/reactivar', [UsuarioController::class, 'restore'])->name('usuarios.restore');

        Route::get('personas', [PersonaController::class, 'index'])->name('personas.index');
        Route::get('personas/nueva', [PersonaController::class, 'create'])->name('personas.create');
        Route::post('personas', [PersonaController::class, 'store'])->name('personas.store');
        Route::get('personas/{persona}/editar', [PersonaController::class, 'edit'])->name('personas.edit');
        Route::put('personas/{persona}', [PersonaController::class, 'update'])->name('personas.update');
        Route::delete('personas/{persona}', [PersonaController::class, 'destroy'])->name('personas.destroy');
        Route::post('personas/{persona}/reactivar', [PersonaController::class, 'restore'])->name('personas.restore');
    });

    /*
     * Cuestionario preanestesico: arbol de version -> preguntas -> opciones,
     * todo sobre una sola pantalla por version para no pedir JavaScript.
     *
     * Es el unico modulo de /admin que no es solo del administrador: que se le
     * pregunta a un paciente antes de anestesiarlo es una decision clinica, y
     * la sabe el anestesista. Va en su propio grupo porque los middleware de
     * grupos anidados se suman en vez de reemplazarse, asi que adentro del
     * bloque 'rol:Administrador' un anestesista igual rebotaria.
     *
     * Los frenos no dependen del rol y siguen valiendo: una version se congela
     * en cuanto alguien la responde, y Auditor guarda quien hizo cada cosa.
     */
    Route::middleware('rol:Administrador,Anestesista')->prefix('admin')->name('admin.')->group(function () {
        Route::get('cuestionario', [CuestionarioController::class, 'index'])->name('cuestionario.index');
        Route::post('cuestionario', [CuestionarioController::class, 'store'])->name('cuestionario.store');
        Route::get('cuestionario/{version}', [CuestionarioController::class, 'show'])->name('cuestionario.show');
        Route::delete('cuestionario/{version}', [CuestionarioController::class, 'destroy'])->name('cuestionario.destroy');
        Route::post('cuestionario/{version}/preguntas', [CuestionarioController::class, 'agregarPregunta'])->name('cuestionario.preguntas.store');
        Route::put('cuestionario/{version}/preguntas/{pregunta}', [CuestionarioController::class, 'actualizarPregunta'])->name('cuestionario.preguntas.update');
        Route::delete('cuestionario/{version}/preguntas/{pregunta}', [CuestionarioController::class, 'eliminarPregunta'])->name('cuestionario.preguntas.destroy');
        Route::post('cuestionario/{version}/preguntas/{pregunta}/respuestas', [CuestionarioController::class, 'agregarRespuesta'])->name('cuestionario.respuestas.store');
        Route::delete('cuestionario/{version}/preguntas/{pregunta}/respuestas/{respuesta}', [CuestionarioController::class, 'eliminarRespuesta'])->name('cuestionario.respuestas.destroy');
    });
});

/*
 * Portal del paciente. Externo al sistema interno: layout propio, guard propio
 * (`paciente`, autentica una Persona) y prefijo propio. Va en /portal y no en
 * /pacientes porque esa URL ya es el listado de pacientes del staff.
 *
 * Reglas para quien agregue rutas aca:
 *  - Todo lo del paciente logueado va dentro del grupo `auth:paciente`.
 *  - Todo lo que reciba `{cirugia}` va dentro del subgrupo `cirugias/{cirugia}`,
 *    que ya verifica que la cirugia sea del paciente (404 si no). No repetir
 *    esa verificacion en los controladores.
 *  - Cada uno agrega su bloque con un comentario de que modulo es.
 */
Route::prefix('portal')->name('portal.')->group(function () {
    Route::get('/ingresar', [PortalAccesoController::class, 'ingresar'])->name('ingresar');

    // Atajo de desarrollo para ver el portal sin el acceso por email. Solo
    // existe en local; en produccion la ruta ni se registra.
    if (app()->environment('local')) {
        Route::get('/entrar-local/{documento?}', [PortalAccesoController::class, 'entrarLocal'])
            ->name('entrar-local');
    }

    // Entrada directa como paciente de demostracion (ver Portal\DemoController).
    // Limite propio por IP y generoso: el publico de una demo sale por la
    // misma IP, y `throttle:5,1` los habria cortado enseguida.
    Route::post('/entrar-demo/{documento}', [PortalDemoController::class, 'entrar'])
        ->whereNumber('documento')
        ->middleware('throttle:portal-demo')
        ->name('entrar-demo');

    // --- Jhonni: acceso por DNI con link firmado de un solo uso -----------
    // Publicas: es la puerta, el paciente todavia no tiene sesion. El GET del
    // link solo valida y muestra el boton; el POST es el que consume el nonce
    // y autentica (un cliente de correo que abre el link no lo quema).
    Route::post('/ingresar', [PortalAccesoController::class, 'solicitar'])
        ->middleware('throttle:5,1')
        ->name('acceso.solicitar');
    Route::get('/acceso/{persona}/{nonce}', [PortalAccesoController::class, 'entrar'])
        ->whereNumber('persona')
        ->name('acceso.entrar');
    Route::post('/acceso/{persona}/{nonce}', [PortalAccesoController::class, 'confirmar'])
        ->whereNumber('persona')
        ->middleware('throttle:10,1')
        ->name('acceso.confirmar');

    // --- Confirmacion del email nuevo (link de un solo uso) ----------------
    // Publicas por la misma razon: el paciente puede abrir el mail en otro
    // dispositivo, sin sesion. Pedir el cambio si exige sesion (perfil.email).
    // Mismo par que el acceso: el GET muestra el boton, el POST consume.
    Route::get('/perfil/email/confirmar/{persona}/{nonce}', [PortalCambioEmailController::class, 'mostrar'])
        ->whereNumber('persona')
        ->name('perfil.email.confirmar');
    Route::post('/perfil/email/confirmar/{persona}/{nonce}', [PortalCambioEmailController::class, 'confirmar'])
        ->whereNumber('persona')
        ->middleware('throttle:10,1')
        ->name('perfil.email.aplicar');

    Route::middleware('auth:paciente')->group(function () {
        Route::post('/salir', [PortalAccesoController::class, 'salir'])->name('salir');

        // --- Asistente de uso del portal -----------------------------------
        // Bajo /portal y no en /asistente: SesionPorArea elige la cookie por
        // URL, y fuera de aca no encontraria la sesion del paciente.
        Route::post('/asistente', [AsistenteController::class, 'paciente'])
            ->middleware('throttle:asistente')
            ->name('asistente');

        // --- Cirugias: proximas e historial ---------------------------------
        Route::get('/', [PortalCirugiaController::class, 'proximas'])->name('inicio');
        Route::get('/historial', [PortalCirugiaController::class, 'historial'])->name('historial');

        // --- Perfil: datos personales y obras sociales ----------------------
        Route::get('/perfil', [PortalPerfilController::class, 'show'])->name('perfil');
        Route::patch('/perfil/datos', [PortalPerfilController::class, 'actualizarDatos'])->name('perfil.datos');
        Route::patch('/perfil/obras-sociales/{cobertura}/predeterminada', [PortalPerfilController::class, 'marcarPredeterminada'])
            ->whereNumber('cobertura')
            ->name('perfil.predeterminada');
        Route::post('/perfil/email', [PortalCambioEmailController::class, 'solicitar'])
            ->middleware('throttle:5,1')
            ->name('perfil.email');

        // --- Detalle de una cirugia (pertenencia verificada) -----------------
        Route::prefix('cirugias/{cirugia}')
            ->middleware('cirugia.del.paciente')
            ->name('cirugias.')
            ->group(function () {
                Route::get('/{seccion?}', [PortalCirugiaController::class, 'show'])
                    ->whereIn('seccion', array_keys(PortalCirugiaController::SECCIONES))
                    ->name('show');

                // --- Leandro: confirmacion de asistencia (48 h antes) ----------
                Route::post('/asistencia', PortalAsistenciaController::class)
                    ->middleware('throttle:10,1')
                    ->name('asistencia');

                // --- Leandro: estudios prequirurgicos ---------------------------
                // scopeBindings: un estudio de otra cirugia, aunque sea del mismo
                // paciente, da 404 (resuelve por Cirugia::cirugiaTipoEstudios).
                Route::scopeBindings()->group(function () {
                    Route::post('/estudios/{cirugiaTipoEstudio}', [PortalEstudioController::class, 'subir'])
                        ->middleware('throttle:10,1')
                        ->name('estudios.subir');
                    Route::get('/estudios/{cirugiaTipoEstudio}/archivo', [PortalEstudioController::class, 'ver'])
                        ->name('estudios.archivo');
                });

                // --- Gonzalo: cuestionario preanestesico ------------------------
                Route::post('/preanestesica', [PortalPreanestesicaController::class, 'responder'])
                    ->middleware('throttle:10,1')
                    ->name('preanestesica.responder');

                // --- Firma del consentimiento informado -------------------------
                Route::post('/consentimiento', [PortalConsentimientoController::class, 'firmar'])
                    ->middleware('throttle:10,1')
                    ->name('consentimiento.firmar');

                // --- Mensaje para el equipo -------------------------------------
                Route::post('/contacto', [PortalContactoController::class, 'enviar'])
                    ->middleware('throttle:5,1')
                    ->name('contacto');
            });
    });
});
