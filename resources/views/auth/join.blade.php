<x-layout title="Ingresa tu código" lang="es" :invitation-entry="true" :night="true">
    <section class="holiday-scene mx-auto mt-8 max-w-md p-6 sm:mt-16 sm:p-9" aria-labelledby="join-heading">
        <x-christmas-atmosphere />
        <form action="{{ route('join.accept') }}" method="post" class="scene-content grid gap-5">
            @csrf
            <input type="hidden" name="participant_id" value="{{ $participant->id }}">
            <span class="text-center text-2xl text-gold" aria-hidden="true">✦</span>
            <h1 id="join-heading" class="display text-center text-3xl sm:text-4xl">Ingresa tu código</h1>
            <p class="text-center text-lg font-semibold text-gold break-words">{{ $participant->name }}</p>
            <div>
                <label for="code">Código privado</label>
                <input id="code" name="code" type="password" required maxlength="64" inputmode="numeric" autocomplete="off"
                    autocapitalize="none" spellcheck="false" aria-describedby="code-help"
                    @if($errors->has('code')) aria-invalid="true" @endif>
                <p id="code-help" class="mt-2 text-sm text-cream/80">Ingresa tu código privado de 8 dígitos.</p>
            </div>
            <button class="festive-button w-full">Ingresar</button>
            <a href="{{ route('home') }}" class="text-center text-sm text-cream underline">Elegir otro nombre</a>
        </form>
    </section>
</x-layout>
