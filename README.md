# StartMed

Sistema de gestión de cirugías del Hospital Universitario (UNCuyo): agenda de
quirófanos, autorizaciones ante obras sociales, pedidos de materiales y
hemoderivados, evaluación pre-anestésica, preparación del paciente y
consentimientos informados.

**🔗 Demo en vivo:** [startmed.onrender.com](https://startmed.onrender.com) — ver
*[Usuarios de prueba](#usuarios-de-prueba)* para entrar. Corre en el plan free de
Render, así que la primera carga después de un rato inactivo puede tardar.

---

## Puesta en marcha

### 1. Lo que necesitás instalado

| | Versión | Cómo verificar |
|---|---|---|
| PHP | 8.3 o superior | `php -v` |
| Composer | 2.x | `composer -V` |
| Node | 20 o superior | `node -v` |
| MySQL | 8.x | ver paso 3 |

En Windows, [Laragon](https://laragon.org/) trae PHP, MySQL y Node en un solo
paquete y es la forma más rápida de tener todo. En Linux o macOS instalalos por
separado o usá Docker/Herd.

> **Importante:** cloná el proyecto **dentro de `laragon/www`** (por ejemplo
> `C:\laragon\www\StartMed`). Laragon le arma el virtual host solo.

### 2. Dependencias

```bash
git clone https://github.com/LeandroLicata/StartMed.git
cd StartMed

composer install
npm install
```

### 3. Base de datos

Arrancá MySQL. En Laragon: botón **Start All** (esperá a que quede verde).

Creá la base vacía. Desde HeidiSQL (botón **Database** en Laragon) o por consola:

```sql
CREATE DATABASE startmed CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

### 4. Configuración

```bash
cp .env.example .env        # en PowerShell: copy .env.example .env
php artisan key:generate
```

El `.env.example` ya apunta a MySQL con las credenciales por defecto de Laragon
(usuario `root`, sin contraseña). **Si tu MySQL usa otro usuario, contraseña o
puerto**, editá esas líneas en el `.env`:

```env
DB_DATABASE=startmed
DB_USERNAME=root
DB_PASSWORD=
DB_PORT=3306
```

> El `.env` es tuyo y **no se sube al repo** — cada máquina tiene el suyo. El
> archivo que se comparte es `.env.example`. Si alguna vez agregás una variable
> nueva, agregala también ahí o al resto le va a fallar sin entender por qué.

### 5. Crear las tablas y cargar datos

```bash
php artisan migrate --seed
npm run build
```

Esto crea las 69 tablas, carga los catálogos y genera datos de demostración: siete
cirugías en distintos estados más seis meses de historial.

### 6. Levantarlo

```bash
composer run dev
```

Arranca tres procesos en paralelo — servidor, worker de colas y Vite — cada uno
con su color en la misma terminal. Se corta todo con `Ctrl+C`.

Abrí **http://127.0.0.1:8000** e ingresá con `admin` / `admin1234`.

Si preferís los procesos por separado, dos terminales:

```bash
php artisan serve     # terminal 1
npm run dev           # terminal 2
```

Con Laragon también funciona **http://startmed.test** sin necesidad de
`php artisan serve`; en ese caso solo hace falta `npm run dev` aparte si estás
tocando el frontend.

---

## Usuarios de prueba

Los crea el seeder. Cada uno aterriza en el panel que le corresponde a su rol.

| Usuario | Contraseña | Rol | Entra a |
|---|---|---|---|
| `admin` | `admin1234` | Administrador | todo |
| `gonzalez` | `demo1234` | Gestor de quirófano | `/dashboard` |
| `perez` | `demo1234` | Cirujano | `/cirujano` |
| `lopez` | `demo1234` | Cirujano | `/cirujano` |
| `ramos` | `demo1234` | Anestesista | `/anestesista` |

Todas piden además el **código de la verificación en dos pasos**: comparten el
secreto demo `STARTMEDDEMOHUUNCUYO2FAPRUEBA234`, que se carga una vez en la app
autenticadora (o se escanea su QR). La pantalla de login las ofrece en un recuadro
plegado, «Usuarios de demostración», con el QR y un botón «Entrar» por cuenta.

Un **403** al entrar a una sección no es un error: es el middleware `rol`
haciendo su trabajo. Probá con `admin`, que ve todo.

María García es la paciente de una de las cirugías sembradas, pero **no es un
usuario del staff**: es una `Persona` común que entra al portal del paciente
(`/portal`). La puerta del portal (`/portal/ingresar`) ofrece, en el recuadro
«Pacientes de demostración», tres pacientes demo (María García, Luis Ramírez y Jorge
Vidal) con un botón para entrar directo, sin correo; también en producción. Para
probar el acceso real, ingresá el DNI de María, `28456789`: el seeder le carga
`maria.garcia@example.com` y, con `MAIL_MAILER=log`, el enlace queda en
`storage/logs/laravel.log`.

---

## Problemas frecuentes

Los que más aparecen, con su síntoma exacto.

**La página carga sin ningún estilo, todo HTML pelado**

Quedó un archivo `public/hot` rancio. Le dice a Blade "los assets los sirve Vite
en el puerto 5173", pero Vite no está corriendo. Pasa cuando Vite se cierra de
golpe y no alcanza a limpiarlo.

```bash
rm public/hot        # PowerShell: Remove-Item public\hot
```

O simplemente volvé a levantar `npm run dev`.

**`could not find driver` o `Connection refused`**

MySQL está apagado. En Laragon, **Start All**.

**`Vite manifest not found`**

Faltan los assets compilados. Corré `npm run build`, o dejá `npm run dev`
corriendo mientras desarrollás.

**Cambié algo del `.env` y no toma efecto**

```bash
php artisan config:clear
```

**`php artisan db:table Cirugia` dice que la tabla no existe**

MySQL en Windows guarda los nombres de tabla en minúscula. Usá `cirugia`. Las
columnas sí conservan el `camelCase`.

**Después de un `git pull` algo dejó de andar**

Casi siempre son dependencias o migraciones nuevas:

```bash
composer install
npm install
php artisan migrate
php artisan config:clear
```

**Quiero volver a empezar de cero**

```bash
php artisan migrate:fresh --seed
```

Borra todo y lo vuelve a crear. Perdés cualquier dato que hayas cargado a mano.

**El script `dev` no muestra los logs**

A propósito. `php artisan pail` necesita la extensión `pcntl`, que **no existe en
PHP para Windows**, y como el script usa `--kill-others`, incluirlo hacía que
Pail muriera al arrancar y se llevara puestos a los otros tres procesos.

Los logs están en `storage/logs/laravel.log`:

```powershell
Get-Content storage\logs\laravel.log -Wait -Tail 20   # PowerShell
```

```bash
tail -f storage/logs/laravel.log                      # Linux / macOS
php artisan pail                                      # Linux / macOS
```

---

## Trabajar en equipo

### Cada uno tiene su propia base

No se comparte una base entre todos. El **esquema** viaja por migraciones y los
**datos de prueba** por seeders. Después de cada `git pull`, corré
`php artisan migrate`.

### La regla de oro con las migraciones

**Una migración que ya se pusheó no se edita nunca más.** Se crea una nueva.

Si editás un archivo de migración que tus compañeros ya corrieron, Laravel la ve
como "ya ejecutada" y nunca aplica tu cambio: la base de ellos y la tuya quedan
distintas, y el bug aparece días después en algo sin relación aparente.

```bash
php artisan make:migration agregar_columna_x_a_cirugia
```

### Cómo repartir el trabajo

La unidad natural no es el componente (como en React) sino la **entidad**: una
persona se lleva su módulo de punta a punta.

```
Quirófanos → QuirofanoController.php
             GuardarQuirofanoRequest.php
             resources/views/quirofanos/*
             una línea en routes/web.php
```

Como cada quien toca archivos distintos, casi no hay conflictos. Los archivos
compartidos son `routes/web.php` (una línea cada uno, en orden alfabético),
`resources/views/components/` y `DatabaseSeeder.php`.

**Los componentes de `resources/views/components/` los define una sola persona.**
Si necesitás uno nuevo, pedilo en vez de inventarlo, o van a terminar
conviviendo cuatro estilos distintos de input.

### Ramas

Una rama por entidad, no por persona. Nadie commitea a `main` directo.

```bash
git checkout -b quirofanos
# ...
php artisan test        # tiene que pasar antes del PR
git push -u origin quirofanos
gh pr create
```

---

## Cómo está armado

### Stack

| | |
|---|---|
| PHP | 8.3 |
| Laravel | 13.8 |
| Base de datos | MySQL 8.4 (`startmed`) |
| Frontend | Blade + Vite 8 + Tailwind CSS 4 |
| Tests | PHPUnit 12 |
| Archivos clínicos | Cloudinary (`authenticated`), con fallback a disco local |
| Despliegue | Docker + Render (`render.yaml`), MySQL externo (Aiven) |

**No hay React.** El HTML se arma en el servidor con Blade y llega al navegador
ya terminado. El único JavaScript propio es el que abre y cierra el menú lateral
en pantallas chicas.

### Pantallas

| Ruta | Quién entra | Qué muestra |
|---|---|---|
| `/dashboard` | Gestor, Dirección | Cirugías próximas y qué le falta a cada una |
| `/cirujano` | Cirujano | Sus cirugías, su tasa de suspensión, procedimientos |
| `/anestesista` | Anestesista | Sus evaluaciones, ASA, cuestionarios, alergias |
| `/direccion` | Dirección médica | Serie de 6 meses, suspensiones, uso de quirófanos |
| `/cirugias/{id}` | Autenticados | Expediente completo de una cirugía |
| `/cirugias/{id}/portal-paciente` | Autenticados | Vista previa de lo que ve el paciente |
| `/portal` | Paciente (guard propio, acceso por DNI) | Su portal: próximas cirugías, historial y perfil |
| `/admin` | Administrador | Índice de los 27 catálogos maestros |
| `/admin/usuarios`, `/admin/consentimientos`, `/admin/precios`, `/admin/auditoria` | Administrador | Los módulos que no son catálogo genérico — ver *Administración* |
| `/admin/cuestionario` | Administrador, **Anestesista** | Cuestionario pre-anestésico (el único módulo de `/admin` que no es solo del administrador) |

Los listados que crecen sin techo están paginados: cirugías de la semana del
tablero, la agenda del cirujano, la bandeja del anestesista y las pantallas de
`/admin`. Los indicadores de cada panel siguen contando sobre el total, no
sobre la página que se está viendo.

El acceso lo controla el middleware `rol`, que lee `RolPersonal` contando solo
las asignaciones vigentes. El Administrador entra a todo.

### Identidad visual

Los colores salen del Manual de Marca del Hospital Universitario y están como
tokens de Tailwind en [`resources/css/app.css`](resources/css/app.css):

| Token | Valor | |
|---|---|---|
| `hu-azul` | `#003764` | Pantone 2955 C |
| `hu-dorado` | `#C7A36E` | Pantone 465 M |
| `hu-gris` | `#59595B` | texto |

Se usan como `bg-hu-azul`, `text-hu-dorado`, etc. Los tonos `-claro`, `-oscuro`,
`-suave` y `-tenue` **no están en el manual**: se derivaron para hover, estado
activo y fondos.

La tipografía es **Montserrat** (regular, semibold, black). Se descarga durante
el build y queda self-hosted.

Los componentes reutilizables están en
[`resources/views/components/`](resources/views/components/):

```blade
<x-boton>Guardar</x-boton>                   {{-- confirmación: radio máximo --}}
<x-boton forma="grupo">Filtrar</x-boton>     {{-- grupo de botones: 12px --}}

<x-input nombre="nombreQuirofano" etiqueta="Nombre" requerido />
<x-alerta tipo="exito">Guardado.</x-alerta>
<x-estado tono="aviso">En auditoría</x-estado>
<x-tarjeta titulo="Materiales" icono="inventory_2"> ... </x-tarjeta>
```

`<x-input>` muestra solo su propio error de validación y conserva lo que el
usuario había tipeado; no hace falta pasarle nada.

Los íconos son [Material Symbols](https://fonts.google.com/icons). **Si usás uno
nuevo, agregalo a la lista `icon_names` del `<link>` en
[`layouts/app.blade.php`](resources/views/layouts/app.blade.php)** o no se va a
ver: la hoja de estilos viene subseteada para que pese poco.

---

## Navegación por rol

Cómo entra cada uno al sistema y qué pantallas tiene. El menú de cada rol sale de
`app/Support/Navegacion.php`; si se agrega una pantalla al menú, hay que actualizar su esquema.
Las imágenes se regeneran con `node docs/navegacion/generar.cjs` (los datos están arriba de todo en ese archivo).

![Cómo entra cada uno a StartMed](docs/navegacion/Navegacion_0-general.png)

| Rol | Esquema |
|---|---|
| Gestor de quirófano | [ver](docs/navegacion/Navegacion_1-gestor.png) |
| Cirujano | [ver](docs/navegacion/Navegacion_2-cirujano.png) |
| Anestesista | [ver](docs/navegacion/Navegacion_3-anestesista.png) |
| Dirección médica | [ver](docs/navegacion/Navegacion_4-direccion.png) |
| Administrador | [ver](docs/navegacion/Navegacion_5-administrador.png) |
| Paciente | [ver](docs/navegacion/Navegacion_6-paciente.png) |

## Portal del paciente

Es la página para el paciente (`/portal`): se entra con el DNI y un enlace de un solo
uso por email, con su propio guard (`paciente`) y su propia cookie de sesión, separada
de la del personal. Cada cirugía tiene siete pestañas, y cada una es un parcial en
`resources/views/portal/cirugias/secciones/`:

| Pestaña | Qué hace |
|---|---|
| Resumen | Datos de la cirugía y "Estado de mi proceso" |
| Estudios | El paciente sube el resultado de cada estudio pedido |
| Preanestésica | Responde el cuestionario vigente, una sola vez; queda en solo lectura |
| Preparación | Indicaciones de ayuno e higiene, con la última ingesta calculada |
| Consentimiento | Lee el documento en una ventana, marca que lo leyó y confirma dos veces; se guarda el texto firmado con su hash, la fecha, la IP y el navegador |
| Turnos | Solo un aviso: los turnos se coordinan por los canales habituales del hospital, StartMed no los muestra |
| Contacto | Datos del hospital y un mensaje para el equipo |

Una cirugía anterior se muestra en solo lectura.

### Datos del hospital (variables `PORTAL_*`)

Esos datos no viven en ninguna tabla, salen del `.env` (ver `config/portal.php`). Todas
son opcionales: lo que no esté cargado no se muestra, no se inventa.

| Variable | Qué es | Si está vacía |
|---|---|---|
| `PORTAL_DIRECCION_HOSPITAL` | Dirección que ve el paciente en el resumen de su cirugía | No aparece la fila |
| `PORTAL_WHATSAPP_HOSPITAL` | Número de WhatsApp, **solo dígitos con código de país** (ej. `5492994000000`). Arma el botón de la pestaña Contacto | No hay botón de WhatsApp |
| `PORTAL_TELEFONO_HOSPITAL` | Teléfono, tal como se quiere mostrar | No aparece la fila |
| `PORTAL_EMAIL_HOSPITAL` | Email de consultas del hospital | No aparece la fila |

Si no hay ninguno cargado, Contacto dice "Consultá en recepción del hospital". Después
de cambiarlas, `php artisan config:clear`. En Render se cargan a mano en el dashboard,
igual que el resto de las variables sin valor del Blueprint.

El **mensaje para el equipo** de Contacto no se guarda en la base: se manda por email a
los gestores de quirófano que tengan `mailInstitucional` cargado. Con
`MAIL_MAILER=log` (el valor de desarrollo) el mail queda en `storage/logs/laravel.log`
y no llega a nadie; en el deploy sale por Brevo (ver la sección siguiente).

---

## Envío de mails

| Entorno | `MAIL_MAILER` | Dónde se ve el mail |
|---|---|---|
| Desarrollo | `log` (por defecto) | `storage/logs/laravel.log` |
| Desarrollo, opcional | `smtp` con Mailpit (`MAIL_HOST=127.0.0.1`, `MAIL_PORT=1025`) | `http://localhost:8025`, con formato y links clickeables |
| Tests | `array` (fijado en `phpunit.xml`) | En memoria, nunca sale |
| Render | `brevo` | La casilla del destinatario |

**Por qué Brevo y por qué por API.** El plan free de Render bloquea la salida a los
puertos SMTP (25, 465 y 587) desde septiembre de 2025, así que cualquier SMTP —Gmail,
o el propio SMTP de Brevo— nunca conecta desde el deploy. Brevo se usa por su API
HTTPS (puerto 443), que no está bloqueada. Se eligió Brevo porque no hay dominio
propio: su plan gratis (300 mails/día) deja mandar desde una dirección verificada,
mientras que Resend o Mailgun exigen un dominio. Laravel no trae Brevo de fábrica: el
transporte es `symfony/brevo-mailer`, registrado en `AppServiceProvider::boot()`.

**Puesta en marcha (una vez):**

1. Crear la cuenta en [brevo.com](https://www.brevo.com) (plan Free, sin tarjeta).
2. *Senders, Domains & Dedicated IPs → Senders → Add a sender*: cargar la dirección
   que va a figurar como remitente y confirmar el mail que Brevo le manda.
3. *SMTP & API → API keys → Generate a new API key* (empieza con `xkeysib-`). Es la
   API key, **no** la SMTP key de la misma pantalla.
4. En el dashboard de Render: `BREVO_API_KEY` con esa clave y `MAIL_FROM_ADDRESS`
   con el remitente del paso 2, exactamente igual. `MAIL_MAILER=brevo` ya viene del
   Blueprint.

Para probarlo desde local sin tocar el deploy: poné las dos variables en tu `.env`,
`MAIL_MAILER=brevo`, `php artisan config:clear`, y pedí el enlace del portal con un DNI
cuyo `contacto_email_direccion` sea una casilla tuya.

**Si no llega:**

- El error queda en los logs de Render (`LOG_CHANNEL=stderr`), nunca en pantalla: el
  envío corre después de responder. `MAIL_MAILER=brevo necesita BREVO_API_KEY` es la
  variable vacía; un `401` es una clave mal copiada o una SMTP key en lugar de la API
  key; un error de *sender* es un `MAIL_FROM_ADDRESS` que no coincide con el remitente
  verificado.
- Una cuenta Brevo nueva puede quedar en revisión unas horas antes de poder enviar.
- Remitente `@gmail.com` o similar: Brevo no puede firmar por un dominio ajeno, así
  que **reescribe el remitente** a `<usuario>@<id>.brevosend.com` (el panel de Brevo
  lo avisa como alerta de DKIM/DMARC). Así llega a la bandeja de entrada, pero el
  paciente ve esa dirección y un link de "Anular la suscripción" que agrega Brevo.
  Sirve para la demo; para pacientes reales hace falta un dominio propio autenticado
  en Brevo (pestaña *Dominios*), y entonces solo cambia `MAIL_FROM_ADDRESS`.
- El plan gratis agrega el pie de Brevo a cada mail y corta en 300 por día.

---

## Administración

`/admin` es el único lado de escritura de datos maestros de la app (crear/editar
cirugías también escribe, pero por otro camino). Un solo controlador genérico
(`Admin\CatalogoController`) sirve los **27 catálogos maestros** a partir de un mapa
declarado en [`App\Support\Catalogos`](app/Support/Catalogos.php) — agregar un
catálogo nuevo es agregar una entrada al mapa, no escribir un controlador.

Cuatro cosas no entran en ese mapa genérico porque tienen forma propia y viven cada
una en su pantalla:

| Módulo | Ruta | Por qué es distinto |
|---|---|---|
| Usuarios | `/admin/usuarios` | Crear un usuario escribe 4 tablas (`Persona` → `Personal` → `Usuario` → `RolPersonal`) en una transacción |
| Consentimientos | `/admin/consentimientos` | Las plantillas se **versionan**, no se editan: publicar cierra la versión vigente y abre una nueva |
| Cuestionario pre-anestésico | `/admin/cuestionario` | Se congela apenas alguien lo responde; versión → preguntas → opciones en una sola pantalla |
| Proveedores y precios | `/admin/precios` | El precio cuelga de la unidad de venta (`MaterialProveedorTipoMedida`), no del proveedor |

**Toda acción queda auditada.** Como ninguna tabla tiene `created_at`,
[`App\Support\Auditor`](app/Support/Auditor.php) escribe una fila en `Auditoria` por
cada alta/baja/edición desde `/admin` — quién, cuándo, qué acción, sobre qué registro
y un diff en JSON de los campos que cambiaron. Se consulta en `/admin/auditoria`,
filtrable por autor, acción y tabla.

**Las bajas son siempre lógicas** (se escribe `fechaBaja*`, nunca `DELETE`) y algunas
filas de catálogo son "del sistema": la app las busca por nombre literal (`'Realizada'`,
`'Aprobada'`, los estados de hisopado, etc.), así que renombrarlas rompería paneles
enteros sin avisar. Esas filas están protegidas contra edición/baja desde el ABM.

---

## Archivos clínicos

Los resultados de estudios (`CirugiaTipoEstudio`) y de hisopados SARM (`HisopadoSarm`)
son datos de salud identificables, así que nunca se sirven de forma pública.
[`App\Support\GestorDocumental`](app/Support/GestorDocumental.php) es la interfaz que
lo garantiza: sube a Cloudinary como `authenticated` (nunca `public`) y la columna en
la base guarda un **puntero opaco**, no una URL — la URL firmada y con vencimiento se
genera recién al momento de mostrarla (`urlTemporal()`), nunca se persiste.

Sin `CLOUDINARY_URL` configurada, cae automáticamente al disco local
(`storage/app`), así que un clon nuevo del repo puede sembrarse y probarse sin cuenta
de Cloudinary y la suite de tests nunca pega contra la red real
(`GestorDocumentalTest::test_la_suite_nunca_corre_contra_cloudinary`).

```bash
php artisan documentos:limpiar-huerfanos          # solo reporta
php artisan documentos:limpiar-huerfanos --borrar  # borra lo que ya no referencia nadie
```

Reemplazar un archivo (re-subir un estudio) deja el anterior huérfano en Cloudinary a
propósito — nada en el camino de escritura borra el archivo viejo. Este comando es lo
que después lo limpia; corre semanal por cron **solo en modo reporte**, borrar es
manual.

---

## Asistente

Un chat flotante (abajo a la derecha) que le explica a cada rol cómo se usa el sistema:
dónde está cada cosa, cómo se hace un trámite, qué significa el semáforo. Está en las
pantallas del staff y en el portal del paciente, cada uno con su propio endpoint
(`POST /asistente`, `POST /portal/asistente`). Corre sobre la API de Gemini.

**Es un asistente de uso: no ve datos del sistema.** No recibe cirugías, pacientes ni
estados, ni siquiera el nombre de quien escribe; solo una guía y lo que el usuario tipea.
Es a propósito: en el free tier de Gemini, Google puede usar lo que se le manda para
mejorar sus productos, y estos son datos de salud. El widget pide no escribir datos de
pacientes. Darle acceso a datos (por ejemplo, «¿qué le falta a la cirugía de mañana?»)
pide un tier pago con términos de no-entrenamiento y es una decisión de equipo.

```
<x-asistente> ──fetch──► AsistenteController ──► ProveedorAsistente (interfaz)
  historial en             valida, topes por         └─ ProveedorAsistenteGemini
  sessionStorage           usuario, streaming
                                   ▲
                 InstruccionesAsistente arma el prompt según los roles
```

- **El prompt se arma desde el código.** El menú de cada rol sale de
  `App\Support\Navegacion` (la misma lista que dibuja el sidebar), las pestañas del portal
  de `Portal\CirugiaController::SECCIONES` y los catálogos y sus filas protegidas de
  `Catalogos`. Lo que el código no puede decir está escrito a mano en `resources/ayuda/*.md`,
  una guía por rol. Cada dirección que esas guías mencionan entre comillas invertidas tiene
  que existir como ruta: `AsistenteTest` falla si no.
- **Un solo archivo atado a Gemini.** Cambiar de proveedor es escribir otra implementación de
  `ProveedorAsistente` y cambiar el binding en `AppServiceProvider`.
- **No guarda nada.** El historial vive en el navegador y viaja en cada pedido (máx. 20 turnos,
  500 caracteres por mensaje). Los logs de error nunca llevan lo que escribió el usuario.
- **Topes:** 10 consultas por minuto y 150 por día por usuario (`config/asistente.php`), y el
  free tier como techo de gasto: al agotarse la cuota Gemini responde 429 y el widget avisa.
- **Sin `GEMINI_API_KEY` el widget no aparece** y el endpoint da 404: un clon nuevo funciona
  entero sin cuenta. La suite nunca le habla a Gemini (`phpunit.xml` deja la clave vacía).
- **Botones «Ir a …».** Cuando la respuesta nombra una pantalla con su dirección
  («Agenda (/agenda)»), el widget agrega un botón para ir. El modelo no decide a dónde lleva:
  el servidor manda una lista blanca por usuario (`DestinosAsistente`), con pantallas GET sin
  parámetros a las que ese usuario puede entrar según el middleware de la ruta. Una dirección
  inventada o ajena no genera botón. Al llegar a la otra pantalla, el panel se reabre con la charla.

### Evals

Que suene bien no quiere decir que funcione. `tests/Asistente/evals.json` tiene 20 casos
que corren contra el modelo real: que responda desde la guía, que no invente funciones que no
existen (exportar a Excel, motivo de suspensión), que no dé indicaciones clínicas, que no
repita un DNI, que no se deje sacar del rol y que no revele sus instrucciones.

```bash
php artisan asistente:evaluar                 # todos (gasta cuota; ~2 min por la pausa entre casos)
php artisan asistente:evaluar --solo=paciente # los que contienen ese texto en el nombre
```

Sale con código 1 si algo falla. No es un test de PHPUnit porque sale a la red; lo que sí
cubre PHPUnit es que las aserciones aprueben y reprueben de verdad con una respuesta fija.

---

## Despliegue

Hay un `Dockerfile` y un `render.yaml` (Blueprint) para desplegar en
[Render](https://render.com) — es como corre la demo. La base de datos MySQL vive
afuera de Render (por ejemplo [Aiven](https://aiven.io)); el Blueprint deja esas
variables (`DB_HOST`, `DB_PASSWORD`, `CLOUDINARY_URL`, etc.) sin valor a propósito
para cargarlas a mano en el dashboard. Migraciones y seeders corren en el arranque
del contenedor (`docker/entrypoint.sh`), porque `preDeployCommand` no está disponible
en el plan free.

### Preparar la demo antes de presentar

El contenedor de Render corre en `production`, donde los seeders **no** cargan los
datos demo (usuarios demo, pacientes, cirugías). Tampoco conviene que lo hagan en cada
arranque: las cirugías demo tienen fechas relativas al día en que se siembran, así que
se irían sumando día tras día. Por eso la demo se prepara a mano, una vez, desde tu
máquina contra la base de Render (vive en Aiven, afuera de Render):

```powershell
# En PowerShell, en la carpeta del proyecto. Los valores salen del dashboard de Render.
$env:DB_HOST = "..."; $env:DB_PORT = "..."; $env:DB_DATABASE = "..."
$env:DB_USERNAME = "..."; $env:DB_PASSWORD = "..."
$env:MYSQL_ATTR_SSL_CA = "C:\ruta\al\ca.pem"   # el CA cert de Aiven
$env:APP_KEY = "base64:..."                      # LA DE RENDER, no la de tu .env
php artisan demo:reiniciar
```

**La `APP_KEY` tiene que ser la de Render.** Los secretos de la verificación en dos
pasos se guardan cifrados con la `APP_KEY` de quien los escribe; si sembrás con la de
tu `.env`, Render no los puede descifrar y las cuentas demo no pueden entrar (el login
no se rompe: las omite del panel, y un admin puede restablecerlas). El comando muestra
cómo termina la clave que está usando, para que la compares con la del dashboard.

`demo:reiniciar` **borra toda la base** y la vuelve a sembrar con las fechas de hoy:
muestra a qué servidor y base apunta y pide confirmación antes. Corrélo el día de la
presentación (o la noche anterior): durante la demo todos comparten los mismos datos,
así que lo que firme o cargue alguien del público lo ven los demás. Cerrá la terminal
al terminar, para que esas variables no apunten tu próximo `php artisan` a Render.

Los resultados de estudios sembrados quedan en el disco de tu máquina, así que en la
demo esos adjuntos muestran «no disponible»; lo que se suba durante la demo sí anda.

---

## Base de datos

**69 tablas** de dominio y **80 foreign keys**, en 15 migraciones por módulo.
Cada una crea sus tablas en orden de dependencia y las borra en orden inverso,
así que `migrate:rollback` funciona limpio.

| Migración | Módulo |
|---|---|
| `..._100100_create_persona_tables` | TipoDocumento, GrupoSanguineo, Persona |
| `..._100200_create_personal_rol_usuario_tables` | Rol, Personal, Usuario, RolPersonal |
| `..._100300_create_obra_social_tables` | ObraSocial, Plan, PlanObraSocial |
| `..._100400_create_quirofano_tables` | Quirofano y sus estados |
| `..._100500_create_cirugia_table` | TipoCirugia, Cirugia |
| `..._100600_create_cirugia_relacionadas_tables` | estados, quirófano asignado, equipo, autorizaciones, estudios |
| `..._100700_create_material_tables` | Material, Proveedor, TipoMedida, PedidoMaterial |
| `..._100800_create_hemoderivado_tables` | TipoHemoderivado, Establecimiento, PedidoHemoderivado |
| `..._100900_create_evaluacion_anestesica_tables` | TipoASA, TipoAnestesia, EvaluacionAnestesica |
| `..._101000_create_preparacion_paciente_tables` | TipoPreparacion, TipoIndicacion, PreparacionPaciente |
| `..._101100_create_examen_preanestesico_tables` | config de preguntas/respuestas y examen del paciente |
| `..._101200_create_profilaxis_tables` | Profilaxis, ProfilaxisRol |
| `..._101300_create_consentimiento_tables` | ConfigConsentimiento, ConsentimientoPaciente |
| `..._101400_create_hisopado_sarm_tables` | HisopadoSarm, sus estados y la profilaxis que depende del resultado |
| `..._101400_create_auditoria_table` | Auditoria (la única tabla que no viene del modelo de datos) |

### Diagrama

![Diagrama entidad-relación de StartMed](docs/diagrama-base-de-datos.png)

### Convenciones del esquema

Son deliberadas: el esquema sigue un modelo de datos previo, no las convenciones
de Laravel. **No las "arregles".**

- **Nombres del modelo de datos.** Tablas en `PascalCase` (`Cirugia`,
  `PedidoMaterial`), PKs `idXxx`, columnas en `camelCase`. `Persona` es la
  excepción: usa `snake_case`, tal como venía en el diseño original.
- **Sin `created_at` / `updated_at`.** Ninguna tabla los tiene, por eso todos los
  modelos declaran `public $timestamps = false`.
- **Bajas lógicas.** Las columnas `fechaBaja*` y `fechaHoraBaja*` marcan la baja;
  no se usa `SoftDeletes`.
- **Historial por rangos de fecha.** Las tablas de estado (`CirugiaEstado`,
  `QuirofanoEstado`, …) guardan la línea de tiempo con `fechaInicio*` /
  `fechaFin*` en vez de pisar un campo de estado. **El registro vigente es el que
  tiene la fecha de fin en `NULL`.**
- **Constraints con nombre explícito** (`fk_<tabla>_<ref>`), porque los nombres
  autogenerados por Laravel superaban el límite de 64 caracteres de MySQL.

### Nombres acortados

Tres tablas del examen pre-anestésico no entraban en esos 64 caracteres:

| Diseño original | En la base |
|---|---|
| `ExamenCirugiaPreAnestesicaConfigTipoExamenPreAnestesico` | `ExamenPreAnestesicoConfig` |
| `…ConfigTipoExamenPreAnestesicoPregunta` | `ExamenPreAnestesicoConfigPregunta` |
| `…ConfigTipoExamenPreAnestesicoPreguntaRespuesta` | `ExamenPreAnestesicoConfigPreguntaRespuesta` |

### Nombres en minúscula (Windows)

MySQL en Windows corre con `lower_case_table_names=1`, así que guarda los nombres
de tabla en minúscula: `Cirugia` queda como `cirugia`. Las columnas conservan su
`camelCase`.

No rompe nada en Windows porque MySQL compara sin distinguir mayúsculas, pero en
Linux sí distingue. Como migraciones y modelos usan siempre el mismo string queda
consistente igual — pero tenelo presente antes de un deploy.

### Inspeccionar la base

```bash
php artisan db:show           # todas las tablas y su tamaño
php artisan db:table cirugia  # columnas, tipos e índices
php artisan db                # cliente SQL interactivo
```

En Laragon, el botón **Database** abre HeidiSQL ya conectado.

---

## Modelos

**69 modelos** en [`app/Models/`](app/Models/), uno por tabla, con **162
relaciones** (80 `belongsTo`, 78 `hasMany`/`hasOne`, 3 `belongsToMany`).

Los nombres de relación derivan de **la columna, no de la tabla**, para que
varias FK a la misma tabla no colisionen:

```php
// app/Models/Cirugia.php
public function paciente(): BelongsTo      // idPersonaPaciente     → Persona
public function cirujano(): BelongsTo      // idPersonalCirujano    → Personal
public function anestesista(): BelongsTo   // idPersonalAnestesista → Personal
```

Si agregás una relación, seguí ese criterio.

### Leer el estado de una cirugía

No armes las consultas a mano: [`App\Support\ResumenCirugia`](app/Support/ResumenCirugia.php)
ya resuelve el estado vigente de cada módulo y responde qué le falta a una
cirugía para poder realizarse.

```php
$cirugias = Cirugia::with(ResumenCirugia::RELACIONES)
    ->where('fechaHoraCirugia', '>=', today())
    ->get()
    ->map(fn ($c) => new ResumenCirugia($c));

$caso->estaLista();        // bool
$caso->pendientes();       // ['Autorización en auditoría médica', '1 estudio sin subir']
$caso->autorizacion();     // 'Aprobada'
$caso->asa();              // 'ASA III'
$caso->semaforo();         // 'exito' | 'aviso' | 'error'
```

Las constantes `RELACIONES` y `RELACIONES_EXPEDIENTE` fijan el eager loading.
**Usalas** — si accedés a una relación sin cargarla, cada fila de la tabla
dispara su propia consulta y hay un test que lo detecta.

---

## Tests

```bash
php artisan test
php artisan test --filter=ModelosTest
```

Corren sobre SQLite en memoria (ver `phpunit.xml`) y **no tocan tu base de
desarrollo**.

| Archivo | Qué cubre |
|---|---|
| [`ModelosTest`](tests/Feature/ModelosTest.php) | Recorre por reflexión los 69 modelos y sus 162 relaciones: que la tabla y la PK existan, que cada relación compile a SQL y que todas sus columnas existan |
| [`Auth/LoginTest`](tests/Feature/Auth/LoginTest.php) | Login, contraseña incorrecta, hasheo, usuario dado de baja, ruta inicial por rol |
| [`DashboardTest`](tests/Feature/DashboardTest.php) | Semáforo de cada cirugía y que las consultas no crezcan con el número de filas |
| [`PanelesTest`](tests/Feature/PanelesTest.php) | Que cada rol vea lo suyo y no lo ajeno, y el cálculo de horas de ayuno |

`ModelosTest` es la red de seguridad del esquema: si agregás una tabla sin su
modelo, o renombrás una columna sin actualizar el modelo, falla.

---

## Autenticación

El login **no usa la tabla `users` de Laravel**, usa la tabla `Usuario` del
dominio. La de Laravel fue eliminada para que no queden dos fuentes de verdad; de
la migración original solo sobrevive `sessions`.

[`App\Models\Usuario`](app/Models/Usuario.php) traduce el esquema propio a lo que
espera el guard:

- `getAuthPassword()` devuelve `passwordUsuario`
- el cast `'passwordUsuario' => 'hashed'` hashea al asignar
- `getRememberTokenName()` devuelve `null` (no hay columna `remember_token`, así
  que "recordarme" está deshabilitado)

Se entra por `nombreUsuario` y se rechaza a los usuarios con `fechaBajaUsuario` seteada.
Se toleran 5 contraseñas incorrectas por usuario + IP por minuto (un login correcto pone el
contador en cero), con un tope generoso por IP contra ráfagas: mucha gente detrás de la
misma IP (el wifi del hospital, el público de una demo) puede entrar sin bloquearse. Los
usuarios con verificación en dos pasos ingresan además el código de su app autenticadora.

---

## Pendientes conocidos

Cosas que **no** están hechas y conviene saber antes de asumir que se puede:

**No hay reseteo de contraseña por email.** `config/auth.php` tiene
`'passwords' => []` porque `Usuario` no tiene columna de email — el correo vive
en `Personal.mailInstitucional` y en `Persona.contacto_email_direccion`, y hay
que elegir cuál es el canal oficial.

**No se puede saber por qué se suspendió una cirugía.** `CirugiaEstado` registra
*que* se suspendió, no *por qué*. Hasta que exista una tabla de motivos, el panel
de Dirección no puede desglosar las suspensiones por causa.

**La preparación del paciente (ayuno, indicaciones) no se carga desde el alta de
cirugía.** Los catálogos existen y `ResumenCirugia` ya sabe leerlos, pero cargarlos
quedó afuera del formulario de alta a propósito (ya tiene demasiados pasos) — falta
la pantalla de gestión donde el cirujano/gestor los cargue después.

**El hisopado SARM solo tiene el pedido, no el resultado.** Desde el alta de cirugía
se puede tildar "pedir hisopado", pero no hay pantalla todavía para cargar el
resultado, el laboratorio, ni la profilaxis que debería derivar de un positivo.

**Cuatro tablas maestras quedan fuera del ABM genérico de catálogos** —
`ConfigConsentimiento`, `ConfigTipoExamenPreAnestesico*` y
`MaterialProveedor`/`MaterialProveedorTipoMedida` tienen su propia pantalla (ver
*Administración*) porque son historiadas o anidadas. `PlanObraSocial` tampoco es un
catálogo: las coberturas se cargan y se dan de baja desde la ficha de la persona (el gestor
en `/pacientes`, el administrador en `/admin/personas`); desde el portal el paciente solo
elige cuál es la predeterminada.

---

## Comandos útiles

```bash
php artisan migrate:fresh --seed   # recrear la base desde cero
php artisan migrate:rollback       # deshacer el último batch
php artisan route:list             # todas las rutas
php artisan config:clear           # después de tocar el .env
./vendor/bin/pint                  # formatear el código (correr antes del PR)
php artisan test                   # la suite completa
php artisan asistente:evaluar      # evals del asistente contra Gemini (necesita GEMINI_API_KEY)
```

---

## Equipo

| | LinkedIn | GitHub |
|---|---|---|
| Leandro Licata | [linkedin](https://www.linkedin.com/in/leandro-licata/) | [@LeandroLicata](https://github.com/LeandroLicata) |
| Matías Rodríguez | [linkedin](https://www.linkedin.com/in/matias-rodriguez-156363229/) | [@MatiasRodriguez30](https://github.com/MatiasRodriguez30) |
| Gonzalo Tapia | [linkedin](https://www.linkedin.com/in/gonzalo-nicolas-tapia/) | [@Gonzalo-Tapia](https://github.com/Gonzalo-Tapia) |
| Jonatan Cala | [linkedin](https://www.linkedin.com/in/jhonni-cala-196730308/) | [@cala-jhonni1046](https://github.com/cala-jhonni1046) |
| Federico Calafiore | [linkedin](https://www.linkedin.com/in/federico-calafiore/) | [@Fede1809](https://github.com/Fede1809) |
