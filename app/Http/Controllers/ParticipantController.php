<?php

namespace App\Http\Controllers;

use App\Domain\Invitations\AccessCodeDelivery;
use App\Domain\Invitations\InvitationService;
use App\Domain\Participants\ParticipantService;
use App\Http\Requests\ParticipantRequest;
use App\Models\Event;
use App\Models\Participant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class ParticipantController extends Controller
{
    public function store(ParticipantRequest $request, Event $event, InvitationService $service, AccessCodeDelivery $delivery): RedirectResponse
    {
        Gate::authorize('update', $event);
        $data = $request->validated();
        $entry = $service->registerByOrganizer($event, $data);

        return redirect()->route('admin.events.show', $event)
            ->with('status', $delivery->send($data['email'], $entry['code'])
                ? 'Participante registrado. Se envió su código privado al correo indicado.'
                : 'Participante registrado. No se pudo enviar su código. Usa «Enviar nuevo código» cuando el correo esté disponible.');
    }

    public function update(ParticipantRequest $request, Event $event, Participant $participant, InvitationService $service, AccessCodeDelivery $delivery): RedirectResponse
    {
        Gate::authorize('update', $participant);
        $data = $request->validated();
        $entry = $service->registerByOrganizer($event, $data, $participant);
        $status = 'Datos del participante actualizados.';
        if ($entry['code'] !== null) {
            $status .= $delivery->send($data['email'], $entry['code'])
                ? ' Se envió un código privado al correo guardado.'
                : ' No se pudo enviar el código. Puedes usar «Enviar nuevo código».';
        }

        return redirect()->route('admin.events.show', $event)
            ->with('status', $status);
    }

    public function destroy(Event $event, Participant $participant, ParticipantService $service): RedirectResponse
    {
        Gate::authorize('delete', $participant);
        $service->remove($participant);

        return redirect()->route('admin.events.show', $event)
            ->with('status', 'Participante eliminado. Sus códigos de acceso y su lista de deseos fueron eliminados.');
    }
}
