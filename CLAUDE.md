# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

StartMed is a surgery-management system (Spanish domain): OR scheduling, insurance
authorizations, material/blood-product requests, pre-anesthesia evaluation, patient
prep, and informed consents. Laravel 13 / PHP 8.3 / MySQL 8.4, Vite 8 + Tailwind 4,
PHPUnit 12. Code, comments, and domain names are in Spanish — follow that convention.

## Commands

```bash
composer run dev            # server + queue worker + vite concurrently
php artisan serve           # server only (http://127.0.0.1:8000; Laragon vhost: http://startmed.test)
npm run dev                 # vite only

php artisan test                        # full suite (SQLite in-memory, see phpunit.xml)
php artisan test --filter=ModelosTest   # single test class/method
composer run test                       # clears config cache first, then runs tests

./vendor/bin/pint          # code formatter (Laravel Pint) — run before finishing

php artisan migrate:fresh --seed   # recreate dev DB from scratch
php artisan db:show                # list tables; db:table cirugia for columns/indexes
```

Dev DB is MySQL (`startmed`). Tests use SQLite `:memory:` and never touch dev data.

`composer run dev` deliberately **excludes `php artisan pail`**: Pail needs the
`pcntl` extension, which does not exist in PHP for Windows, and the script uses
`--kill-others`, so including it killed the other processes on startup. Logs are in
`storage/logs/laravel.log`.

**Stale `public/hot`**: if Vite is killed abruptly it leaves that file behind, and
every page then renders with no CSS at all (Blade points assets at a dev server that
is not running). Delete it or restart `npm run dev`. Verifying a page by curl after
`npm run build` requires removing it first.

### Seed users

All demo users except `admin` use password `demo1234`; each lands on the panel its
role allows. All of them, `admin` included, ask for a second-factor code generated from
the public demo secret (see Authentication).

**The staff login offers them** in a collapsed panel (`App\Support\UsuariosDemo`,
`config/demo.php`): the demo QR, one «Entrar» button per account (a plain POST to `/login`
with its credentials, so it still goes through the rate limit and the code) and, in `local`,
a link to María García's portal. Publishing a password on a public page is only acceptable
for a demo account, so being listed in `demo.usuarios` is not enough: the account must
exist, be active and **hold the public demo secret**, which only `DemoSeeder` (local) gives.
A real install, where `admin` exists without that secret, never shows anything even with
`DEMO_LOGIN` on (the default). The listed passwords must match what the seeders set;
`UsuariosDemoLoginTest` checks it. The code screen offers the QR again for a pending demo
account.

**The portal's door offers demo patients the same way** (`/portal/ingresar`, list in
`demo.pacientes`), each with a POST to `/portal/entrar-demo/{documento}`
(`Portal\DemoController`) that logs in without the email, also in production. A patient
is demo only if listed **and** active, with DNI and an email at `demo.dominio_pacientes`
(`example.com`, reserved by RFC 2606, so no real patient can have it); `DemoSeeder` sets it.
So a real patient's DNI added to the list still cannot get in. It lives apart from
`AccesoController` on purpose: that flow's rule (the response never depends on the DNI)
stays untouched, and this entry only answers differently for the listed, public DNIs.
Its limiter `portal-demo` is per IP and generous, like the staff login.

**Production never seeds the demo by itself**, on purpose: `DemoSeeder` keys surgeries by
patient + a date relative to today, so seeding on every container start would add a new
set of surgeries each day. `php artisan demo:reiniciar` (`ReiniciarDemo`) wipes the
database and seeds it again; it is run by hand against Render's external database before a
presentation (README, «Preparar la demo»), shows the target host/database and asks for
confirmation. Its test needs `DatabaseMigrations`, since `migrate:fresh` cannot run inside
`RefreshDatabase`'s transaction. **Run it with the server's `APP_KEY`**: the second-factor
secret is `encrypted`, so seeding with a laptop's key leaves secrets Render cannot decrypt.

**An unreadable secret fails closed, never open, and never with a 500.**
`Usuario::tieneDobleFactor()` / `tieneSecretoDobleFactor()` look at the raw column without
decrypting, so the login still asks for a code; the secret itself is read only through
`DobleFactor::secreto()`, which catches `DecryptException`, logs it (no value) and returns
null, so no code matches until an admin resets it. The login page reads the demo accounts'
secrets to build its panel, so a throw there would take the login down for everyone. Do
not read `secretoDobleFactorUsuario` directly outside `DobleFactor`; `SecretoIlegibleTest`
covers it.

| user                  | role                            |
| --------------------- | ------------------------------- |
| `admin` / `admin1234` | Administrador (sees everything) |
| `gonzalez`            | Gestor de quirófano             |
| `perez`, `lopez`      | Cirujano                        |
| `ramos`               | Anestesista                     |

## Architecture

This is a database-first Laravel app: the schema follows an existing data-model
design, not Laravel conventions. Understanding the schema conventions is essential
before touching models or migrations.

### Schema conventions (deliberate, do not "fix" to Laravel defaults)

- **Data-model naming, not Laravel.** Tables are `PascalCase` (`Cirugia`,
  `PedidoMaterial`), PKs are `idXxx`, columns are `camelCase`. `Persona` is the lone
  exception — it uses `snake_case` (kept from the original design).
- **No timestamps.** No table has `created_at`/`updated_at`; every model declares
  `public $timestamps = false`.
- **Soft deletes are manual.** `fechaBaja*` / `fechaHoraBaja*` columns mark deletion.
  Laravel's `SoftDeletes` trait is not used.
- **State via date ranges.** State tables (`CirugiaEstado`, `QuirofanoEstado`, …)
  record history with `fechaInicio*` / `fechaFin*` rather than overwriting a status
  column.
- **Dates are Argentine local time, with no zone.** Date columns are `DATETIME` and
  hold the time exactly as staff type it, so the app runs on
  `America/Argentina/Buenos_Aires` (`APP_TIMEZONE`), not UTC. With UTC, `now()`
  wrote and compared 3 h off from those values (the portal's 48 h window,
  "today's surgeries", audit times). Argentina has no daylight saving, so local
  time without a zone has no ambiguous hours. Do not switch back to UTC without
  converting every form input and every displayed date.
  **The one exception is `Auditoria.fechaHoraAuditoria`, stored in UTC**: an audit
  record has to be unambiguous when read outside the app. The model converts both
  ways (assign `now()`, read an Argentine-time Carbon), so callers never deal with
  it; `getRawOriginal()` shows the UTC value. Rows from before the switch were
  already UTC, since the app used to run on UTC.
- **Explicit FK names** (`fk_<tabla>_<ref>`) — Laravel's autogenerated names exceeded
  MySQL's 64-char limit.
- **Windows lowercases table names** (`lower_case_table_names=1`): `Cirugia` is stored
  as `cirugia`. `php artisan db:table cirugia` works, `db:table Cirugia` does not.
  Columns keep their casing. This is case-insensitive on Windows/MySQL but **matters
  for a Linux deploy** — migrations and models must use one consistent string.

