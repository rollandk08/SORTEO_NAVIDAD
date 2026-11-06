# Arquitectura y alcance

## MVC y dependencias

Monolito Laravel: rutas → middleware → Form Requests → controladores → políticas/servicios → Eloquent → SQLite. Blade renderiza HTML; Vite empaqueta Tailwind y Alpine CSP. No hay API pública de asignaciones, cola externa ni necesidad de procesos adicionales al servidor PHP.

Los controladores autorizan, delegan una operación y devuelven una vista o redirección. Las reglas de estado están en los servicios, por lo que no dependen de ocultar botones en el frontend. `AppServiceProvider` registra el contrato del sorteo y los limitadores. Laravel descubre las políticas por su convención de nombres.

## Datos

| Entidad | Relaciones y restricciones |
| --- | --- |
| User | Cuenta administrativa; `is_admin=false` por defecto, no asignable desde formularios. Los administradores gestionan todos los eventos de esta instalación de una clase. No es un sistema multiempresa. |
| Event | Muchos participantes y asignaciones. Estado validado por enum de PHP y CHECK en SQLite. Fecha opcional; no hay cierre automático por calendario. |
| Participant | Pertenece a un evento. Email opcional y único por evento; normalizado a minúsculas en el formulario. Sin límite fijo de filas. |
| Invitation | Pertenece a un participante; su evento se obtiene por esa relación, evitando duplicar claves inconsistentes. Código SHA-256 único, vencimiento, aceptación y revocación. |
| GiftList | Una por participante, creada en la misma transacción que su alta. |
| GiftItem | Pertenece a una lista, con título, notas y enlace HTTP/HTTPS opcional. |
| Assignment | Un emisor y receptor por evento. Índices únicos independientes para ambos, CHECK contra autoasignación y claves foráneas compuestas que impiden cruces entre eventos. `revealed_at` registra la única revelación permitida. |

El servicio persiste la permutación completa en una transacción. Un trigger exige que haya tantas asignaciones como participantes registrados antes de fijar `drawn_at`. Otros triggers impiden cambiar o borrar asignaciones y modificar el padrón de una ronda sorteada, incluso mediante escrituras que omitan los servicios. No se ofrece eliminación de eventos o integrantes.

## Ciclo de vida

1. `configuration`: editar el evento y sus participantes, preparar códigos.
2. `registration`: permitir acceso privado y edición de listas; seguir agregando integrantes.
3. `drawing`: registro cerrado permanentemente; altas, edición de nombres y configuración bloqueadas. Listas de regalos aún editables. Se pueden reemplazar códigos para recuperar acceso.
4. `finished`: sorteo persistido; cada participante puede revelar su destinatario y consultarlo después. Las listas de regalos propias siguen editables.

No se puede cerrar desde configuración, reabrir un evento ni cerrar con menos de dos integrantes o registros pendientes. No hay un máximo de participantes en validación, servicios o base de datos; el panel pagina los integrantes de 20 en 20. Una nueva ronda es un evento independiente con `previous_round_id`, padrón vacío e invitaciones propias.

`EventLock` abre una transacción y escribe `lock_version` antes de leer nuevamente el evento. SQLite ignora SELECT FOR UPDATE, así que esta escritura adquiere su bloqueo antes de comprobar el estado. Tanto cerrar el registro como modificar participantes utilizan el mismo mecanismo: una solicitud que llegó con un modelo obsoleto debe volver a verificar el estado después del bloqueo. Se configuran espera de 5 segundos y hasta cinco intentos de transacción. SQLite sigue siendo una base de un solo escritor; ausencia de límite funcional no equivale a escalabilidad ilimitada.

## Seguridad

