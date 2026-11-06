@props(['step', 'heading', 'description'])

<x-layout :title="$heading" lang="es" :invitation-entry="true">
    <section class="mx-auto grid max-w-2xl gap-5" aria-labelledby="invitation-heading">
        <div class="snow-panel grid justify-items-center gap-4 px-5 py-10 text-center sm:px-12 sm:py-14">
            <span class="grid size-12 place-items-center rounded-full border border-gold/55 bg-pine/80 text-2xl text-gold" aria-hidden="true">✦</span>
            <p class="text-xs font-bold uppercase tracking-[0.22em] text-gold">{{ $step }}</p>
            <h1 id="invitation-heading" class="display text-4xl leading-tight sm:text-5xl">{{ $heading }}</h1>
            <p class="max-w-sm text-sm leading-relaxed text-cream sm:text-base">{{ $description }}</p>
        </div>
        {{ $slot }}
    </section>
</x-layout>