### Migrations

13 domain migrations (`2026_07_31_1001xx_…` through `…_101300`), one per module, each
creating its tables in dependency order and dropping them in reverse so
`migrate:rollback` stays clean. The three leading `0001_01_01_*` migrations are
Laravel scaffolding — of the default `users` migration, **only the `sessions` table
survives** (the DB session driver needs it); the `users` table was removed on purpose.

### Models

69 models in `app/Models/`, one per domain table, ~162 relations. **Relation names
derive from the FK column, not the target table**, so multiple FKs to the same table
don't collide — e.g. in `Cirugia`: `paciente()` (idPersonaPaciente→Persona),
`cirujano()` / `anestesista()` (idPersonal\*→Personal). When adding relations, follow
this column-based naming.

`tests/Feature/ModelosTest.php` reflects over all 69 models and their relations,
asserting each table + PK exists, each relation compiles to SQL, and every referenced
column (FK, owner/local key, pivot) exists. **Adding a table without its model, or
renaming a column without updating the model, breaks this test** — it is the guardrail
for schema/model drift.

The models were generated from the live FK graph (`information_schema`), so relation
names follow that mechanical rule. Careful: the relation to `TipoASA` is `tipoAsa()`
(derived from the column `idTipoAsa`), not `tipoASA()`. When unsure, grep the model
rather than guessing.

A current coverage has no `fechaFinPlanObraSocial`, or one in the future (a scheduled
end still counts as current). That rule exists twice on `PlanObraSocial`, and only
there: the `vigentes()` scope for queries and `estaVigente()` for a loaded model.
Never write `whereNull('fechaFinPlanObraSocial')` — that is how the gestor's forms once
hid coverages the patient still saw as current in the portal.

At most one current coverage per patient has `esPredeterminadaPlanObraSocial`; the
portal keeps it that way inside a transaction. **Create coverages only through
`PlanObraSocial::agregar()`** — the gestor's patient screen and the admin's Personas
screen (`CoberturaPersonaController`), the create-surgery form and rescheduling all do. It marks the new one as the default when the patient has no current default, so the
gestor's forms always have something to preselect. Both of them (create-surgery and the
reschedule modal) list the default first and preselect it.

### Reading a surgery's state — `App\Support\ResumenCirugia`

Do not re-derive module state in controllers or views. `ResumenCirugia` wraps a
`Cirugia` and answers what it still needs before it can go ahead, resolving the
current record of each module (the row whose end date is `NULL`).

```php
Cirugia::with(ResumenCirugia::RELACIONES)->get()->map(fn ($c) => new ResumenCirugia($c));

$caso->estaLista();      // bool
$caso->pendientes();     // Collection<string> of what is missing
$caso->semaforo();       // 'exito' | 'aviso' | 'error'
$caso->asa();            // 'ASA III'
```

**Always eager-load with `ResumenCirugia::RELACIONES`** (plus `RELACIONES_EXPEDIENTE`
for the full case file). The class assumes everything is loaded and never queries;
`DashboardTest` and `PanelesTest` assert the query count does not grow with the number
of surgeries, so a missing relation surfaces as a failing test, not a slow page.

### Clinical files — `App\Support\GestorDocumental`

Where the expediente's attachments live: study results
(`CirugiaTipoEstudio.urlArchivoCirugiaTipoEstudio`) and swab results
(`HisopadoSarm.urlHisopadoSarm`). Backed by Cloudinary
(`GestorDocumentalCloudinary`), falling back to the `local` disk
(`GestorDocumentalLocal`) when `CLOUDINARY_URL` is unset — so a fresh clone can
`migrate:fresh --seed` and demo the whole thing without an account, and the suite
never hits the network.

It is an **interface resolved from the container**, unlike the static support
classes around it (`Auditor::foto()`, `Catalogos::buscar()`). That is deliberate:
it does network I/O, so tests and credential-less installs have to be able to swap
it. The binding is in `AppServiceProvider::register()`.

**A hemograma or a SARM result is identifiable health data, so nothing is ever
stored publicly.** That single fact drives the whole shape of the class:

- Uploads use Cloudinary's `type: authenticated`. A public asset is served to
  anyone holding the link, with no session — that is the difference between a lab
  result that leaks by copy-pasting a URL and one that does not.
- `guardar()` returns an **opaque puntero, never a URL**, and that is what goes in
  the column. Delivery URLs are built by `urlTemporal()`, signed and expiring, at
  the moment of display — persisting one is pointless because it expires.
- The columns are named `urlXxx` because the original data model named them that;
  what they hold is a pointer to the document in the gestor, which is what they
  were for. **Do not "fix" them to hold a URL.**
- Punteros carry a backend prefix (`cloudinary:…` / `local:…`) so a DB seeded
  against one backend and served by the other surfaces as a "file not available"
  notice instead of resolving against the wrong account.

Delivery goes through the app, never a direct link: `cirugias.estudios.archivo` and
`cirugias.hisopado.archivo` check the role and the record's ownership, then redirect
to a freshly signed URL. Cloudinary's side uses `privateDownloadUrl()`, which
expires and does not go through the delivery CDN — so the account setting that
blocks PDF delivery does not apply, and study results are mostly PDFs. The portal's
`portal.cirugias.estudios.archivo` does the same for the patient.

"Ver" links open the file in a **new tab**, so when delivery fails these routes answer
`documentos/no-disponible` (503) — a standalone page with no layout and a "close tab"
button — **never a redirect back to the screen**: that left a second copy of the portal
or the expediente open in the new tab. Views also ask
`GestorDocumental::reconoce($puntero)` — a format-only check, no network — and show
"no disponible" instead of a link that is known to fail (a DB seeded against the local
disk served with Cloudinary, which is the case for every demo study when
`CLOUDINARY_URL` is set locally). An asset deleted on Cloudinary's side is not caught by
either: `privateDownloadUrl()` signs without asking, so the tab shows Cloudinary's own
error.

Two rules when extending it:

- **Write the puntero and the "uploaded" marker together.** Marking a study
  `fechaSubidaCirugiaTipoEstudio` when the upload failed is what the old mock did —
  it showed "Subido" with nothing behind it. `DocumentoNoDisponible` exists so the
  controllers can flash a message instead of a 500.
- **Never delete the remote asset on the write path.** `ReprogramarCirugiaService`
  clones `CirugiaTipoEstudio` rows pointing at the same puntero, so two rows can share
  one file — same reason every other deletion in this app is logical.

Validation for every attachment is one constant, `GestorDocumental::REGLAS_ARCHIVO`
(pdf/jpg/png, 20 MB), without `nullable`/`required` — each form prepends the one it
needs. `GestorDocumentalTest` covers the round trip, the rejections, the failure path
and the signing.

A study result is uploaded and served through `App\Services\ResultadoEstudioService`,
shared by the staff expediente and the patient portal: it is the one place that writes
the puntero and `fechaSubidaCirugiaTipoEstudio` together. Do not call
`GestorDocumental::guardar()` for a study from a controller.