- Guard `web` para administradores y guard `participant` para alumnos, con proveedores separados. No existe registro público de administradores.
- Contraseñas mediante cast `hashed`; creación por CLI con entrada oculta y confirmación. Las sesiones se regeneran al iniciar sesión y se invalidan al salir. Cerrar sesión elimina ambos accesos en ese navegador.
- Códigos de 256 bits de entropía con `random_bytes(32)`, representados por 64 caracteres hexadecimales. Un hash SHA-256 es apropiado para este secreto aleatorio; no sustituye el hash lento usado en contraseñas.
- Solo se persiste el hash del código en invitaciones. El valor original se muestra una vez mediante flash de sesión cifrada; no aparece en URLs, old input ni serialización del modelo. No se implementa envío de mensajes.
- Cada petición de un alumno verifica que su invitación aún pertenezca a su identidad, esté vigente y no haya sido revocada. La fecha `accepted_at` registra el primer acceso; el código puede reutilizarse mientras siga vigente.
- CSRF del grupo web, autorización con políticas, bindings anidados que rechazan participantes de otro evento, lista blanca de campos y validación de longitudes/formatos.
- Límites de intentos: login 5/minuto por IP y por email con clave hasheada; códigos 10/minuto por IP. Cache local de archivos, sin Redis. El límite por IP puede afectar a compañeros tras una IP compartida; se puede ajustar si hay una necesidad medida.
- El árbol permite consultar las listas de participantes registrados del mismo evento. La sesión identifica al dueño de los cambios de deseos y de gancho. El árbol no consulta las asignaciones ni las invitaciones.
- Escape de salida Blade; CSP sin `unsafe-eval`, Alpine CSP, cabeceras anti-iframe, no-sniff, no-referrer, no-store y HSTS al servir HTTPS. Las fuentes son del sistema, sin llamadas a CDN.
- `.env` ignorado, `APP_DEBUG=false`, sesiones cifradas/HttpOnly/SameSite, SQLite fuera del document root. Cookie Secure debe activarse al desplegar bajo HTTPS.
- No hay endpoints para consultar el conjunto de asignaciones. `/my-secret` deriva la identidad del guard y muestra exclusivamente el destinatario revelado de ese participante. La respuesta JSON del POST devuelve solo su nombre. El servidor no recibe un participante, un destinatario ni un valor del dado del cliente. Las respuestas privadas usan `no-store`.

## Sorteo y revelación

`DrawService::draw(Event): DrawResult` se implementa mediante `AtomicDrawService`. Dentro de `EventLock` vuelve a comprobar cierre, ausencia de asignaciones, mínimo de dos participantes y registro completo. Fisher–Yates usa `random_int(0, i)` en cada paso, generando permutaciones uniformes; si existe un punto fijo se descarta toda la permutación y se repite desde la lista original. Condicionar una distribución uniforme a no tener puntos fijos conserva la uniformidad entre las permutaciones válidas; no se fuerza un ciclo único ni se corrigen parejas con intercambios sesgados.

Inserciones y transición a `finished` con `drawn_at` se confirman juntas. La segunda petición adquiere el bloqueo después de la primera y rechaza el estado ya sorteado. Un fallo revierte la operación; las excepciones SQL del sorteo se sustituyen por una excepción genérica sin bindings ni excepción previa. El DTO devuelve únicamente evento y cantidad. No se registran parejas en logs.

`RevealService` adquiere el mismo bloqueo, comprueba la invitación vigente de la sesión y actualiza exclusivamente `revealed_at IS NULL` del emisor autenticado. Una segunda petición no vuelve a modificar la fila. La consulta posterior exige `revealed_at` no nulo. La persistencia pertenece a la asignación, no al navegador ni al código, por lo que reemplazar un código no reinicia el lanzamiento. POST con CSRF y límites de intentos protege tanto sorteo como revelación; las acciones administrativas requieren la política del evento.

El dado usa CSS 3D y Alpine para coordinar la respuesta del servidor con el giro y el rebote. El árbol usa SVG y carga GSAP en un módulo separado. Ambos respetan `prefers-reduced-motion`. El servidor registra la introducción como vista al completarla u omitirla.

La tarjeta se guarda como cinco posiciones opcionales de la lista existente. La posición tiene un índice único por lista. El árbol muestra doce ganchos por rama y reserva ocho plazas iniciales para el orden del padrón. El servicio valida los movimientos con el bloqueo de escritura del evento y conserva el gancho elegido en SQLite. Las tarjetas completas también están disponibles en una cuadrícula de acordeones nativos.

## Decisiones de esta entrega

Los ocho nombres iniciales son marcadores, no identidades reales. No se inventan correos, fecha de celebración ni contraseña del profesor. Los nuevos eventos comienzan vacíos. No se implementan recuperación automática de contraseñas, envío de correo ni borrados. Las pruebas quedan pendientes de autorización del usuario.
