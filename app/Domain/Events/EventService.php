<?php

namespace App\Domain\Events;

use App\Enums\EventStatus;
use App\Models\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class EventService
{
    public function __construct(private EventLock $lock) {}

    public function create(array $data): Event
    {
        return Event::create([...$data, 'slug' => Str::slug($data['name']).'-'.Str::lower(Str::random(8))]);
    }

    public function update(Event $event, array $data): void
    {
        $this->lock->run($event, function (Event $current) use ($data) {
            $this->assertEditable($current);
            $current->update($data);
        });
    }

    public function openRegistration(Event $event): void
    {
        $this->lock->run($event, function (Event $current) {
            if ($current->status !== EventStatus::Configuration) {
                throw ValidationException::withMessages(['event' => 'Solo puedes abrir el registro de un evento que esté en configuración.']);
            }
            $current->status = EventStatus::Registration;
            $current->save();
        });
    }

    public function remove(Event $event): void
    {
        $this->lock->run($event, function (Event $current): void {
            if ($current->drawn_at !== null || $current->status === EventStatus::Finished || $current->assignments()->exists()) {
                throw ValidationException::withMessages(['event' => 'No se puede eliminar un evento que ya tiene un sorteo.']);
            }
            if (Event::where('previous_round_id', $current->id)->exists()) {
                throw ValidationException::withMessages(['event' => 'No se puede eliminar un evento con rondas posteriores.']);
            }

            $current->delete();
        });
    }

    public function closeRegistration(Event $event): void
    {
        $this->lock->run($event, function (Event $current) {
            if ($current->status !== EventStatus::Registration || $current->participants()->whereNotNull('registered_at')->count() < 2) {
                throw ValidationException::withMessages(['event' => 'Abre el registro y espera a que al menos dos participantes confirmen su nombre antes de cerrarlo.']);
            }
            if ($current->participants()->whereNull('registered_at')->exists()) {
                throw ValidationException::withMessages(['event' => 'Todos los participantes admitidos deben confirmar su nombre antes de cerrar el registro.']);
            }
            $current->status = EventStatus::Drawing;
            $current->registration_closed_at = now();
            $current->save();
        });
    }

    public function assertEditable(Event $event): void
    {
        if ($event->drawn_at !== null || ! $event->status->acceptsParticipants()) {
            throw ValidationException::withMessages(['event' => 'El registro está cerrado. La lista y la configuración ya no se pueden modificar.']);
        }
    }

    public function newRound(Event $event): Event
    {
        return $this->lock->run($event, function (Event $current): Event {
            if ($current->drawn_at === null) {
                throw ValidationException::withMessages(['event' => 'La ronda actual todavía no ha sido sorteada.']);
            }
            $round = $this->create([
                'name' => Str::limit($current->name, 130, '').' · Nueva ronda',
                'description' => $current->description,
                'exchange_date' => $current->exchange_date?->format('Y-m-d'),
            ]);
            $round->previous_round_id = $current->id;
            $round->save();

            return $round;
        });
    }
}
