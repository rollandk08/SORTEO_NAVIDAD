<?php

namespace App\Http\Controllers;

use App\Domain\Invitations\AccessCodeDelivery;
use App\Domain\Invitations\InvitationService;
use App\Models\Event;
use App\Models\Invitation;
use App\Models\Participant;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class InvitationController extends Controller
{
    public function create(Request $request): View
    {
        $event = Event::query()->latest('id')->first();
        $participants = $event?->participants()->whereNotNull('registered_at')->orderBy('name')->get(['id', 'name']) ?? collect();
        if ($request->query->has('participant')) {
            $id = $request->query('participant');
            abort_unless(is_string($id) && ctype_digit($id), 404);
            $participant = $participants->firstWhere('id', (int) $id);
            abort_unless($participant, 404);

            return view('auth.join', ['participant' => $participant]);
        }

        return view('auth.participants', ['participants' => $participants]);
    }

    public function issue(Event $event, Participant $participant, InvitationService $service, AccessCodeDelivery $delivery): RedirectResponse
    {
        Gate::authorize('invite', $participant);
        if (! $participant->isRegistered() || ! $participant->email) {
            return back()->withErrors(['email' => 'Guarda el nombre y el correo del participante antes de enviarle un código.']);
        }
        $code = $service->issue($participant);

        return redirect()->route('admin.events.show', $event)->with('status', $delivery->send($participant->email, $code)
            ? 'Se envió un código nuevo al correo del participante.'
            : 'No se pudo enviar el código. Revisa la configuración del correo y vuelve a intentarlo.');
    }

    public function accept(Request $request, InvitationService $service): RedirectResponse
    {
        $request->session()->forget('pending_invitation');
        $invitation = $service->findForCode($request->post('code'));
        $selected = $request->post('participant_id');
        $matchesSelection = $selected === null || ((is_string($selected) || is_int($selected))
            && ctype_digit((string) $selected) && $invitation?->participant_id === (int) $selected);
        if (! $invitation || ! $matchesSelection) {
            return $this->invalidCode();
        }
        if ($invitation->participant->isRegistered()) {
            return $this->signIn($request, $invitation);
        }

        Auth::guard('participant')->logout();
        $request->session()->forget('invitation_id');
        $request->session()->regenerate(true);
        $request->session()->put('pending_invitation', [
            'id' => $invitation->id,
            'expires_at' => now()->addMinutes(10)->timestamp,
        ]);

        return redirect()->route('join.name');
    }

    public function showName(Request $request, InvitationService $service): View|RedirectResponse
    {
        if (! $this->pendingInvitation($request, $service)) {
            return $this->invalidCode();
        }

        return view('auth.join-name');
    }

    public function storeName(Request $request, InvitationService $service): RedirectResponse
    {
        $invitation = $this->pendingInvitation($request, $service);
        if (! $invitation) {
            return $this->invalidCode();
        }

        $data = $request->validate(
            ['name' => ['required', 'string', 'max:100']],
            ['name.required' => 'Escribe tu nombre.', 'name.string' => 'Escribe un nombre válido.', 'name.max' => 'Tu nombre no puede exceder 100 caracteres.'],
        );

        return $this->signIn($request, $service->registerName($invitation, $data['name']));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('participant')->logout();
        $request->session()->forget(['invitation_id', 'pending_invitation']);
        $request->session()->regenerate(true);

        return redirect()->route('home');
    }

    private function pendingInvitation(Request $request, InvitationService $service): ?Invitation
    {
        $pending = $request->session()->get('pending_invitation');
        if (! $pending || $pending['expires_at'] <= now()->timestamp) {
            return null;
        }

        return $service->findForSession($pending['id']);
    }

    private function signIn(Request $request, Invitation $invitation): RedirectResponse
    {
        if ($invitation->accepted_at === null) {
            Invitation::whereKey($invitation->id)->whereNull('accepted_at')->update(['accepted_at' => now()]);
        }
        Auth::guard('participant')->login($invitation->participant);
        $request->session()->regenerate(true);
        $request->session()->forget('pending_invitation');
        $request->session()->put('invitation_id', $invitation->id);

        return redirect()->route('secret.show');
    }

    private function invalidCode(): RedirectResponse
    {
        return redirect()->route('join')->withErrors(['code' => InvitationService::INVALID_CODE]);
    }
}
