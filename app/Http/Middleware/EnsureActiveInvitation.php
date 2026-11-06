<?php

namespace App\Http\Middleware;

use App\Domain\Invitations\InvitationService;
use App\Models\Invitation;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveInvitation
{
    public function handle(Request $request, Closure $next): Response
    {
        $participant = Auth::guard('participant')->user();
        $invitation = Invitation::find($request->session()->get('invitation_id'));
        if (! $participant?->isRegistered() || ! $invitation || $invitation->participant_id !== $participant->id || ! $invitation->isActive()) {
            Auth::guard('participant')->logout();
            $request->session()->forget('invitation_id');

            return redirect()->route('join')->withErrors(['code' => InvitationService::INVALID_CODE]);
        }

        return $next($request);
    }
}
