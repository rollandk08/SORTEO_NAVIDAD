<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class RequireSecretReveal
{
    public function handle(Request $request, Closure $next): Response
    {
        $participant = Auth::guard('participant')->user();
        $revealed = $participant->assignment()->where('event_id', $participant->event_id)
            ->whereNotNull('revealed_at')->exists();

        if (! $revealed) {
            return redirect()->route('secret.show');
        }

        return $next($request);
    }
}
