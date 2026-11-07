<x-layout title="Mis eventos" lang="es">
    <section class="snow-panel grid gap-3 px-6 py-8 sm:px-10 sm:py-10">
        <p class="text-xs font-bold uppercase tracking-[0.2em] text-gold">Panel del organizador</p>
        <h1 class="display text-4xl sm:text-5xl">Mis intercambios navideños</h1>
        <p class="text-sm text-cream">Registra los nombres de tu clase y comparte sus códigos privados.</p>
    </section>
    <div class="mt-9 grid items-start gap-8 lg:grid-cols-[1.5fr_1fr]">
        <section aria-label="Tus eventos" class="min-w-0 space-y-4">
            @forelse($events as $event)
                <a class="card block hover:border-pine/50" href="{{ route('admin.events.show', $event) }}">
                    <span class="badge">{{ $event->status->label() }}</span>
                    <h2 class="mt-5 break-words text-xl font-semibold">{{ $event->name }}</h2>
                    <p class="muted mt-3">{{ $event->participants_count }} participantes · {{ $event->exchange_date?->format('d/m/Y') ?? 'Fecha por definir' }}</p>
                    <p class="mt-5 text-sm font-semibold">Gestionar evento ↗</p>
                </a>
            @empty<p class="card muted">Crea tu primer evento para preparar el intercambio.</p>@endforelse
            {{ $events->links() }}
        </section>
        <form method="post" action="{{ route('admin.events.store') }}" class="card space-y-5">
            @csrf<h2 class="text-xl font-semibold">Nuevo intercambio</h2>
            <div><label for="name">Nombre del evento</label><input id="name" name="name" required maxlength="150" value="{{ old('name') }}" placeholder="Navidad con la clase"></div>
            <div><label for="exchange_date">Fecha del intercambio <span class="font-normal">(opcional)</span></label><input id="exchange_date" type="date" name="exchange_date" value="{{ old('exchange_date') }}"></div>
            <div><label for="description">Nota para la clase <span class="font-normal">(opcional)</span></label><textarea id="description" name="description" rows="3" maxlength="2000">{{ old('description') }}</textarea></div>
            <button class="btn w-full">Crear evento</button>
        </form>
    </div>
</x-layout>
