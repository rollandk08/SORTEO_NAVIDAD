<?php

namespace App\Http\Controllers;

use App\Domain\Invitations\InvitationService;
use App\Domain\Participants\ParticipantService;
use App\Http\Requests\ParticipantRequest;
use App\Models\Event;
use App\Models\Participant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class ParticipantController extends Controller
{
    public function store(ParticipantRequest $request, Event $event, InvitationService $service): RedirectResponse
    {
        Gate::authorize('update', $event);
        $code = $service->registerByOrganizer($event, $request->validated());

        return redirect()->route('admin.events.show', $event)
            ->with('issued_invitations', ['event_id' => $event->id, 'codes' => [$code]])
            ->with('status', 'Participante registrado. Copia su código privado para compartirlo.');
    }

    public function update(ParticipantRequest $request, Event $event, Participant $participant, InvitationService $service): RedirectResponse
    {
        Gate::authorize('update', $participant);
        $code = $service->registerByOrganizer($event, $request->validated(), $participant);

        return redirect()->route('admin.events.show', $event)
            ->with('issued_invitations', ['event_id' => $event->id, 'codes' => [$code]])
            ->with('status', 'Nombre registrado. Copia su nuevo código privado.');
    }

    public function destroy(Event $event, Participant $participant, ParticipantService $service): RedirectResponse
    {
        Gate::authorize('delete', $participant);
        $service->remove($participant);

        return redirect()->route('admin.events.show', $event)
            ->with('status', 'Participante eliminado. Sus códigos de acceso y su lista de deseos fueron eliminados.');
    }
}
