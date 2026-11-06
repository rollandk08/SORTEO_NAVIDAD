<?php

namespace App\Http\Controllers;

use App\Domain\Draw\Contracts\DrawService;
use App\Domain\Events\EventService;
use App\Models\Event;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class DrawController extends Controller
{
    public function store(Event $event, DrawService $draw): RedirectResponse
    {
        Gate::authorize('update', $event);
        $draw->draw($event);

        return redirect()->route('admin.events.show', $event)
            ->with('status', 'Sorteo guardado. Cada participante podrá revelar únicamente su propio destinatario.');
    }

    public function newRound(Event $event, EventService $events): RedirectResponse
    {
        Gate::authorize('update', $event);

        return redirect()->route('admin.events.show', $events->newRound($event))
            ->with('status', 'Nueva ronda creada. Prepara sus invitaciones independientes.');
    }
}