**Replacing a file orphans the old one, and nothing on the write path cleans it up**
— re-uploading a study result or a hisopado adjunto overwrites the puntero column;
the previous Cloudinary asset stays in the account with nothing pointing at it,
forever, unless something removes it. `App\Console\Commands\LimpiarDocumentosHuerfanos`
(`documentos:limpiar-huerfanos`) is that something: it lists Cloudinary assets under
the configured folder, diffs them against every puntero still referenced by
`CirugiaTipoEstudio`/`HisopadoSarm`, and reports what nothing points to anymore.

Two decisions there are deliberate, not oversights:

- **It only reports by default.** `--borrar` is required to actually delete, and
  `routes/console.php` schedules the command **without** that flag — weekly, output
  appended to `storage/logs/documentos-huerfanos.log` (its own file, so a printed
  table doesn't clutter `laravel.log`). Deleting clinical files unattended is exactly
  the kind of hard-to-reverse action that should not run on a cron with nobody
  looking; the reasoning behind that call lives in the command's own docblock, not
  just here.
- **The folder is scoped per environment on purpose.** `config('cloudinary.carpeta')`
  defaults to `startmed-{APP_ENV}`, not a fixed `startmed`. If two environments ever
  share one Cloudinary account (e.g. testing a deploy with a personal account before
  a proper org one exists) but have separate databases, running this command from
  either one against a shared, unscoped folder would flag the *other* environment's
  still-referenced files as orphans — they don't appear in **this** database. Folder
  isolation makes that impossible structurally instead of relying on whoever runs the
  command to be careful. Overriding `CLOUDINARY_CARPETA` by hand opts back into a
  shared folder, so only do that when two environments are meant to share one.

The Cloudinary listing/deletion path itself is **not** covered by the automated
suite — it is real network I/O against a real account, which is exactly what
`GestorDocumentalTest::test_la_suite_nunca_corre_contra_cloudinary()` guards against.
`LimpiarDocumentosHuerfanosTest` covers what is network-free instead: the pointer
parser (`GestorDocumentalCloudinary::referenciaDe()`) and the "what's still
referenced" query, plus the no-op path when the resolved gestor is the local one.

### Seeders

`DatabaseSeeder` → `CatalogosSeeder` (reference tables) + admin user, then, **only in
`local`**, `DemoSeeder` (7 surgeries in different states, dates relative to today; María García
has two, one of them tomorrow so the portal's 48 h attendance prompt shows),
`ExpedienteSeeder` (prep, consent, pre-anesthesia questionnaire) and `HistorialSeeder`
(6 months of closed surgeries for the Dirección charts). All are idempotent.

In tests `app()->environment('local')` is false, so `$this->seed()` yields catalogs +
admin only; seed the demo classes explicitly when a test needs data.

### Authentication

Login uses the domain `Usuario` table via a custom guard, **not** Laravel's `users`
table. `config/auth.php`: guard `web` → provider `usuarios` (eloquent) → model
`App\Models\Usuario`.

`Usuario` (extends `Authenticatable`) bridges the custom schema to the guard:
`getAuthPassword()` returns `passwordUsuario`; the `'passwordUsuario' => 'hashed'` cast
hashes on assignment; `getRememberTokenName()` returns `null` (no remember_token column,
so "remember me" is disabled). Login is by `nombreUsuario`, and `LoginController`
rejects users whose `fechaBajaUsuario` is set.

**Login rate limits count failures per account, not requests per IP.** `LoginController`
allows 5 wrong passwords per `nombreUsuario` + IP (`RateLimiter`, 1 min) and clears the
counter on a correct one; the route's named limiter `login` is only a generous per-IP flood
guard (60/min), and `login-codigo` limits per session plus the same per-IP cap. It used to
be `throttle:6,1`, which broke wherever many people share one public IP (the hospital's
wifi, the audience of a demo): together they could log in 6 times a minute. That form also
uses **one key per IP for every route that carries it**, so unrelated routes drained each
other's quota. Do not go back to it for login.

**Staff login has an optional second factor: TOTP from an authenticator app**
(`App\Support\DobleFactor`, `Auth\DobleFactorController`, `pragmarx/google2fa`, config
`config/doble_factor.php`). Three nullable columns on `Usuario`:
`secretoDobleFactorUsuario` (cast `encrypted`), `fechaConfirmacionDobleFactorUsuario` (the
factor is active only when set) and `codigosRecuperacionDobleFactorUsuario`
(`encrypted:array`). They are not fillable and are in `Auditor::RESERVADOS`. A user without
a confirmed secret logs in as before. With one, `LoginController` checks the password with
`Auth::validate()` (no session yet), stores the pending user in the session
(`DobleFactorController::SESION`, 5 min) and redirects to `/login/codigo`; the guard's
session opens only after a valid code. Decisions that are deliberate:

- **A code is spent once used** (`Cache::add` per user and time step, atomic), and 5 wrong
  codes lock that user's second step for 15 min (`RateLimiter`, per user). The route's own
  limit is the named `login-codigo` (see the rate limits above).
- **Demo accounts share a public secret** (`doble_factor.secreto_demo`, default in the
  config). `DemoSeeder` (local only) gives it to `admin`, `gonzalez`, `perez`, `lopez` and
  `ramos`, **never to `panel`**, which is a real account. Anyone who scans its QR can log in
  to the demo; their password is public anyway. An account is "demo" because its secret
  equals that value (`DobleFactor::esCuentaDemo()`), so it skips the per-user lock and the
  replay check: they protect nothing there, and in a presentation they would make the
  audience lock each other out. The E2E helper computes the code from the same secret.
- Rotating `APP_KEY` without re-encrypting makes every secret unreadable: users would have
  to enable the factor again.

**Each user enables it from «Seguridad»** (`/cuenta/seguridad`, `SeguridadController`, the
shield button in the `layouts/app` header; no `rol:`, it is the user's own account).
Enabling is two steps on purpose: `iniciar` (asks the password) saves a new secret
**unconfirmed** and the page shows its QR, `confirmar` activates it with the first code. A
badly scanned QR therefore never locks anyone out, because an unconfirmed secret does not
make the login ask for a code. The QR is an inline SVG built server-side
(`bacon/bacon-qr-code`), never an image from an external QR service, since it carries the
secret. Confirming hands out 8 recovery codes **once**, through a flash
(`SeguridadController::CODIGOS`): the column stores only their SHA-256 (random 10-char codes,
so no slow hash is needed), so they cannot be shown again, only regenerated (password). On
`/login/codigo` an input with letters is treated as a recovery code, spent under
`lockForUpdate`. Disabling asks the password; cancelling a half-done activation does not.
Demo accounts cannot change their factor here (`'demo'` validation error): someone in the
audience would replace the shared secret with their own phone's.

Enabling, disabling and regenerating codes are audited (`Auditor::DOBLE_FACTOR`), even though
the user acts on their own account and not as an administrator: they are security changes.
**An admin resets someone else's factor** from the user's edit screen
(`DELETE /admin/usuarios/{usuario}/doble-factor`, `UsuarioController::restablecerDobleFactor`),
for whoever lost both the phone and the recovery codes: it clears the three columns and the
per-user lock (`DobleFactor::quitar()`, shared with «Seguridad») and is audited. Not on their
own account (that would skip the password «Seguridad» asks for) and not on a demo account.
Whether the factor is mandatory for staff is still an open decision.

**Patients authenticate through a second guard, `paciente`**, which authenticates a
`Persona` directly (provider `pacientes`; `Persona` implements `Authenticatable`, no
password, no remember token). It exists because `Usuario` hangs off `Personal` and a
patient has no staff record. The portal lives under `/portal` (route names `portal.*`,
layout `layouts/portal`) — not `/pacientes`, which is the staff's patient list. Staff
routes use `auth:web` explicitly so they never depend on which guard is the default.
Inside the portal, every route that takes `{cirugia}` goes in the `cirugias/{cirugia}`
subgroup, whose `cirugia.del.paciente` middleware returns **404** (not 403) when the
surgery is someone else's; `PortalContratoTest` fails if a `{cirugia}` route is added
outside it. In `local` only, `/portal/entrar-local/{documento?}` logs in as a demo
patient (María García by default); everywhere else the way in is the flow below.

**The portal and the staff have separate session cookies** (`App\Http\Middleware\SesionPorArea`,
prepended to the `web` group and placed before `StartSession` in the priority list):
`/portal/*` uses `<session.cookie>-portal`, everything else the plain one. With a single
session, both guards shared one CSRF token, so logging out of the portal gave a 419 on a
staff login form open in another tab, and logging out of the staff (`invalidate()`) also
logged the patient out. Now each side logs out completely without touching the other.
The area is decided **by URL**, which turns "every patient route lives under `/portal`"
from a convention into a requirement: a patient route outside it (an email-confirmation
link, say) would not find the patient's session. The staff preview
`/cirugias/{cirugia}/portal-paciente` is staff, correctly.

An expired CSRF token (a form left open longer than `SESSION_LIFETIME`) no longer shows
Laravel's bare «419 Page Expired»: `bootstrap/app.php` redirects back with an `aviso` and
the input (minus the password and files). JSON requests still get the 419.

**Patient access: DNI → signed one-time link by email** (`Portal\AccesoController`,
`App\Support\EnlaceAccesoPaciente`, `App\Mail\EnlaceAccesoPortal`; no new tables).
`POST /portal/ingresar` finds the one active `Persona` with that DNI (`TipoDocumento`
«DNI», a protected catalog row) and mails a `URL::temporarySignedRoute` link valid 15
minutes. The one-time part is a nonce kept in Cache, tied to the `idPersona`: asking for a
new link replaces the old one. The link's GET only validates and shows an «Entrar» button;
the POST of that button burns the nonce and logs in. A mail client that opens links to scan
them would otherwise spend the nonce before the patient clicks. Logout invalidates the
portal's session entirely; a staff session in the same browser is a different cookie and
stays open. Decisions that are deliberate, not oversights:

- **The response never depends on the DNI.** Same 302, same flash, same timing-relevant
  work, whether the DNI exists, has no email, is duplicated, is deactivated, or is
  rate-limited. The mail is built and sent after the response (`defer()`, no queue: the
  deploy has no worker). Any difference would let someone probe which DNIs are patients.
- **The per-DNI limit (3 per 15 min, `RateLimiter`, keyed on the normalized DNI whether or
  not it exists) can be spent by anyone who knows another person's DNI**, and the patient
  never learns the link did not arrive. That cost is accepted on purpose, because showing a
  different message when limited would reveal which DNIs exist. The one mitigation allowed
  is the generic guidance in the always-shown message («probá de nuevo en unos minutos o
  consultá en recepción»), identical in every case. Do not make the limited case say
  anything else. There is also `throttle:5,1` per IP on the POST.
- **`emitir()` and `consumir()` run inside `Cache::lock` per persona (same key).** Without
  it an old link could pass the check and then delete the nonce of a link requested a
  moment later. Verifying and deleting is one step under the lock; if the lock is not
  obtained within 2 s the link counts as invalid (`consumir`) or nothing is sent
  (`emitir`, logged). Needs a cache store with locks: `database` (uses the `cache_locks`
  table from the base migration), `array`, `file`, `redis`.
- **The link is never written anywhere.** With `MAIL_MAILER=log` the whole mail, link
  included, lands in the log and anyone who reads it logs in as the patient. So outside
  `local` and `testing`, if the default mailer is `log` or `array` (or a `failover` /
  `roundrobin` that includes one of them, resolved recursively), nothing is emitted or
  sent and a `Log::error` is written **without** link, token or DNI. In those environments
  patients get no email until a real mailer is configured. Known limit: only the `log` and
  `array` transports are recognised; a custom mailer that dumps mail elsewhere is not.
  The check is `App\Support\MailerSeguro::exponeLosMails()`, shared on purpose: **any
  mail carrying a link that grants something** (logging in, confirming a new email) asks
  it before emitting the link, not just the access flow.

**Changing the email is the same pattern, one more time** (`Portal\CambioEmailController`,
`App\Support\EnlaceCambioEmail`). The patient asks from `/portal/perfil` (with a session);
a one-time signed link goes to the **new** address, and the stored email does not change
until it is confirmed — a typo must not lock the patient out of the portal. Same nonce +
`Cache::lock` + GET-shows/POST-consumes as the access link, so a newer request voids an
older link and an old link can never overwrite a later change. Deliberate differences:

- **Confirming needs no session** (its routes sit next to `acceso.*`, outside
  `auth:paciente`): the patient may open the mail on a phone where they never logged in.
  Receiving the link in that mailbox is the proof; the request itself was made logged in.
- **The new address lives in Cache with the nonce, not in the URL.** What gets confirmed
  is what the patient asked for, not what the link says.
- **The old address gets `AvisoEmailCambiado`**, with no link and without naming the new
  address. Since access links follow the email, this is the owner's only signal if someone
  with their open session redirected them elsewhere.

**Mail in production goes through Brevo's HTTP API, not SMTP** (`MAIL_MAILER=brevo`,
`BREVO_API_KEY`). Render's free plan blocks outbound SMTP ports (25/465/587), so no SMTP
server ever connects from the deploy — do not "simplify" this to `smtp`. Laravel has no
native Brevo transport: `symfony/brevo-mailer` is registered with `Mail::extend('brevo')`
in `AppServiceProvider::boot()`, and it throws naming `BREVO_API_KEY` when the key is
missing. Brevo was chosen because there is no own domain: its free plan sends from a
single verified address, which must match `MAIL_FROM_ADDRESS`. Local stays on `log`
(or Mailpit), tests on `array`. Setup and troubleshooting are in the README.

Password reset by email is **not** configured (`config/auth.php` `'passwords' => []`) —
`Usuario` has no email column; the address lives in `Personal.mailInstitucional` /
`Persona.contacto_email_direccion`, and the official channel hasn't been chosen yet.

### Authorization

The `rol` middleware (`App\Http\Middleware\VerificarRol`) gates routes by domain role,
read from `RolPersonal` counting only current assignments. `Administrador` passes every
check without holding each functional role.

```php
Route::get('/cirujano', CirujanoController::class)->middleware('rol:Cirujano');
```

**Permission and membership are two different questions.** `Usuario::tieneRol()` answers
*can they enter* — it carries the `Administrador` wildcard, and it is what the middleware
uses. `Usuario::tieneRolPropio()` answers *is this their work* — same check without the
wildcard. The sidebar uses the second one: an admin who is not also a gestor has no
business seeing the OR panels listed as if they were theirs, even though typing the URL
still works. An admin who *does* hold a functional role sees both blocks. Anything that
decides visibility (menus, empty states) wants `tieneRolPropio`; anything that decides
access wants `tieneRol`.

**A role lets you in; modifying a surgery also takes being on its team.** Every write
on `/cirugias/{cirugia}` that a Cirujano or Anestesista can run carries the
`cirugia.del.equipo:<roles>` middleware (`App\Http\Middleware\CirugiaDelEquipo`), backed
by `Usuario::puedeModificarCirugia()`: the gestor (and the admin) modify any surgery, a
cirujano or anestesista only the ones where they are the titular
(`idPersonalCirujano` / `idPersonalAnestesista`). The expediente view reads the same rule
(`$puedeModificarComoCirujano` / `$puedeModificarComoEquipo`), so it does not offer
buttons that would 403. Reads stay open: any staff can view an expediente and download
what it shows. `CirugiaAccionesTest::test_toda_escritura_del_equipo_sobre_una_cirugia_verifica_pertenencia`
fails if a new write route is added outside the two route groups that apply it.

`Usuario::rutaInicial()` decides where a user lands after login — panels differ per
role, so sending everyone to `/dashboard` produced a 403 right after a correct login.
`/` (route name `inicio`) resolves it; users with no role get the `sin-acceso` view
instead of a bare 403. Without a staff session, `/` shows `home`, the selector between
the patient portal and the staff login. **It does not look at the patient's session, and
cannot**: `SesionPorArea` picks the cookie by URL and `/` is staff, so the patient's
session simply is not there (a test with `actingAs(..., 'paciente')` would pass anyway,
because it skips cookies). A logged-in patient sees the home and «Ingresar como
paciente» takes them to their portal, since `/portal/ingresar` redirects whoever already
has a session.

The `Paciente` role is still in the `Rol` catalog (and protected there) but **nothing reads
it any more**: patients authenticate through the `paciente` guard, never through `Usuario`,
so `rutaInicial()` has no branch for it and a staff user holding only that role lands on
`sin-acceso`. Whether to drop the role is an open team decision; until then it is an unused
option in the user form.

### Routing / frontend

Server-rendered Blade — there is no React and no JSON API. The only app JavaScript is
`resources/js/app.js`: the mobile sidebar toggle, the `<dialog>` confirmation handler
(see Brand and UI components) and the assistant widget (see Asistente).

| route | role | view |
|---|---|---|
| `/dashboard` | Gestor de quirófano, Dirección médica | `dashboard` |
| `/cirujano` | Cirujano | `paneles/cirujano` |
| `/anestesista` | Anestesista | `paneles/anestesista` |
| `/direccion` | Dirección médica | `paneles/direccion` |
| `/cirugias/{cirugia}` | any authenticated | `cirugias/show` |
| `/cirugias/{cirugia}/portal-paciente` | any authenticated | `cirugias/portal-paciente` |
| `/admin` (índice de catálogos), `/admin/catalogos/…` | Administrador | `admin/inicio`, `admin/catalogos/*` |
| `/admin/usuarios/…`, `/admin/consentimientos/…`, `/admin/precios/…`, `/admin/auditoria` | Administrador | `admin/*` |
| `/admin/cuestionario/…` | Administrador, **Anestesista** | `admin/cuestionario/*` |

The patient portal (guard `paciente`, see Authentication) has its own table. Route names
are `portal.*`; everything except the access and email-confirmation links requires
`auth:paciente`.

| route | access | view |
|---|---|---|
| `/portal/ingresar`, `/portal/acceso/{persona}/{nonce}` | public (DNI → one-time link) | `portal/ingresar`, `portal/acceso-confirmar` |
| `/portal/entrar-local/{documento?}` | public, **`local` only** | — (logs in as a demo patient) |
| `/portal` (próximas), `/portal/historial` | patient | `portal/cirugias/lista` |
| `/portal/cirugias/{cirugia}/{seccion?}` | patient, **own surgery** (else 404) | `portal/cirugias/show` + `secciones/*` |
| `/portal/perfil` (data, contact, coverages, email) | patient | `portal/perfil` |
| `/portal/perfil/email/confirmar/{persona}/{nonce}` | public (one-time link) | `portal/cambio-email-confirmar` |

The surgery detail is one view with a tab per section, each a partial in
`portal/cirugias/secciones/`: `resumen`, `estudios`, `preanestesica`, `preparacion`,
`consentimiento`, `turnos`, `contacto`. They are declared in
`Portal\CirugiaController::SECCIONES` (label + icon), which also constrains `{seccion}`;
a new tab goes there plus its partial. Its writes (asistencia, estudios, preanestésica,
consentimiento, contacto) are POSTs under the same `cirugias/{cirugia}` subgroup.

Three layouts: `layouts/app` (sidebar + header, for staff screens), `layouts/guest`
(staff login) and `layouts/portal` (the patient portal: top nav with Próximas /
Historial / Perfil; with `@section('pantalla-ingreso')` it drops the nav and centres a
card over the institutional background, for screens reachable without a session). Views
use `@extends` / `@section('contenido')`.

### Administración — the only write side of the app

`/admin` is where the master data the other sections consume gets loaded, and where
users are created. It is no longer the *only* place that writes — creating and
rescheduling surgeries writes too (`CirugiaCreacionController`,
`ReprogramarCirugiaService`) — but those paths do **not** go through `Auditor`, so the
audit trail currently covers administration only, plus each user's changes to their own
second factor.

**One door for the catalogs, a section for each module.** The sidebar carries an
`Administración` group (items declared in `App\Support\Navegacion::SECCIONES`, drawn by
`partials/nav.blade.php`, opened by the `titulo` key) with one
item per module — Usuarios, Consentimientos, Cuestionario preanestésico, Proveedores y
precios, Auditoría — plus `Catálogos`, which points at `/admin`. Each item stays marked
across its own screens through `activaEn` (`admin.usuarios.*`, …); `Catálogos` takes an
array of patterns because its index and its tables live under different route names.

`/admin` is now *only* that index: the hub that groups the 27 master tables. **Resist
adding per-catalog shortcuts to the sidebar** — that is the part of the old "one door"
rule that still holds. They would duplicate the index, and a label like "Materiales"
promises a module while delivering one table out of the four in its group. A module,
on the other hand, is a screen of its own and earns its row.

**Inside a module, `<x-catalogos-relacionados :slugs="[…]" />` links the catalogs that
feed it** — Materiales/Proveedores/Tipos de medida on `/admin/precios`, Roles/Tipos de
documento on `/admin/usuarios`, Tipos de cirugía on `/admin/consentimientos`. That last
one is not a convenience: the consent listing *is* the active `TipoCirugia` rows, so a
procedure missing from the catalog does not show up as "Sin plantilla" — it does not show
up at all, and nothing on the screen reveals the gap. Its empty state links the catalog
for the same reason. A second door, not a move: the catalog still lives in
`/admin`, which is the only thing guaranteeing all 27 are reachable
(`CatalogosTest::test_el_indice_lleva_a_todos_los_catalogos`). Labels come from the map
and `Catalogos::buscar()` aborts on an unknown slug, so a typo fails on render instead
of shipping a dead link. Only catalogs the screen actually consumes belong there —
this is not a place to relocate the ones that have no module yet.

**Catalogs are driven by a map, not by 26 controllers.** `App\Support\Catalogos`
declares the 27 master tables (slug → model, labels, group, soft-delete column, fields);
`Admin\CatalogoController` + `CatalogoRequest` + two Blade views serve all of them.
**To add a catalog, add an entry to that map — do not write a controller.** Most tables
fit `Catalogos::simple()`, which derives `nombre<X>` / `fechaBaja<X>` from the model's
PK. Declare the odd ones explicitly: `Rol` uses `fechaHoraBajaRol` and `Establecimiento`
uses `fechaEstablecimiento`. Field types come from `Catalogos::TIPOS`.

`CatalogosTest::test_el_mapa_coincide_con_el_esquema` is to the map what `ModelosTest`
is to the models: it checks every declared column exists, is fillable, and uses a known
type. It also renders the index and the create form of every one.

**Deleting is always logical** — write `now()` into the `fechaBaja*` column, offer
reactivation, never `DELETE`.

**Some catalog rows are code, not data.** The app matches catalog names as literal
strings — `Usuario::tieneRol()` looks for `'Administrador'`, and the `rol:` route
middleware, the sidebar and the assistant look for the five functional role names; the panels look for
`'Realizada'`, `'Suspendida'`, `'Aprobada'`, `'Completada'` and the six material states
*in precedence order*; the create-surgery and rescheduling flows look for
`'En espera de confirmación'`, `'En espera'`, `'A reprogramar'`, `'Reprogramada'` and the
three `EstadoHisopadoSarm` values; `cirugias:check-reprogramar` looks for `'Confirmada'`
and `'Asistencia de paciente confirmada'` (the latter is also what the patient portal
writes when they confirm attendance). Renaming one of those rows from the ABM breaks the
app **without raising anything**: indicators silently go to zero. So each catalog declares
its load-bearing rows in the map, and `CatalogoController::protegerFilaDelSistema()`
blocks both `update` and `destroy` for them (the listing marks them "Del sistema" and
drops the deactivate button; the edit form explains why and hides its submit).

```php
'protegidos' => ['Realizada', 'Suspendida', 'En riesgo'],
'motivoProteccion' => 'Los paneles cuentan las cirugías buscando estos estados…',
```

**Adding a new literal comparison against a catalog name means adding that name to
`protegidos`.** `CatalogosTest::test_toda_fila_protegida_existe_en_el_catalogo` keeps the
declared list from drifting away from what is actually seeded.

An admin also cannot remove their own `Administrador` role or deactivate their own user,
which together with the above makes a zero-admin state unreachable through the UI.

**Creating a user writes four tables** in one transaction: `Persona` → `Personal` →
`Usuario` → `RolPersonal`. Roles go through `Personal::sincronizarRoles()`, **not
`sync()`** — `RolPersonal` is history, so dropping a role sets
`fechaHoraBajaAsignacionRolPersonal` and leaves the row. Passwords are assigned in plain
text (the `hashed` cast on `Usuario` does the rest); there is no email reset, so
`/admin/usuarios/{usuario}/clave` is the only way to replace one.

**Consent templates are versioned, not edited** (`Admin\ConsentimientoController`,
`/admin/consentimientos`). They are deliberately outside the catalog map: one longText
per `TipoCirugia` with a validity range, so publishing closes the current version
(`fechaFinConfigConsentimiento = now()`) and opens a new one, the same way the schema
models every other history. A version that nobody signed can still be corrected in
place; once `ConsentimientoPaciente` rows point at it, only a new version is allowed —
otherwise the audit trail would claim a signed consent came from text that has since
changed. What patients signed is never at risk either way: `ConsentimientoPaciente`
keeps its own immutable `textoRenderizadoConsentimiento` plus a SHA-256.

`App\Support\Consentimiento` owns the `{{paciente}}` / `{{dni}}` / `{{procedimiento}}` /
`{{cirujano}}` markers and resolves them — for the real document, for the admin preview,
and for `ExpedienteSeeder`, which used to carry its own copy. **An unknown marker is a
validation error, not a warning**: it would survive into the document the patient signs
and nobody would notice until after the signature.

**The pre-anaesthesia questionnaire freezes once answered** (`Admin\CuestionarioController`,
`/admin/cuestionario`). Same versioning idea as consents, but the rule is stricter and for
a different reason: `ResumenCirugia::cuestionario()` reads the question and option text
**live** from `ConfigTipoExamenPreAnestesicoPregunta` — there is no snapshot here. Editing
a question after somebody answered it would retroactively change what that patient was
asked. So a version is editable only while it is current *and* unanswered; publishing a
new one clones the whole tree so it can be tweaked. The three levels (version → questions
→ options) live on **one screen with many small forms**, which keeps the project's
near-zero JavaScript.

It is also **the one `/admin` module that is not the administrator's alone**: an
`Anestesista` has full access, because what a patient is asked before being anaesthetised
is a clinical decision and they are the one who knows it. Nothing in the controller checks
roles — the guards that matter (frozen once answered, `Auditor` recording who did what
from `auth()->id()`) are state-based and apply to both. Its routes therefore sit in
**their own group** in `routes/web.php` with `rol:Administrador,Anestesista`: nested group
middleware is merged, not replaced, so leaving them inside the `rol:Administrador` block
would still bounce an anaesthetist. The sidebar item carries both roles, and since the
`Administración` label hangs off the Usuarios item, an anaesthetist sees the entry in
their own list instead of under a heading that is not theirs.

**Supplier pricing hangs off the unit of sale, not off the supplier**
(`Admin\PrecioController`, `/admin/precios`). `MaterialProveedor` says only *who sells
what*: `idMaterial` + `idProveedor` and nothing else. Price
(`precioExternoMaterialProveedorTipoMedida`), the supplier's catalog code and the
last-updated date all live one level down, on `MaterialProveedorTipoMedida` — a femoral
implant of 0.5 m and one of 1 m are two different billable articles from the same
supplier, with two prices and usually two SKUs. **Do not put a price back on
`MaterialProveedor`**: that is what this schema used to do, and it silently made every
presentation of a material cost the same. Neither table is a catalog (one is a relation
with attributes, the other a relation with a validity range), hence the dedicated screen.

Four rules the schema dictates: `fechaActualizacionPrecioMaterialProveedorTipoMedida` is
written by the controller whenever the price actually changes (nobody keeps it current by
hand); removing a unit **closes** `fechaFinAsignacionMaterialTipoMedida` instead of
deleting, so the history keeps what it used to sell for, and is different from
`disponibleMaterialTipoMedida`, which is "we sell it that way but have no stock";
unlinking a supplier **does delete** — that table has no baja column; and ordering a
material reads the price of the **unit being ordered** and copies it into
`PedidoMaterial.precioUnitarioPedidoMaterial`, so editing the quantity of an old order
never pulls in today's price list. `PedidoMaterial` keeps its own `idMaterial` /
`idProveedor` / `idTipoMedida` / unit price / subtotal, so no order history is lost when
the price list moves.

**Every write is audited.** No domain table has `created_at`, so there was no way to tell
who created a user or deactivated a catalog. `App\Support\Auditor` writes one `Auditoria`
row per admin action — who, when, which action, which record, and a JSON diff of the
fields that actually changed. `/admin/auditoria` reads it back, filterable by author,
action and table.

It is called **explicitly from the controllers**, not wired to Eloquent events: the point
is to record what an administrator did, not what a seeder or a test did. Three rules when
extending it:

- Capture `Auditor::foto($modelo)` **before** the save — saving resyncs the model's
  originals, so a diff taken afterwards is empty.
- Nothing is recorded when `getChanges()` is empty, so pressing save without editing
  doesn't pollute the log.
- `Auditor::RESERVADOS` keeps passwords out. Never add a credential field to a diff.

`Auditoria` is the one table that does **not** come from the original data model. It is
part of why `ModelosTest` expects 69 models and not the original 65 — the rest is the
Hisopado SARM module (+5) minus the `ProfilaxisAtbCirugia` pair it replaced (−2). The
arithmetic is spelled out in the test itself; keep it there when the count moves.

**Validation messages live in `lang/es/validation.php`.** `APP_LOCALE=es` with no
translations published makes Laravel print the raw key (`validation.required`), so a
new rule used in a form needs its line there.

### Brand and UI components

Colors come from the Hospital Universitario brand manual and live as Tailwind theme
tokens in `resources/css/app.css`: `hu-azul` `#003764`, `hu-dorado` `#C7A36E`,
`hu-gris` `#59595B`, used as `bg-hu-azul`, `text-hu-dorado`, … The `-claro`,
`-oscuro`, `-suave` and `-tenue` variants are **not** in the manual; they were derived
for hover, active state and backgrounds. Typeface is Montserrat (400/600/900),
self-hosted at build time.

Reusable components in `resources/views/components/` — prefer them over ad-hoc markup:
`boton`, `input`, `select`, `textarea`, `checkbox`, `alerta`, `tarjeta`, `estado`,
`metrica`, `icono`. Per the manual, `<x-boton>` defaults to a fully rounded confirmation
button and `forma="grupo"` gives the 12px radius used for button groups. The four form
components share one API (`nombre`, `etiqueta`, `valor`, `ayuda`, `requerido`) and each
handles its own `old()` value and validation error — keep that shape if you add another.

Flash messages: redirect `->with('exito' | 'error' | 'aviso' | 'info', '…')` and
`partials/flash.blade.php`, already included by `layouts/app`, renders it as `<x-alerta>`.

Destructive actions confirm through a native `<dialog>` (`components/confirmar.blade.php`,
rendered **once** by `layouts/app`), never `confirm()`. A form opts in by declaring its
copy — no JavaScript at the call site:

```blade
<form method="POST" action="…"
      data-confirmar-titulo="Dar de baja «Hemograma»"
      data-confirmar="No se borra: se puede reactivar cuando haga falta."
      data-confirmar-accion="Dar de baja">
```

The handler in `resources/js/app.js` is delegated, so it covers forms added later. That
file is still the app's entire JavaScript (sidebar, confirmation, assistant widget) —
keep it that way; a confirmation library would outweigh the whole bundle and fight the
brand tokens.

Icons are Material Symbols, loaded from a **subsetted** stylesheet. **A new icon must
be added to the `icon_names` list of the layout that renders it or it silently will not
render** — each of `layouts/app`, `layouts/guest` and `layouts/portal` carries its own
list, so an icon used in the portal goes in `layouts/portal.blade.php`. The `FILL` axis
is what makes the active nav item solid and the rest outline.

### Asistente — `App\Support\Asistente`

A floating chat (`<x-asistente>`, in `layouts/app` and `layouts/portal`) that explains
**how to use the system** to each role, backed by Gemini. Staff post to `/asistente`,
patients to `/portal/asistente` (it has to live under `/portal`: `SesionPorArea` picks the
cookie by URL). The response is streamed plain text, painted with `textContent`.

**It sees no system data — that is the design, not a missing feature.** No surgeries,
patients or states, not even the writer's name: the Gemini free tier may use what it is
sent to improve Google's products, and this is health data. Giving it read access (tool
calls over `ResumenCirugia`) needs a paid tier with no-training terms and is an open team
decision; do not add data to the prompt without that decision.

- **One provider-bound class.** `ProveedorAsistente` is an interface resolved from the
  container (same reason as `GestorDocumental`: network I/O); `ProveedorAsistenteGemini`
  talks to the REST SSE endpoint with Laravel's `Http` client (no SDK). It makes the
  request *before* returning the generator, so a 429 or a bad key becomes an HTTP status
  (503 / 502) instead of a broken stream.
- **The prompt is built from code** by `InstruccionesAsistente`: the menu per role from
  `App\Support\Navegacion` (the list the sidebar draws — that is why it was extracted from
  `partials/nav.blade.php`), portal tabs from `Portal\CirugiaController::SECCIONES`,
  catalogs and protected rows from `Catalogos`. Only what code cannot say lives in
  `resources/ayuda/{staff,paciente,gestor,cirujano,anestesista,direccion,administrador}.md`.
  It works on role names, not a `Usuario`, so tests and the evals build it without a DB.
- **Keep the guides honest.** A backticked path in those files must be a registered GET
  route, a new guide must be declared in `InstruccionesAsistente::archivos()`, and every
  role in `AYUDA_POR_ROL` must be a protected `Rol` row — `AsistenteTest` checks all three.
  When a screen changes, update its guide in the same PR.
- **Nothing is stored.** History lives in `sessionStorage` (keyed by area + user id) and
  travels with each request; `AsistenteRequest` caps it (20 turns, 500 chars per user
  message). Error logs never include what the user wrote.
- **Rate limit `asistente`** (`AppServiceProvider::boot()`), per user rather than per IP,
  with a separate key per limit — with the same key both limits share one counter.
- **No key, no widget**: without `GEMINI_API_KEY` the component renders nothing and the
  endpoint 404s. `phpunit.xml` blanks the key; tests use `Tests\Fakes\ProveedorAsistenteFalso`.
- `bootstrap/app.php` renders JSON for the two assistant paths: otherwise a 401/422 became
  a redirect that `fetch` followed silently, landing on the login HTML with a 200.
- **«Ir a …» buttons come from a server allowlist, never from the model.** The prompt asks
  the model to write each screen's path in parentheses; the widget adds a button only for
  paths in `data-destinos`, built by `DestinosAsistente`: the user's menu plus the paths
  their guides name, kept only if the route is GET, has no parameters, carries the area's
  `auth:` guard and (staff) passes every `rol:` middleware via `tieneRol`. A guide path
  that is in no menu needs a label in `DestinosAsistente::ETIQUETAS`, and every path a
  role's guide names must be reachable by that role — `AsistenteDestinosTest` checks both
  (it caught the anaesthetist guide pointing at `/cirujano/agenda`, which is `rol:Cirujano`).
  The portal's top nav moved to `Navegacion::PORTAL` for the same single-source reason.
- **Voice messages, staff and portal alike — a team decision, not an oversight.** The
  widget records up to 30 s (`MediaRecorder`) and sends the audio base64 in the same POST;
  the server sends it inline to Gemini (`inlineData`), so the key never reaches the
  browser and nothing is written to disk. A voice identifies the person and a patient
  speaking will say health details, and the free tier may train on it; the team chose to
  offer it in the portal anyway, and the notice on top of each chat says Google
  processes what is written or recorded. `AsistenteRequest` validates it server side
  (`asistente.audio_mimes`, valid base64, `max_audio_bytes`): the 30 s cap is the
  browser's only. The microphone needs a secure context (HTTPS or `localhost`), so it
  does not work on `http://startmed.test`. Read-aloud is the browser's `speechSynthesis`
  and sends nothing anywhere.
- **The history keeps what was said, not «Mensaje de voz».** The model is asked to open
  its answer with `[[transcripcion: …]]`; `Transcripcion::separar()` peels it off before
  the stream opens and the controller sends it in the `X-Asistente-Transcripcion` header
  (URL-encoded), capped at `max_caracteres` so it validates when it travels back as a user
  turn. The widget puts it in the bubble and in the history, so a follow-up question has
  context without resending audio. If the model skips the marker nothing breaks: no
  header, the whole text is the answer and the history keeps the label. Reading that
  first part consumes the provider's stream, so a cut there still gets a 502/503.

`php artisan asistente:evaluar` runs `tests/Asistente/evals.json` against the real model
(grounding, no invented features, no clinical advice, no echoed DNI, prompt injection).
It is not PHPUnit because it hits the network; `AsistenteTest` only checks that its
assertions really pass and fail against a fixed answer.

### Known gaps — do not assume these work

- **The anaesthetist's «Agenda» and «Historial de cirugías» menu items lead to a 403.**
  `Navegacion::SECCIONES` shows them to `Cirujano` and `Anestesista`, but the routes
  (`cirujano.agenda`, `cirujano.historial`) are `rol:Cirujano` and `CirujanoController`
  filters by `idPersonalCirujano` only. Either implement an anaesthetist agenda or drop
  the role from those items — a team decision; the assistant's guide says it is not
  available yet.

- **No suspension reason.** `CirugiaEstado` records *that* a surgery was suspended, not
  *why*, so the Dirección panel cannot break suspensions down by cause.
- **Surgery duration** (`Cirugia.fechaHoraFinCirugia`, nullable) is used for
  quirófano/cirujano/anestesista overlap checks on the create-surgery form, but the OR
  agenda/calendar views still only display start times.
- **Preparación del paciente (ayuno, etc.) is not loaded from the create-surgery form.**
  The catalogs (`TipoPreparacion`/`TipoIndicacion`) exist and `ResumenCirugia::preparacion()`
  already knows how to read them (see `cirugias/portal-paciente.blade.php`), but loading
  them is the gestor's/cirujano's job on a separate management screen that doesn't exist
  yet — it was deliberately left out of the create form (too many steps for one alta).
- **Hisopado SAMR: only the request exists, not the result.** `HisopadoSarm` is its own
  module (not a `TipoEstudio` row anymore) with a date-range history in
  `HisopadoSarmEstado` (`Pendiente`/`Negativo`/`Positivo`), and `ProfilaxisAtbHisopadoSarm`
  hangs off it (not off `Cirugia` — the antibiotic protocol depends on the swab result).
  Today the gestor can only request it from the create-surgery form (a checkbox, same
  "header only" pattern as hemoderivados); there's no screen yet to load the result,
  the lab (`Establecimiento`), or the resulting profilaxis — that's the gestor's/
  cirujano's job later, undecided which panel it belongs in. The **attachment** on
  both hisopado modals is real (`App\Support\GestorDocumental`); the profilaxis that
  should follow from a positive result is still not derived from it.
- **Four master tables sit outside the generic catalog ABM, each with its own screen.**
  `ConfigConsentimiento` (`/admin/consentimientos`), `ConfigTipoExamenPreAnestesico*`
  (`/admin/cuestionario`) and `MaterialProveedor` / `MaterialProveedorTipoMedida`
  (`/admin/precios`) are date-ranged or nested, so the map would have flattened them.
  `PlanObraSocial` is not a catalog either: coverages are added and ended from the
  patient's record — the gestor in `/pacientes/{paciente}`, the admin in
  `/admin/personas/{persona}/editar` (shared partial `persona-obras-sociales`). From the
  portal profile the patient can only see them and choose the default one.
- **Gender is not shown in the patient profile.** `Persona.genero` exists (one letter,
  nullable) and the demo seeds it, but `/portal/perfil` neither shows nor edits it: the
  requirements leave it «A definir» (read-only like the DNI? editable? which values?).
  Pending a team decision, not an oversight.
- **Nobody is told when a patient changes their transfusion refusal.** From
  `/portal/perfil` the patient edits `Persona.no_acepta_donacion_sanguinea` (the column
  name says "donación" but it means *refuses to receive* blood), and it is saved silently
  — unlike a change of default coverage, which `AvisoCambioCoberturaService` mails to the
  gestores. A patient ticking it the day before a surgery with hemoderivados requested
  goes unnoticed. Whether to notify (gestor? cirujano? anestesista?) and whether to show
  it in the expediente is an open team decision, left out of the profile PR on purpose.
- **Domain dates are local time, not UTC.** Everything except the audit trail is
  stored as Argentine time with no zone (see Schema conventions). It is consistent
  and correct today, but it relies on Argentina keeping a fixed offset with no daylight
  saving. Moving the whole domain to UTC means converting every form input (about 10)
  and every displayed date (about 80), making the "today" queries use the Argentine
  day's range, and shifting the surgery times already stored. That is a deliberate
  post-delivery task, not an oversight.
