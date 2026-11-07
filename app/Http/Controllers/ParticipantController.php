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
    public function store(Event $event, InvitationService $service): RedirectResponse
    {
        Gate::authorize('update', $event);
        $code = $service->addParticipant($event);

        return redirect()->route('admin.events.show', $event)
            ->with('issued_invitations', ['event_id' => $event->id, 'codes' => [$code]])
            ->with('status', 'Participante agregado. Su invitación está lista para compartir.');
    }

    public function update(ParticipantRequest $request, Event $event, Participant $participant, ParticipantService $service): RedirectResponse
    {
        Gate::authorize('update', $participant);
        $service->update($participant, $request->validated());

        return back()->with('status', 'Datos de la invitación actualizados.');
    }

    public function destroy(Event $event, Participant $participant, ParticipantService $service): RedirectResponse
    {
        Gate::authorize('delete', $participant);
        $service->remove($participant);

        return redirect()->route('admin.events.show', $event)
            ->with('status', 'Participante eliminado. Sus códigos de acceso y su lista de deseos fueron eliminados.');
    }
}
