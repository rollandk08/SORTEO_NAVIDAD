<?php

namespace App\Domain\Events;

use App\Models\Event;
use Closure;
use Illuminate\Support\Facades\DB;

final class EventLock
{
    public function run(Event $event, Closure $operation): mixed
    {
        return DB::transaction(function () use ($event, $operation) {
            // The first write locks this InnoDB row or SQLite's writer before any reads.
            Event::whereKey($event->id)->increment('lock_version');

            return $operation(Event::query()->useWritePdo()->lockForUpdate()->findOrFail($event->id));
        }, 5);
    }
}
