<?php

namespace App\Domain\Draw;

use App\Domain\Events\EventLock;
use App\Models\Event;
use App\Models\Invitation;
use App\Models\Participant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RevealService
{
    public function __construct(private EventLock $lock) {}

    public function reveal(Participant $participant, int $invitationId): void
    {
        $this->lock->run($participant->event, function (Event $event) use ($participant, $invitationId): void {
            $validInvitation = Invitation::query()->active()->whereKey($invitationId)
                ->where('participant_id', $participant->id)->exists();
            if (! $validInvitation || $event->drawn_at === null) {
                throw ValidationException::withMessages(['reveal' => 'El lanzamiento no está disponible. Vuelve a ingresar con tu código vigente.']);
            }

            $changed = DB::table('assignments')
                ->where('event_id', $event->id)
                ->where('giver_id', $participant->id)
                ->whereNull('revealed_at')
                ->update(['revealed_at' => now(), 'updated_at' => now()]);

            if ($changed !== 1) {
                throw ValidationException::withMessages(['reveal' => 'Tu lanzamiento ya quedó registrado. Puedes consultar tu resultado guardado.']);
            }
        });
    }

    /** @return array{name: string, items: list<array{title: string, notes: ?string, url: ?string}>}|null */
    public function recipient(Participant $participant): ?array
    {
        $assignment = $participant->assignment()
            ->where('event_id', $participant->event_id)->whereNotNull('revealed_at')->first();
        if (! $assignment) {
            return null;
        }

        $receiver = $assignment->receiver()->with('giftList.items')->firstOrFail();

        return [
            'name' => $receiver->name,
            'items' => $receiver->giftList->items->map(fn ($item): array => [
                'title' => $item->title,
                'notes' => $item->notes,
                'url' => $item->url,
            ])->all(),
        ];
    }
}
