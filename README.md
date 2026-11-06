# Christmas Secret Santa – English Class

Aplicación local Laravel para preparar un intercambio navideño de una clase de inglés. El panel y las pantallas de invitación están en español.

## Publicación en Wasmer Edge desde GitHub privado

El proyecto admite SQLite para desarrollo y MySQL 8.0.16 o posterior con InnoDB para producción. La vía preparada usa **GitHub Actions → paquete privado en Wasmer → Wasmer Edge**. Composer, Node y Vite se ejecutan en el runner Linux. Wasmer recibe PHP y los archivos compilados, con `/app/public` como raíz HTTP. No hace falta Docker, un VPS ni Node en el servidor. Los manifiestos en `deploy/wasmer/` se copian al directorio temporal del paquete. Utiliza este flujo de Actions como único publicador de `main`, sin activar además el autobuild de la integración nativa. [Guía de Laravel en Wasmer](https://docs.wasmer.io/edge/guides/laravel/) · [Manifiesto de paquetes](https://docs.wasmer.io/registry/manifest/).

1. **Repositorio privado.** Crea un repositorio vacío con visibilidad **Private** y sube este directorio como raíz de `main`. Antes de subirlo, revisa `git status --short` y los archivos preparados con `git diff --cached --name-only`. Mantén fuera `.env`, SQLite y sus archivos WAL/SHM, copias, credenciales, sesiones, `vendor` y `node_modules`. El flujo genera los assets de `public/build` desde el lockfile. Protege `main` con revisión y checks de CI. No reutilices en producción los códigos ni el administrador de la prueba local.
2. **Aplicación y MySQL.** En Wasmer crea primero una app separada para validación (puede ser una app de plantilla sin datos). Desde el panel, adjunta MySQL si aún no está asociado y elige una región compatible. Usa `wasmer app info` o el panel para obtener el dominio HTTPS asignado. La app lee `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USERNAME` y `DB_PASSWORD` de Wasmer. `DB_DATABASE` se conserva como alternativa local. Evita configurar un `DB_URL` que sobrescriba la conexión. [MySQL administrado y credenciales](https://docs.wasmer.io/edge/learn/databases/).
3. **Secretos en Wasmer.** En *Settings → Environment Vars*, guarda `APP_KEY` una sola vez (`php artisan key:generate --show`, en una terminal privada) y un `SANTA_INVITATION_PEPPER` independiente de 64 caracteres hexadecimales. Genera este último con `php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'`. Guarda ambos en el gestor de secretos y mantenlos entre versiones. Configura `APP_URL` como el origen HTTPS real, sin subruta. Si MySQL usa una CA privada, solicita la CA oficial y configura su contenido PEM en `MYSQL_CA_PEM`, o usa `MYSQL_ATTR_SSL_CA` para una ruta de CA disponible dentro del entorno. Verifica TLS y la identidad del servidor con el certificado entregado por el proveedor. [Secretos en Wasmer](https://docs.wasmer.io/edge/learn/secrets/).
4. **GitHub Actions.** En GitHub crea el entorno `wasmer` y guarda allí el token de despliegue de Wasmer como secreto `WASMER_TOKEN`, restringido al espacio de la app. Define las variables `WASMER_OWNER` y `WASMER_APP` con el namespace y el nombre exactos. Crea `WASMER_DEPLOY_ENABLED=true` como variable del repositorio. Deja `WASMER_PROMOTE` sin definir al principio. Un push a `main` o una ejecución manual en esa rama compila, prueba y publica una versión de vista previa sin activarla. Cuando valides la app de prueba, configura los secretos equivalentes para el destino definitivo y activa `WASMER_PROMOTE=true` para que los siguientes cambios aprobados de `main` se publiquen automáticamente.
5. **Prepublicación.** El workflow prueba SQLite en memoria y MySQL en el runner, compila Vite/Tailwind/GSAP con Node 24 y prepara `vendor` con `composer install --no-dev`. El paquete se arma con una lista permitida y no incluye la base ni archivos de configuración con secretos. La comprobación del paquete PHP/WASI exige PHP 8.3 o posterior y `pdo_mysql`, `openssl`, `mbstring`, `dom`, `xml`, `curl` y otras extensiones base. El job `prepare-release` comprueba de nuevo la configuración, el manifest de Vite, la versión de MySQL y el cifrado de la conexión. Luego ejecuta solo `migrate --force` bajo un bloqueo MySQL de sesión. Si falla, revisa los logs del job y deja la versión anterior activa. [Jobs de prepublicación](https://docs.wasmer.io/edge/configuration/jobs/).

### Migraciones, copia de datos y comprobación

- Antes de cambiar un esquema con datos, toma un backup, registra la versión activa y revisa la migración en una copia de prueba. MySQL hace *commit* implícito en operaciones DDL. Si falla una migración a mitad, compara `migrate:status` y el esquema con el backup antes de reintentar. Un rollback de versión de Wasmer no revierte el esquema. Usa cambios compatibles con la versión anterior y una restauración planificada para cambios irreversibles. La cuenta que migra necesita permisos para índices, claves foráneas y triggers. Si MySQL administrado rechaza `CREATE TRIGGER` por permisos o configuración del *binary log*, abre un caso con Wasmer; mantén el despliegue bloqueado hasta resolverlo.
- La base local contiene datos de prueba. El workflow no importa, reinicia ni siembra datos. Para una publicación limpia, prepara el esquema vacío y crea el administrador mediante `php artisan santa:admin correo@dominio` desde PHP nativo conectado por TLS a MySQL. Después crea el evento desde el panel. Evita usar el usuario de pruebas o su contraseña.
- Si necesitas **conservar** un conjunto de datos, usa una copia SQLite coherente obtenida con su API de backup, con la app de origen detenida para el corte final. Desde una máquina de confianza con PHP nativo, `pdo_mysql` y `sqlite3`, inyecta las variables MySQL de destino y el mismo `SANTA_INVITATION_PEPPER` del destino. Usa una conexión MySQL con CA verificada. En un MySQL migrado y vacío de datos del evento, ejecuta primero `php artisan santa:import-sqlite /ruta/privada/copia.sqlite` para ver los conteos. Con el destino fuera de servicio, añade `--commit` para copiar. La importación acepta snapshots locales sin pepper, conserva IDs, invitaciones, deseos, ganchos, asignaciones y revelaciones, y aplica HMAC a los hashes de códigos durante la copia. No lleva sesiones, caché ni administradores. No ejecuta un sorteo. Conserva la copia fuera de Git y del servidor público.
- Sesiones cifradas, caché compartida y límites de intentos usan MySQL. El único espacio temporal que usa el servidor es para Blade y los archivos regenerables. La caché CDN queda desactivada. El sorteo conserva sus índices únicos para emisor y receptor y sus claves foráneas compuestas. Las escrituras se serializan por evento con un bloqueo de InnoDB o de escritura SQLite.
- En la vista previa, confirma que el job recibe los secretos y `DB_*`, que `/up` y los assets responden, que un invitado no abre el panel ni el árbol y que las cookies son Secure/HttpOnly. Abre la URL pública y confirma que la portada solicita el código de entrada. En un evento sintético de dos personas, cierra el registro, sortea, lanza una vez, comprueba que se recupera el resultado tras recargar y abre el árbol y las listas. Comprueba también que la IP que usa el límite de intentos no pueda falsificarse ni se reduzca a una sola IP compartida del proxy. Configura únicamente proxies o encabezados que Wasmer confirme como confiables.

**Estado de compatibilidad.** El paquete preparado fija `php/php@8.3.403`. La CLI Wasmer 7.5.0 en Windows abortó antes de listar las extensiones del invitado (`ProcessCputimeId` sin implementar). Por eso la comprobación en Linux y el ensayo en una app Wasmer separada son requisitos de publicación. La cuenta Wasmer, el token, la conectividad al MySQL administrado y el dominio público aún no se han verificado desde este workspace. [Paquete PHP del registro](https://wasmer.io/php/php).

**Validación local.** PHP 8.3.36 pasó las comprobaciones de plataforma de Composer. PHPUnit completó 35 pruebas y 279 aserciones en SQLite y la misma suite en MariaDB aislado mediante `pdo_mysql`. MariaDB no sustituye el check de MySQL 8 en GitHub. Chrome verificó el lanzamiento CSS 3D, la introducción GSAP, el guardado de un deseo y el cambio de gancho con assets de producción. La importación sintética conservó invitaciones, asignaciones, revelaciones y deseos. El workflow pasó `actionlint`.

## Entrega de esta fase

- Laravel 13, PHP >=8.3, Blade, Tailwind CSS 4, JavaScript, Alpine.js (distribución CSP), Vite y SQLite.
- Dado de seis caras con CSS 3D, árbol SVG animado con GSAP y tarjetas navideñas con cinco deseos editables.
- Evento inicial con **8 plazas** listas para emitir invitaciones. Los eventos adicionales comienzan vacíos y pueden preparar su primer grupo desde el panel.
- Administración con contraseña para gestionar eventos, emitir el lote inicial, agregar participantes con un código nuevo y cerrar el registro definitivamente.
- Acceso del alumno mediante código privado y confirmación del nombre en el primer ingreso. Cada integrante registrado puede volver a su lista con el mismo código vigente.
- Estados `configuration`, `registration`, `drawing`, `finished`. Cerrar el registro pasa a `drawing` y bloquea altas y cambios de participantes. No ejecuta ningún sorteo.
- Sorteo uniforme con Fisher–Yates y `random_int`, rechazando permutaciones con autoasignaciones. Persistencia atómica, protección contra sorteos repetidos y revelación única por participante.
- Sin React, Vue, microservicios, Redis, WebSockets de aplicación ni servicios externos obligatorios.

## Empezar en este equipo (Windows)

Proyecto: `D:\SORTEO_NAVIDAD\christmas-secret-santa`.
El PHP de XAMPP encontrado era 8.0. Se instaló PHP 8.3.36 NTS aislado en `D:\SORTEO_NAVIDAD\.tools\php83`, con descarga oficial y verificación SHA-256. No se cambió XAMPP ni el PATH global.

Dependencias, `.env`, clave, SQLite, migraciones, ocho participantes y assets ya están preparados. **No hay una cuenta ni contraseña administrativa predeterminada.** Crea tu cuenta local, introduciendo la contraseña de forma oculta:

```powershell
cd D:\SORTEO_NAVIDAD\christmas-secret-santa
.\scripts\php.ps1 artisan santa:admin tu-correo@example.com
.\scripts\serve.ps1
```

Abre <http://127.0.0.1:8000>. Panel: <http://127.0.0.1:8000/admin/login>.

Si la política local de PowerShell no permite ejecutar scripts, utiliza directamente el ejecutable, sin cambiar políticas del sistema:

```powershell
& D:\SORTEO_NAVIDAD\.tools\php83\php.exe artisan santa:admin tu-correo@example.com
& D:\SORTEO_NAVIDAD\.tools\php83\php.exe artisan serve --host=127.0.0.1 --port=8000
```

Para usar `php` y Composer en la terminal actual:

```powershell
$env:PATH = 'D:\SORTEO_NAVIDAD\.tools\php83;' + $env:PATH
php --version
composer --version
```

## Instalación reproducible en otro equipo

Requisitos: PHP >=8.3, Composer 2, Node.js >=22.12 (se verificó con Node 24), npm y extensiones PHP `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `hash`, `mbstring`, `openssl`, `pdo`, `pdo_sqlite`, `session`, `sqlite3`, `tokenizer`, `xml`, `xmlwriter`, `zip`.

Desde la raíz del proyecto, con el PHP correcto en PATH:

```sh
composer install
composer run setup
php artisan santa:admin teacher@example.com
php artisan serve --host=127.0.0.1 --port=8000
```

`composer run setup` ejecuta preparación idempotente de `.env`, generación de APP_KEY solo si falta, limpieza de configuración, migraciones, seeder, `npm ci` y `npm run build`. **No sobrescribe una clave existente ni vacía la base.** El seeder no vuelve a crear participantes si el evento inicial ya existe, incluso si se cerró su registro. Los archivos `composer.lock` y `package-lock.json` fijan las versiones instaladas.

Pasos equivalentes, útiles para diagnóstico:

```sh
php scripts/prepare.php
php artisan config:clear
php artisan migrate --force
php artisan db:seed --force
npm ci
npm run build
```

Desarrollo del frontend: `npm run dev` en otra terminal para Vite/HMR (solo herramienta local de desarrollo). Para trabajar sin HMR, `npm run build -- --watch` y refresca el navegador. El backend no utiliza WebSockets.

## Uso del evento inicial

1. Crea el administrador e inicia sesión.
2. Abre el evento y pulsa **Generar las 8 invitaciones iniciales**. Repetir la acción conserva los códigos ya emitidos para ese grupo. **Agregar participante** crea una plaza adicional y genera su código en la misma operación.
3. Copia cada código en la pantalla donde se emite y envíalo por WhatsApp en un chat individual junto con el enlace de ingreso. La página muestra el valor una vez. Si lo pierdes, genera un reemplazo.
4. Ajusta la fecha y la nota del evento. Abre el registro para que la clase pueda entrar.
5. El estudiante visita `/join`, introduce el código y confirma su nombre. En adelante accede a su lista con el mismo código vigente. El nombre confirmado se conserva incluso si se reemplaza el código.
6. Revisa los conteos de registrados, invitaciones pendientes y total. El cierre definitivo requiere al menos dos participantes y que **todos** hayan confirmado su nombre.
7. Pulsa **Realizar sorteo** y confirma. Las asignaciones quedan fijadas y el evento pasa a finalizado.
8. Cada integrante entra en **The Christmas Dice** (`/my-secret`) y pulsa **Roll the Christmas Dice**. Después puede consultar su resultado guardado desde cualquier dispositivo con su código vigente.
9. Para otro sorteo, utiliza **Crear nueva ronda independiente**. Se crea un evento vacío con nuevas invitaciones; la ronda anterior permanece intacta.

Una ronda antigua cerrada con integrantes sin registrar no puede sortearse: el motor rechaza excluirlos silenciosamente. Los códigos de acceso pueden reemplazarse después del sorteo sin modificar las asignaciones ni reiniciar su revelación.

Después de revelar el resultado, **Go to the Christmas Tree** abre `/christmas-tree`. La introducción se recuerda por participante al completarla u omitirla. Las notas abren las tarjetas de regalo sobre el árbol. Cada integrante puede editar cinco deseos opcionales y mover su propia tarjeta a un gancho libre. El árbol abre más ramas según aumenta el grupo.

Al actualizar una instalación previa, la migración asigna posiciones a las primeras cinco ideas de cada lista, por orden de creación. Las ideas adicionales conservan sus registros históricos, pero quedan fuera de la nueva tarjeta.

Las invitaciones creadas durante configuración quedan inactivas hasta abrir el registro. Los códigos son reutilizables hasta vencer o ser reemplazados; permiten volver a entrar tras cerrar sesión. Su duración predeterminada es 60 días (`SANTA_INVITATION_DAYS`). Reemplazarlos revoca inmediatamente los códigos anteriores y bloquea sus sesiones en la siguiente petición. Esto también permite recuperar acceso después del cierre sin agregar participantes.

El nombre se compara por evento, ignorando mayúsculas y espacios. Las invitaciones aceptadas en la fase inicial conservan sus nombres y accesos. Si existían nombres duplicados entre ellas, resuelve esos duplicados antes de aplicar la migración de identidad.

## Archivos principales

| Ubicación | Responsabilidad |
| --- | --- |
| `app/Http/Controllers/` | Controladores ligeros de autenticación, eventos, participantes, invitaciones y listas. |
| `app/Http/Requests/` | Validación y normalización de entradas. |
| `app/Domain/Events/` | Transiciones de estado, configuración y transacciones serializadas en SQLite. |
| `app/Domain/Participants/` | Altas y edición mientras el registro lo permite. |
| `app/Domain/Invitations/` | Generación criptográfica, hash, vencimiento y revocación de códigos. |
| `app/Domain/Gifts/` | Cinco posiciones por lista, distribución de ganchos y cambios serializados por evento. |
| `app/Domain/Draw/` | Contrato, DTO sin parejas, sorteo uniforme y revelación persistente individual. |
| `app/Models/` | Event, Participant, Invitation, Assignment, GiftList, GiftItem y User, con relaciones Eloquent. |
| `app/Policies/` | Permisos administrativos y aislamiento de las listas por alumno. |
| `app/Http/Middleware/` | Validación de invitaciones de sesiones activas y cabeceras de seguridad. |
| `app/Console/Commands/CreateAdmin.php` | Alta segura de administradores sin credenciales de fábrica. |
| `database/migrations/` | Esquema, índices, claves foráneas y restricciones de asignaciones. |
| `database/seeders/DatabaseSeeder.php` | Evento inicial y ocho participantes, sin datos personales reales. |
| `resources/views/` | Layout, portada, acceso, panel de eventos y lista personal en Blade. |
| `resources/css/app.css` | Diseño responsive con Tailwind 4, estados de foco y componentes. |
| `resources/js/app.js` | Copia individual de códigos y estado visual del lanzamiento. |
| `resources/js/contracts/animation-driver.js` | Contrato futuro de animación, sin implementación. |
| `routes/web.php` | Rutas con sesiones, CSRF, límites de intentos y bindings anidados. |
| `config/santa.php`, `.env.example` | Parámetros del dominio y configuración segura de ejemplo. |
| `scripts/` | Preparación idempotente y comandos auxiliares de Windows. |
| `tests/Feature/SecretSantaTest.php` | Flujos, permisos, seguridad e integridad con SQLite en memoria. |
| `tests/Unit/EventStatusTest.php` | Regla de admisión por estado. |
| `docs/ARCHITECTURE.md` | Decisiones, datos, seguridad y límites de esta fase. |
| `docs/VERIFICATION.md` | Comprobaciones y resultados de la entrega. |

## Comprobaciones de la fase inicial

Los comandos de prueba quedan disponibles para cuando se autorice su ejecución. Usar PHP >=8.3 en PATH.

```sh
composer validate --strict
composer check-platform-reqs
composer audit
npm audit
npm run build
php vendor/bin/pint --test
php artisan test --compact
php artisan migrate:status
php artisan route:list --except-vendor
php artisan optimize
php artisan optimize:clear
```

Las pruebas usan **SQLite en memoria** y no modifican `database/database.sqlite`. No uses `migrate:fresh` contra tu base real: elimina datos. `optimize:clear` después de comprobar las cachés permite seguir trabajando sin configuración obsoleta.

## Persistencia y despliegue posterior

SQLite reside por defecto en `database/database.sqlite`, fuera de `public/`, y está excluido de Git junto con sus archivos WAL/SHM. Usa una ruta absoluta persistente mediante `DB_DATABASE` al desplegar, por ejemplo `/srv/secret-santa-data/database.sqlite`; el directorio debe existir y ser escribible por PHP. No coloques datos, sesiones, `.env`, backups ni claves dentro de `public/`.

El document root del servidor debe ser exclusivamente `public/`. `artisan serve` es para desarrollo local. En un despliegue posterior usa HTTPS, `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://tu-dominio` y `SESSION_SECURE_COOKIE=true`. Conserva `APP_KEY` en un gestor de secretos y en copias de seguridad protegidas; no la regeneres en una instalación con datos. Permisos de escritura solo para el usuario del servicio en `storage`, `bootstrap/cache` y el directorio de SQLite.

La base utiliza claves foráneas, modo WAL, `synchronous=FULL` y espera de bloqueo de 5 segundos. Realiza backups coherentes con la API de backup de SQLite o con la aplicación detenida y un checkpoint completo; no copies solo el `.sqlite` mientras existen escrituras pendientes en WAL. Verifica también la restauración. No se ha publicado ni desplegado esta aplicación.

Referencias oficiales consultadas: [Laravel 13](https://laravel.com/docs/13.x/installation), [Tailwind con Vite](https://tailwindcss.com/docs/installation/using-vite), [PHP para Windows](https://windows.php.net/download/).
