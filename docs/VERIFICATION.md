# Verificación de entrega — 6 de noviembre de 2026

## Actualización: motor de sorteo y revelación

Se implementaron el sorteo uniforme, la protección transaccional contra repeticiones, la revelación persistente individual y las rondas independientes. Se aplicó `2026_11_06_054145_secure_draw_and_revelation` después de crear una copia coherente mediante la API de backup de SQLite en `storage/app/private/before-draw-engine-*.sqlite`. Se ejecutó Pint para formatear los archivos modificados y `npm run build` completó correctamente.

**No se ejecutaron pruebas automatizadas, pruebas HTTP, lanzamientos ni sorteos reales en esta fase, por indicación del usuario.** La concurrencia, la distribución del algoritmo y los nuevos flujos quedan pendientes de validación ejecutable. Las pruebas heredadas necesitan adaptarse a las nuevas reglas antes de ejecutarse.

Los resultados siguientes son el registro histórico de la fase inicial; no acreditan la implementación actual del sorteo ni el estado actual de los datos.

## Entorno comprobado

- PHP 8.3.36 NTS x64, instalado aisladamente en `D:/SORTEO_NAVIDAD/.tools/php83` desde PHP para Windows. El archivo descargado coincidió con el SHA-256 de los metadatos oficiales.
- Laravel Framework 13.40.0, Composer 2.10.2 y Node.js 24.11.1.
- Vite 8.3.6, Tailwind CSS 4, Alpine CSP 3.17.5 y GSAP 3.15.1; versiones concretas fijadas en los lockfiles.
- SQLite persistente en `database/database.sqlite`; cache de archivos, sesiones de base de datos cifradas, colas síncronas y debug desactivado.

## Resultados

| Comprobación | Resultado |
| --- | --- |
| `composer validate --strict` | Correcto. |
| `composer check-platform-reqs` | Todos los requisitos satisfechos. |
| `composer audit` | Sin avisos de vulnerabilidad conocidos en la consulta realizada. |
| `npm audit` | 0 vulnerabilidades reportadas. |
| `npm run build` | Compilación de producción correcta; manifest, CSS y JS generados. |
| `php vendor/bin/pint --test` | Correcto. |
| `php artisan test --compact` | **32 pruebas aprobadas, 187 aserciones.** |
| `php artisan migrate:status` | Cuatro migraciones aplicadas, ninguna pendiente. |
| `php artisan route:list --except-vendor` | 19 rutas de aplicación; sin ruta de sorteo. Health check adicional en `/up`. |
| `php artisan optimize` | Cachés de configuración, eventos, rutas y vistas generadas sin errores. |
| `php artisan optimize:clear` | Cachés limpiadas al terminar la comprobación para permitir desarrollo. |
| Preparación idempotente | `scripts/prepare.php` se ejecutó sobre el proyecto instalado; el hash del `.env` quedó idéntico. |
| Integridad SQLite | `PRAGMA integrity_check`: `ok`. 1 evento, 8 participantes, 8 listas, 0 asignaciones y 0 cuentas predeterminadas. |
| HTTP real con `artisan serve` | `/`, `/admin/login`, `/join` y `/up`: 200. Assets CSS y JS: 200. |
| CSRF por HTTP real | POST a `/join` sin token: 419. |
| Archivos privados por HTTP real | `/.env` y `/database/database.sqlite`: 404. |
| Navegador | Portada y navegación al acceso por código comprobadas; sin errores o avisos de consola en la portada. |
| Pantalla pequeña | Portada sin desbordamiento horizontal a 388 px de ancho CSS; formulario de invitación inspeccionado visualmente a 388 px. |

## Cobertura funcional y de seguridad

Las pruebas verifican el seeder idempotente de ocho integrantes, crecimiento a 25 participantes con paginación y sin límite fijo, creación/edición de eventos, validación, normalización y duplicidad de correos, login/logout, cuentas no administrativas, creación de administrador por CLI, transiciones de estado, mínimo de dos participantes para cerrar, bloqueo después del cierre y rechazo de modelos de evento obsoletos.

También verifican hashes y visualización única de códigos, vencimiento, revocación de códigos y sesiones, registro aún no abierto, rate limiting, aislamiento de listas entre alumnos, defensa contra enlaces `javascript:`, escape de HTML, CSRF, protección de rutas, bindings entre eventos, estado finalizado de solo lectura y cabeceras HTTP.

Las restricciones SQLite se probaron con intentos de autoasignación, parejas entre eventos, emisores duplicados y receptores duplicados. El contrato de sorteo se resuelve al adaptador que rechaza la operación y no crea asignaciones.

## Límites de esta comprobación

No se ejecutaron pruebas de carga ni una auditoría de penetración. La concurrencia se protege con transacciones y bloqueo de escritura SQLite; se comprobó el caso de estado obsoleto, no una carga multiproceso sostenida. La inspección visual directa cubrió las páginas públicas; las vistas privadas y sus operaciones están cubiertas por las pruebas HTTP de Laravel. No se publicaron datos ni se desplegó el proyecto.

La base de trabajo conserva el evento en configuración, ocho nombres de ejemplo y cero asignaciones. El administrador debe crearse con `php artisan santa:admin`; no se incluye una contraseña compartida o predeterminada. El servidor de verificación se detiene al entregar; `scripts/serve.ps1` lo inicia nuevamente.

En aquella entrega inicial el sorteo y las animaciones permanecían sin implementar.
