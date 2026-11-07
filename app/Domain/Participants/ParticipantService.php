<?php

namespace App\Domain\Participants;

use App\Domain\Events\EventLock;
use App\Domain\Events\EventService;
use App\Models\Event;
use App\Models\Participant;
use Illuminate\Validation\ValidationException;

final class ParticipantService
{
    public function __construct(private EventLock $lock, private EventService $events) {}

    public function add(Event $event, array $data): Participant
    {
        return $this->lock->run($event, function (Event $current) use ($data) {
            $this->events->assertEditable($current);
            $this->assertUniqueEmail($current, $data['email'] ?? null);
            $participant = $current->participants()->create($data);
            $participant->giftList()->create();

            return $participant;
        });
    }

    public function update(Participant $participant, array $data): void
    {
        $this->lock->run($participant->event, function (Event $current) use ($participant, $data): void {
            $this->events->assertEditable($current);
            $participant->refresh();
            if ($participant->isRegistered()) {
                throw ValidationException::withMessages(['name' => 'El nombre confirmado queda vinculado a su invitación.']);
            }
            $this->assertUniqueEmail($current, $data['email'] ?? null, $participant->id);
            $participant->update($data);
        });
    }

    public function remove(Participant $participant): void
    {
        $this->lock->run($participant->event, function (Event $current) use ($participant): void {
            $this->events->assertEditable($current);
            if ($current->assignments()->exists()) {
                throw ValidationException::withMessages(['event' => 'No se pueden eliminar participantes de una ronda con asignaciones.']);
            }

            $current->participants()->findOrFail($participant->id)->delete();
        });
    }

    private function assertUniqueEmail(Event $event, ?string $email, ?int $except = null): void
    {
        if ($email && $event->participants()->where('email', $email)->when($except, fn ($q) => $q->where('id', '!=', $except))->exists()) {
            throw ValidationException::withMessages(['email' => 'This email already belongs to a participant in this event.']);
        }
    }
}
