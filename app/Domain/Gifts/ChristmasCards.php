<?php

namespace App\Domain\Gifts;

use App\Domain\Events\EventLock;
use App\Models\Event;
use App\Models\GiftList;
use App\Models\Participant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ChristmasCards
{
    public const CARDS_PER_BRANCH = 8;

    public const HOOKS_PER_BRANCH = 12;

    public function __construct(private EventLock $lock) {}

    /** @return array{cards: list<array>, freeHooks: list<int>, branchCount: int} */
    public function display(Event $event, int $ownerId): array
    {
        $roster = $event->participants()->orderBy('id')->with(['giftList.items' => fn ($items) => $items->whereNotNull('position')])->get();
        $branchCount = max(1, (int) ceil($roster->count() / self::CARDS_PER_BRANCH));
        $freeHooks = [];
        $cards = [];

        for ($branch = 0; $branch < $branchCount; $branch++) {
            for ($hook = 1; $hook <= self::HOOKS_PER_BRANCH; $hook++) {
                $freeHooks[$branch * self::HOOKS_PER_BRANCH + $hook] = true;
            }
        }

        foreach ($roster as $index => $member) {
            $list = $member->giftList;
            $default = $this->defaultHook($index);
            $hook = $list->ornament_hook ?? $default;
            // Pending slots retain their default hook so late registrations cannot collide.
            if ($member->id !== $ownerId) {
                unset($freeHooks[$hook]);
            }
            if ($member->isRegistered()) {
                $cards[] = [
                    'id' => $member->id,
                    'name' => $member->name,
                    'hook' => $hook,
                    'wishes' => $list->items->pluck('title', 'position')->all(),
                ];
            }
        }

        // Future members use only default hooks. Keep unused defaults in reserve.
        for ($index = $roster->count(); $index < $branchCount * self::CARDS_PER_BRANCH; $index++) {
            unset($freeHooks[$this->defaultHook($index)]);
        }

        return ['cards' => $cards, 'freeHooks' => array_keys($freeHooks), 'branchCount' => $branchCount];
    }

    /** @param list<?string> $wishes */
    public function save(Participant $participant, array $wishes): void
    {
        $this->lock->run($participant->event, function () use ($participant, $wishes): void {
            $list = $participant->giftList;
            $existing = $list->items()->whereNotNull('position')->get()->keyBy('position');

            foreach ($wishes as $index => $title) {
                $position = $index + 1;
                $item = $existing->get($position);

                if ($title === null || $title === '') {
                    $item?->delete();
                } elseif ($item === null) {
                    $item = $list->items()->make(['title' => $title]);
                    $item->position = $position;
                    $item->save();
                } elseif ($item->title !== $title) {
                    $item->update(['title' => $title, 'notes' => null, 'url' => null]);
                }
            }
        });
    }

    public function move(Participant $participant, int $hook): void
    {
        $this->lock->run($participant->event, function (Event $event) use ($participant, $hook): void {
            $available = $this->display($event, $participant->id)['freeHooks'];
            if (! in_array($hook, $available, true)) {
                throw ValidationException::withMessages(['hook' => 'That hook is occupied or unavailable. Choose another one.']);
            }

            $list = $participant->giftList;
            $list->ornament_hook = $hook;
            $list->save();
        });
    }

    public function markSeen(GiftList $list): void
    {
        DB::table('gift_lists')->where('id', $list->id)->whereNull('tree_seen_at')
            ->update(['tree_seen_at' => now()]);
    }

    private function defaultHook(int $index): int
    {
        return intdiv($index, self::CARDS_PER_BRANCH) * self::HOOKS_PER_BRANCH
            + $index % self::CARDS_PER_BRANCH + 1;
    }
}
