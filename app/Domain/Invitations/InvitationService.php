<?php

namespace App\Domain\Invitations;

use App\Domain\Events\EventLock;
use App\Domain\Events\EventService;
use App\Domain\Participants\ParticipantService;
use App\Domain\Participants\RegistrationName;
use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\Invitation;
use App\Models\Participant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class InvitationService
{
    public const INVALID_CODE = 'No pudimos validar la invitación. Revisa el código o contacta con el organizador.';

    private const INITIAL_COUNT = 8;

    public function __construct(
        private EventLock $lock,
        private EventService $events,
        private ParticipantService $participants,
    ) {}

    /** @return array{participant_id: int, code: string} */
    public function addParticipant(Event $event): array
    {
        return DB::transaction(function () use ($event): array {
            $participant = $this->participants->add($event, ['name' => 'Invitación pendiente']);

            return $this->createCode($participant);
        }, 5);
    }

    /** @return array{participant_id: int, code: ?string} */
    public function registerByOrganizer(Event $event, array $data, ?Participant $existing = null): array
    {
        return $this->lock->run($event, function (Event $current) use ($data, $existing): array {
            $this->events->assertEditable($current);
            $name = RegistrationName::display($data['name']);
            if (mb_strlen($name) > 100 || ! preg_match('/\p{L}/u', $name) || preg_match('/[\p{Cc}\p{Cf}]/u', $name)) {
                throw ValidationException::withMessages(['name' => 'Escribe un nombre válido de hasta 100 caracteres.']);
            }
            $key = RegistrationName::key($name);
            if ($current->participants()->where('registration_name_key', $key)->when($existing, fn ($query) => $query->where('id', '!=', $existing->id))->exists()) {
                throw ValidationException::withMessages(['name' => 'Ese nombre ya está registrado en este evento.']);
            }
            $attributes = ['name' => $name, 'email' => $data['email'] ?? null];
            if ($existing) {
                $participant = $current->participants()->findOrFail($existing->id);
                $needsCode = ! $participant->isRegistered() || $participant->email !== $attributes['email'];
                $this->participants->update($participant, $attributes);
            } else {
                $participant = $this->participants->add($current, $attributes);
                $needsCode = true;
            }
            $participant->registered_at ??= now();
            $participant->registration_name_key = $key;
            $participant->save();

            return [
                'participant_id' => $participant->id,
                'code' => $needsCode ? $this->issue($participant) : null,
            ];
        });
    }

    /** @return list<array{participant_id: int, code: string}> */
    public function issueInitial(Event $event): array
    {
        return $this->lock->run($event, function (Event $current): array {
            $this->events->assertEditable($current);
            $slots = $this->initialSlots($current);
            while ($slots->count() < self::INITIAL_COUNT) {
                $slots->push($this->participants->add($current, ['name' => 'Invitación pendiente']));
            }

            $issued = [];
            foreach ($slots as $participant) {
                if (! $participant->invitations_exists) {
                    $issued[] = $this->createCode($participant);
                }
            }

            return $issued;
        });
    }

    public function initialInvitationsMissing(Event $event): int
    {
        return self::INITIAL_COUNT - $this->initialSlots($event)->where('invitations_exists', true)->count();
    }

    public function issue(Participant $participant): string
    {
        return $this->lock->run($participant->event, function (Event $event) use ($participant): string {
            $participant->refresh();
            if (! $event->status->acceptsParticipants() && ! $participant->isRegistered()) {
                throw ValidationException::withMessages(['event' => 'No se puede emitir una invitación para este participante en el estado actual.']);
            }
            $participant->invitations()->whereNull('revoked_at')->update(['revoked_at' => now()]);

            return $this->createCode($participant)['code'];
        });
    }

    public function findForCode(mixed $code): ?Invitation
    {
        if (! is_string($code) || preg_match('/\A(?:[0-9]{8}|[a-f0-9]{64})\z/i', $code) !== 1) {
            return null;
        }

        return $this->findUsable(['code_hash' => $this->protectDigest(hash('sha256', strtolower($code)))]);
    }

    public function findForSession(int $invitationId): ?Invitation
    {
        return $this->findUsable(['id' => $invitationId]);
    }

    public function registerName(Invitation $invitation, string $name): Invitation
    {
        $name = RegistrationName::display($name);
        if (! preg_match('/\p{L}/u', $name) || preg_match('/[\p{Cc}\p{Cf}]/u', $name)) {
            throw ValidationException::withMessages(['name' => 'Escribe un nombre válido.']);
        }

        return $this->lock->run($invitation->participant->event, function (Event $event) use ($invitation, $name): Invitation {
            $current = $invitation->fresh(['participant']);
            if (! $current || ! $this->canEnter($current, $event)) {
                throw ValidationException::withMessages(['code' => self::INVALID_CODE]);
            }

            $participant = $current->participant;
            if ($participant->isRegistered()) {
                return $current;
            }

            $nameKey = RegistrationName::key($name);
            if ($event->participants()->where('registration_name_key', $nameKey)->exists()) {
                throw ValidationException::withMessages(['name' => 'Ese nombre ya está registrado en este evento. Usa tu nombre completo para distinguirte.']);
            }

            $participant->name = $name;
            $participant->registration_name_key = $nameKey;
            $participant->registered_at = now();
            $participant->save();
            $current->accepted_at = $participant->registered_at;
            $current->save();

            return $current;
        });
    }

    /** @return Collection<int, Participant> */
    private function initialSlots(Event $event): Collection
    {
        return $event->participants()->withExists('invitations')->orderBy('id')->limit(self::INITIAL_COUNT)->get();
    }

    /** @return array{participant_id: int, code: string} */
    private function createCode(Participant $participant): array
    {
        do {
            $code = sprintf('%08d', random_int(0, 99999999));
            $hash = $this->protectDigest(hash('sha256', $code));
        } while (Invitation::where('code_hash', $hash)->exists());
        $participant->invitations()->create([
            'code_hash' => $hash,
            'expires_at' => now()->addDays((int) config('santa.invitation_days')),
        ]);

        return ['participant_id' => $participant->id, 'code' => $code];
    }

    public function protectDigest(string $digest): string
    {
        $pepper = config('santa.invitation_pepper');

        return is_string($pepper) && $pepper !== ''
            ? hash_hmac('sha256', $digest, $pepper)
            : $digest;
    }

    /** @param array{code_hash: string}|array{id: int} $criteria */
    private function findUsable(array $criteria): ?Invitation
    {
        $invitation = Invitation::query()->active()->with('participant.event')->where($criteria)->first();

        return $invitation && $this->canEnter($invitation, $invitation->participant->event) ? $invitation : null;
    }

    private function canEnter(Invitation $invitation, Event $event): bool
    {
        return $invitation->isActive()
            && ($invitation->participant->isRegistered()
                ? $event->status !== EventStatus::Configuration
                : $event->status === EventStatus::Registration);
    }
}
