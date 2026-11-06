<x-layout title="Roll the Christmas Dice" :night="true">
    <section class="holiday-scene dice-scene mx-auto max-w-4xl px-5 py-8 text-center sm:px-12 sm:py-12"
        x-data="christmasDice" aria-labelledby="dice-heading">
        <x-christmas-atmosphere />
        <div class="scene-content">
            <p class="festive-kicker">✦ &nbsp; English Class · Secret Santa &nbsp; ✦</p>
            <h1 id="dice-heading" class="display mt-3 text-4xl sm:text-6xl">The Christmas Dice</h1>
            <p class="mx-auto mt-4 max-w-md text-sm text-cream/80 sm:text-base">
                A little Christmas magic will uncover the name waiting for you.
            </p>

            <div class="dice-stage" aria-hidden="true">
                <div class="dice-aura"></div>
                <div class="dice-shadow" x-ref="shadow"></div>
                <div class="dice-carrier" x-ref="carrier">
                    <div class="christmas-cube" x-ref="cube">
                        @foreach([1 => [5], 2 => [1, 9], 3 => [1, 5, 9], 4 => [1, 3, 7, 9], 5 => [1, 3, 5, 7, 9], 6 => [1, 3, 4, 6, 7, 9]] as $face => $pips)
                            <div class="cube-bevel cube-bevel-{{ $face }}"></div>
                            <div class="cube-face cube-face-{{ $face }}">
                                @for($pip = 1; $pip <= 9; $pip++)
                                    <span @class(['cube-pip' => in_array($pip, $pips, true)])></span>
                                @endfor
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="dice-confetti" x-ref="confetti">
                    @for($spark = 0; $spark < 28; $spark++)
                        <i style="--ray: {{ $spark * 360 / 28 }}deg; --reach: {{ 60 + ($spark % 5) * 18 }}px">✦</i>
                    @endfor
                </div>
            </div>

            <form class="mt-3" method="post" action="{{ route('secret.reveal') }}" x-on:submit="roll" x-ref="form">
                @csrf
                <button class="festive-button" type="submit" x-ref="rollButton" @disabled($recipient || ! $drawReady)>
                    Roll the Christmas Dice
                </button>
            </form>

            @unless($drawReady)
                <p class="mt-4 text-sm text-cream/80">The organizer is still preparing the draw.</p>
            @endunless
            <p class="mt-4 text-sm text-gold" role="status" x-ref="rollStatus"></p>
            <p class="mt-3 text-sm text-cream" role="alert" x-ref="rollError"></p>
            <a href="{{ route('secret.show') }}" class="festive-link mt-2" x-ref="retry" hidden>Check my saved result</a>

            <section class="reveal-card mx-auto mt-6 max-w-lg px-5 py-6" x-ref="result" @if(!$recipient) hidden @endif>
                <h2 class="festive-kicker" tabindex="-1" x-ref="resultHeading">Your Secret Santa is...</h2>
                <p class="display mt-2 break-words text-4xl sm:text-6xl" x-ref="recipient">{{ $recipient['name'] ?? '' }}</p>
                <p class="mt-3 text-sm text-cream/80">Your recipient is saved and available whenever you sign in.</p>
            </section>

            <button class="festive-link mt-6" type="button" disabled x-ref="lockedTree" @if($recipient) hidden @endif>
                Go to the Christmas Tree
            </button>
            <p class="mt-2 text-sm text-cream/80" x-ref="treeHint" @if($recipient) hidden @endif>Reveal your Secret Santa to unlock the tree.</p>
            <a href="{{ route('tree.show') }}" class="festive-link mt-6" x-ref="treeLink" @unless($recipient) hidden @endunless>Go to the Christmas Tree <span aria-hidden="true">→</span></a>
        </div>
    </section>
</x-layout>
