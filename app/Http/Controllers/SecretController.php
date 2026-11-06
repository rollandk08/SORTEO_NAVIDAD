<?php

namespace App\Http\Controllers;

use App\Domain\Draw\RevealService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SecretController extends Controller
{
    public function show(RevealService $reveals): View
    {
        $participant = Auth::guard('participant')->user();

        return view('secret', [
            'recipient' => $reveals->recipient($participant),
            'drawReady' => $participant->event->drawn_at !== null,
        ]);
    }

    public function reveal(Request $request, RevealService $reveals): RedirectResponse|JsonResponse
    {
        $participant = Auth::guard('participant')->user();
        $reveals->reveal($participant, (int) $request->session()->get('invitation_id'));

        if ($request->expectsJson()) {
            return response()->json(['name' => $reveals->recipient($participant)['name']]);
        }

        return redirect()->route('secret.show');
    }
}
