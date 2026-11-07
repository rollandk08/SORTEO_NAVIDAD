<x-layout title="Elige tu nombre" lang="es" :invitation-entry="true" :night="true">
    <section class="holiday-scene mx-auto mt-6 max-w-3xl p-6 sm:mt-12 sm:p-10" aria-labelledby="participants-heading">
        <x-christmas-atmosphere />
        <div class="scene-content grid gap-6">
            <span class="text-center text-3xl text-gold" aria-hidden="true">✦</span>
            <h1 id="participants-heading" class="display text-center text-3xl sm:text-5xl">Christmas Secret Santa</h1>
            <p class="text-center text-cream/80">Elige tu nombre e ingresa con tu código privado.</p>
            <ul class="grid gap-3 sm:grid-cols-2" aria-label="Integrantes del intercambio">
                @forelse($participants as $participant)
                    <li class="min-w-0">
                        <a href="{{ route('join', ['participant' => $participant->id]) }}" class="flex min-h-16 items-center justify-between gap-3 rounded-2xl border border-gold/40 bg-pine/80 px-5 py-4 text-cream transition-colors hover:border-gold hover:bg-pine">
                            <span class="break-words font-semibold">{{ $participant->name }}</span>
                            <span class="shrink-0 text-gold" aria-hidden="true">↗</span>
                        </a>
                    </li>
                @empty
                    <li class="text-center text-cream/80 sm:col-span-2">El organizador está preparando la lista de participantes.</li>
                @endforelse
            </ul>
        </div>
    </section>
</x-layout>
