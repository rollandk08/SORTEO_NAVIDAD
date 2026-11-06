<x-layout title="The Christmas Tree" :night="true">
    <section class="holiday-scene mx-auto max-w-5xl px-4 py-8 text-center sm:px-10" data-tree
        data-play-intro="{{ $playIntro ? 'yes' : 'no' }}" data-seen-url="{{ route('tree.seen') }}" aria-labelledby="tree-heading">
        <x-christmas-atmosphere />
        <div class="scene-content">
            <p class="festive-kicker">✦ &nbsp; The giving tree &nbsp; ✦</p>
            <h1 id="tree-heading" class="display mt-3 text-4xl sm:text-6xl">The Christmas Tree</h1>
            <p class="mx-auto mt-3 max-w-md text-sm text-cream/80">Pick a hanging note to see a classmate’s Christmas wishlist.</p>
            <button type="button" class="festive-link mt-4" data-skip-tree hidden>Skip Animation</button>
            <button type="button" class="festive-link mt-4" data-replay-tree hidden>Replay Animation</button>
            <p class="sr-only" data-tree-status role="status"></p>
            <div class="mt-4" data-move-instructions hidden>
                <p class="text-sm text-gold" role="status" data-move-status>Choose a gold hook for your note.</p>
                <button type="button" class="festive-link mt-2" data-cancel-move>Cancel move</button>
            </div>

            <div class="tree-stage mx-auto max-w-xl">
                <x-christmas-tree-art />
                <div data-tree-notes>
                    @php($hookPoints = [[26,43],[50,43],[74,43],[22,55],[50,55],[78,55],[19,67],[50,67],[81,67],[15,79],[50,79],[85,79]])
                    @foreach($cards as $card)
                        @if(intdiv($card['hook'] - 1, $hooksPerBranch) + 1 === $branch)
                            @php([$x, $y] = $hookPoints[($card['hook'] - 1) % $hooksPerBranch])
                            <button type="button" data-open-note="card-{{ $card['id'] }}" class="tree-note" aria-haspopup="dialog"
                                style="--hook-x: {{ $x }}%; --hook-y: {{ $y }}%"
                                title="{{ $card['name'] }}" aria-label="Open {{ $card['name'] }}’s wishlist">
                                <span class="tree-note-name">{{ $card['name'] }}</span>
                            </button>
                        @endif
                    @endforeach
                    <form method="post" action="{{ route('tree.hook') }}" data-move-on-tree hidden>
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="show_tree" value="1">
                        @foreach($hookPoints as $index => [$x, $y])
                            @php($hook = ($branch - 1) * $hooksPerBranch + $index + 1)
                            @if(in_array($hook, $freeHooks, true) && ! in_array($hook, array_column($cards, 'hook'), true))
                                <button type="submit" name="hook" value="{{ $hook }}" class="tree-note tree-move-hook"
                                    style="--hook-x: {{ $x }}%; --hook-y: {{ $y }}%"
                                    aria-label="Move my note to hook {{ $index + 1 }}">
                                    <span aria-hidden="true">＋</span>
                                </button>
                            @endif
                        @endforeach
                    </form>
                </div>
            </div>

            @if($branchCount > 1)
                <nav aria-label="Tree branches" class="flex flex-wrap items-center justify-center gap-4" data-tree-notes>
                    @if($branch > 1)
                        <a href="{{ route('tree.show', ['branch' => $branch - 1]) }}" class="festive-link">← Previous branch</a>
                    @endif
                    <span class="text-sm text-gold">Branch {{ $branch }} of {{ $branchCount }}</span>
                    @if($branch < $branchCount)
                        <a href="{{ route('tree.show', ['branch' => $branch + 1]) }}" class="festive-link">Next branch →</a>
                    @endif
                </nav>
            @endif
        </div>
    </section>

    <div hidden>
            @foreach($cards as $card)
                @php($mine = $card['id'] === $ownerId)
                <div id="card-{{ $card['id'] }}" data-card-name="{{ $card['name'] }}">
                    <div class="paper-content px-4 pb-5 sm:px-5">
                        @if($mine)
                            <button type="button" class="btn-secondary mb-4 w-full" data-start-move hidden>
                                Move my note on the tree
                            </button>
                            <form method="post" action="{{ route('tree.wishlist') }}" class="grid gap-3" data-wishlist-save>
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="branch" value="{{ $branch }}">
                                @error('wishes')
                                    <p class="text-sm text-berry">{{ $message }}</p>
                                @enderror
                                @for($position = 1; $position <= 5; $position++)
                                    @php($draft = old('wishes.'.($position - 1), $card['wishes'][$position] ?? ''))
                                    <label class="paper-row mb-0">
                                        <span class="paper-number" aria-hidden="true">{{ $position }}</span>
                                        <span class="sr-only">Gift idea {{ $position }}</span>
                                        <input type="text" name="wishes[]" maxlength="150" placeholder="Gift idea {{ $position }}"
                                            value="{{ is_string($draft) ? $draft : '' }}">
                                    </label>
                                    @error('wishes.'.($position - 1))
                                        <p class="text-sm text-berry">{{ $message }}</p>
                                    @enderror
                                @endfor
                                <button class="btn" type="submit">Save my wishlist</button>
                                <span class="sr-only" role="status" data-save-status></span>
                            </form>
                            <form method="post" action="{{ route('tree.hook') }}" class="mt-5 grid gap-2 border-t border-pine/20 pt-4">
                                @csrf
                                @method('PUT')
                                <label for="card-hook" class="mb-0">Choose a hook by number</label>
                                <select id="card-hook" name="hook" class="min-h-12 rounded-xl border border-pine/25 bg-white px-3">
                                    @foreach($freeHooks as $hook)
                                        <option value="{{ $hook }}" @selected($hook === $card['hook'])>
                                            Branch {{ intdiv($hook - 1, $hooksPerBranch) + 1 }} · Hook {{ ($hook - 1) % $hooksPerBranch + 1 }}
                                        </option>
                                    @endforeach
                                </select>
                                <button class="btn-secondary" type="submit">Hang on this hook</button>
                                @error('hook')
                                    <p class="text-sm text-berry" role="alert">{{ $message }}</p>
                                @enderror
                            </form>
                        @else
                            <ol class="grid gap-2" aria-label="{{ $card['name'] }}’s gift ideas">
                                @for($position = 1; $position <= 5; $position++)
                                    <li class="paper-row">
                                        <span class="paper-number" aria-hidden="true">{{ $position }}</span>
                                        <span class="min-w-0 break-words">{{ $card['wishes'][$position] ?? 'No wish added' }}</span>
                                    </li>
                                @endfor
                            </ol>
                        @endif
                    </div>
                </div>
            @endforeach
    </div>

    <dialog class="wishlist-dialog wishlist-paper" data-note-dialog data-selected-card="{{ $selectedCard ?? '' }}"
        aria-labelledby="note-dialog-title">
        <div class="flex items-start justify-between gap-3 px-4 pt-4 pb-3 sm:px-5">
            <div class="min-w-0">
                <p class="eyebrow">Christmas Wishlist</p>
                <h2 id="note-dialog-title" class="display mt-1 text-3xl [overflow-wrap:anywhere]" data-note-title></h2>
            </div>
            <form method="dialog">
                <button type="submit" class="note-close" aria-label="Close wishlist" autofocus>×</button>
            </form>
        </div>
        <div data-note-body></div>
    </dialog>
</x-layout>
