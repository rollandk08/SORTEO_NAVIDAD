<x-layout :title="$event->name" lang="es">
    <a href="{{ route('admin.events.index') }}" class="muted underline">← Todos los eventos</a>

    <section class="snow-panel mt-5 grid gap-5 px-6 py-8 sm:px-10 sm:py-10" aria-labelledby="event-heading">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-xs font-bold uppercase tracking-[0.2em] text-gold">Panel del organizador</p>
            <span class="rounded-full border border-cream/30 bg-pine px-3 py-1 text-xs font-semibold">{{ $event->status->label() }}</span>
        </div>
        <h1 id="event-heading" class="display break-words text-4xl sm:text-5xl">{{ $event->name }}</h1>
        @if($event->description)
            <p class="max-w-2xl whitespace-pre-line break-words text-sm text-cream">{{ $event->description }}</p>
        @endif
        @if($event->exchange_date)
            <p class="text-sm font-semibold text-gold">Intercambio el <time datetime="{{ $event->exchange_date->format('Y-m-d') }}">{{ $event->exchange_date->format('d/m/Y') }}</time></p>
        @endif
    </section>

    <dl class="my-6 grid grid-cols-1 gap-3 sm:grid-cols-3" aria-label="Resumen del registro">
        <div class="card grid gap-2 p-5"><dt class="muted">Total de participantes</dt><dd class="text-3xl font-semibold tabular-nums">{{ $event->participants_count }}</dd></div>
        <div class="card grid gap-2 p-5"><dt class="muted">Registrados</dt><dd class="text-3xl font-semibold tabular-nums">{{ $event->registered_count }}</dd></div>
        <div class="card grid gap-2 p-5"><dt class="muted">Invitaciones pendientes</dt><dd class="text-3xl font-semibold tabular-nums">{{ $event->pending_count }}</dd></div>
    </dl>

    @if(session('issued_invitations.event_id') === $event->id && session('issued_invitations.codes'))
        <section class="mb-6 grid gap-4 rounded-3xl border border-amber-300 bg-amber-50 p-5 sm:p-7" aria-labelledby="issued-codes">
            <h2 id="issued-codes" class="text-xl font-semibold">Códigos privados listos para compartir</h2>
            <p class="muted">Copia cada código antes de salir de esta página y envíalo por WhatsApp en un chat individual. Comparte también el enlace de ingreso.</p>
            <a href="{{ route('join') }}" class="break-all text-sm font-semibold underline">{{ route('join') }}</a>
            @foreach(session('issued_invitations.codes') as $invitation)
                <div x-data="invitationClipboard" class="grid min-w-0 gap-2 rounded-xl border border-amber-200 bg-white p-3">
                    <label for="code-{{ $invitation['participant_id'] }}" class="mb-0">Invitación #{{ $invitation['participant_id'] }}</label>
                    <div class="grid min-w-0 gap-2 sm:grid-cols-[minmax(0,1fr)_auto]">
                        <input id="code-{{ $invitation['participant_id'] }}" x-ref="code" readonly value="{{ $invitation['code'] }}" class="min-w-0 font-mono text-sm" autocomplete="off" spellcheck="false">
                        <button type="button" x-on:click="copyCode" class="btn-secondary" aria-label="Copiar código de invitación #{{ $invitation['participant_id'] }}">Copiar código</button>
                    </div>
                    <p class="text-xs text-pine" role="status" x-text="feedback"></p>
                </div>
            @endforeach
        </section>
    @endif

    <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.6fr)]">
        <aside class="grid gap-4" aria-label="Acciones del organizador">
            @if($event->status->acceptsParticipants())
                <section class="card grid gap-4" aria-labelledby="manage-invitations">
                    <h2 id="manage-invitations" class="text-xl font-semibold">Invitaciones</h2>
                    @if($initialInvitationsMissing > 0)
                        <p class="muted">Prepara el grupo inicial de ocho. Si ya emitiste algún código para ese grupo, se conserva.</p>
                        <form action="{{ route('admin.invitations.initial', $event) }}" method="post">
                            @csrf
                            <button class="btn-secondary w-full">Generar las 8 invitaciones iniciales</button>
                        </form>
                    @endif
                    <form action="{{ route('admin.participants.store', $event) }}" method="post">
                        @csrf
                        <button class="btn w-full"><span aria-hidden="true">+</span> Agregar participante</button>
                    </form>
                    <p class="muted">Cada nuevo participante recibe un código propio y confirma su nombre al ingresar.</p>
                </section>
            @endif

            <section class="card grid gap-4" aria-labelledby="registration-heading">
                <h2 id="registration-heading" class="text-xl font-semibold">Registro</h2>
                @if($event->status === App\Enums\EventStatus::Configuration)
                    <p class="muted">Abre el registro cuando quieras que los invitados puedan ingresar con su código.</p>
                    <form action="{{ route('admin.events.open', $event) }}" method="post">
                        @csrf
                        <button class="btn w-full">Abrir registro</button>
                    </form>
                @elseif($event->status === App\Enums\EventStatus::Registration)
                    <p class="muted">Puedes cerrar el registro cuando todos los participantes admitidos hayan confirmado su nombre. Se requieren al menos dos integrantes.</p>
                    <details>
                        <summary class="btn-secondary w-full">Cerrar registro</summary>
                        <form action="{{ route('admin.events.close', $event) }}" method="post" class="mt-3 grid gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4">
                            @csrf
                            <p class="text-sm">El cierre es definitivo y fija la lista completa de participantes registrados.</p>
                            <button class="btn w-full">Confirmar cierre definitivo</button>
                        </form>
                    </details>
                @else
                    <p class="muted">La lista de participantes registrados quedó fijada. Quienes ya confirmaron su nombre pueden seguir ingresando con su código vigente.</p>
                @endif
            </section>

            @if($event->drawn_at)
                <section class="card grid gap-4">
                    <h2 class="text-xl font-semibold">Sorteo guardado</h2>
                    <p class="muted">Cada integrante puede realizar su único lanzamiento desde su espacio privado.</p>
                    <form action="{{ route('admin.events.rounds', $event) }}" method="post">
                        @csrf
                        <button class="btn-secondary w-full">Crear nueva ronda independiente</button>
                    </form>
                </section>
            @elseif($event->status === App\Enums\EventStatus::Drawing)
                <section class="card grid gap-4">
                    <h2 class="text-xl font-semibold">Sorteo de Amigo Secreto</h2>
                    <p class="muted">Genera las asignaciones definitivas de esta ronda. Todos los participantes deben haber completado su registro.</p>
                    <details>
                        <summary class="btn w-full">Realizar sorteo</summary>
                        <form action="{{ route('admin.events.draw', $event) }}" method="post" class="mt-4 grid gap-3">
                            @csrf
                            <p class="muted">Los resultados quedarán fijados y cada participante revelará únicamente su destinatario.</p>
                            <button class="btn w-full">Confirmar sorteo definitivo</button>
                        </form>
                    </details>
                </section>
            @endif

            @if($event->status->acceptsParticipants())
                <details class="card">
                    <summary class="font-semibold">Configuración del evento</summary>
                    <form action="{{ route('admin.events.update', $event) }}" method="post" class="mt-4 grid gap-4">
                        @csrf
                        @method('PATCH')
                        <div><label for="event-name">Nombre del evento</label><input id="event-name" name="name" required maxlength="150" value="{{ $event->name }}"></div>
                        <div><label for="date">Fecha del intercambio</label><input id="date" name="exchange_date" type="date" value="{{ $event->exchange_date?->format('Y-m-d') }}"></div>
                        <div><label for="event-note">Nota para la clase</label><textarea id="event-note" name="description" rows="3" maxlength="2000">{{ $event->description }}</textarea></div>
                        <button class="btn">Guardar configuración</button>
                    </form>
                </details>
            @endif
        </aside>

        <section class="grid min-w-0 gap-3" aria-labelledby="roster-heading">
            <h2 id="roster-heading" class="text-2xl font-semibold">Participantes del evento</h2>
            @forelse($participants as $participant)
                <article class="grid min-w-0 gap-3 rounded-2xl border border-pine/15 bg-white p-4 sm:p-5">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h3 class="break-words font-semibold">{{ $participant->isRegistered() ? $participant->name : 'Invitación #'.$participant->id }}</h3>
                            @if($participant->isRegistered())
                                <p class="muted">Invitación #{{ $participant->id }}</p>
                            @elseif($participant->name !== 'Invitación pendiente')
                                <p class="muted break-words">{{ $participant->name }}</p>
                            @endif
                        </div>
                        @if($participant->isRegistered())
                            <span class="badge">Registrado</span>
                        @elseif($participant->has_active_invitation)
                            <span class="badge border-amber-300 bg-amber-50 text-amber-900">{{ $event->status->acceptsParticipants() ? 'Pendiente de confirmar' : 'Sin confirmar al cierre' }}</span>
                        @elseif($participant->invitations_exists)
                            <span class="badge">Código inactivo</span>
                        @else
                            <span class="badge">Sin código</span>
                        @endif
                    </div>
                    @if($participant->email)
                        <p class="muted break-all">{{ $participant->email }}</p>
                    @endif
                    @if($event->status->acceptsParticipants() || $participant->isRegistered())
                        <div class="flex flex-wrap gap-2">
                            @if($participant->has_active_invitation)
                                <details>
                                    <summary class="btn-secondary">Reemplazar código</summary>
                                    <form action="{{ route('admin.invitations.issue', [$event, $participant]) }}" method="post" class="mt-2 grid gap-2 rounded-xl bg-amber-50 p-3">
                                        @csrf
                                        <p class="muted">Se desactivará el código anterior y las sesiones asociadas.</p>
                                        <button class="btn">Confirmar reemplazo</button>
                                    </form>
                                </details>
                            @else
                                <form action="{{ route('admin.invitations.issue', [$event, $participant]) }}" method="post">
                                    @csrf
                                    <button class="btn-secondary" aria-label="Generar código para invitación #{{ $participant->id }}">Generar código</button>
                                </form>
                            @endif
                        </div>
                    @endif
                    @if($event->status->acceptsParticipants() && ! $participant->isRegistered())
                        <details>
                            <summary class="text-sm text-berry">Editar etiqueta interna</summary>
                            <form action="{{ route('admin.participants.update', [$event, $participant]) }}" method="post" class="mt-3 grid gap-3">
                                @csrf
                                @method('PATCH')
                                <div><label for="label-{{ $participant->id }}">Etiqueta</label><input id="label-{{ $participant->id }}" name="name" value="{{ $participant->name }}" required maxlength="100"></div>
                                <div><label for="email-{{ $participant->id }}">Correo opcional</label><input id="email-{{ $participant->id }}" name="email" type="email" value="{{ $participant->email }}" maxlength="254"></div>
                                <button class="btn">Guardar etiqueta</button>
                            </form>
                        </details>
                    @endif
                    @can('delete', $participant)
                        @if($event->status->acceptsParticipants() && ! $event->drawn_at)
                            <details class="border-t border-pine/15 pt-3">
                                <summary class="btn-secondary text-berry" aria-label="Eliminar participante: {{ $participant->isRegistered() ? $participant->name : 'Invitación #'.$participant->id }}">Eliminar participante</summary>
                                <form action="{{ route('admin.participants.destroy', [$event, $participant]) }}" method="post" class="mt-3 grid gap-3 rounded-xl border border-red-200 bg-red-50 p-4">
                                    @csrf
                                    @method('DELETE')
                                    <p class="text-sm text-red-900">¿Eliminar a <strong>{{ $participant->isRegistered() ? $participant->name : 'Invitación #'.$participant->id }}</strong>? Se eliminarán sus invitaciones y su lista de deseos. Esta acción es permanente y su código dejará de funcionar.</p>
                                    <button class="btn w-full sm:w-auto">Confirmar eliminación</button>
                                </form>
                            </details>
                        @else
                            <div class="border-t border-pine/15 pt-3">
                                <button type="button" class="btn-secondary" disabled aria-describedby="delete-locked-{{ $participant->id }}">Eliminar participante</button>
                                <p id="delete-locked-{{ $participant->id }}" class="muted mt-2">No disponible: el registro está cerrado o la ronda ya tiene un sorteo.</p>
                            </div>
                        @endif
                    @endcan
                </article>
            @empty
                <p class="card muted">Genera las ocho invitaciones iniciales para preparar el intercambio.</p>
            @endforelse
            {{ $participants->links() }}
        </section>
    </div>
</x-layout>
