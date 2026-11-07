<?php

namespace App\Http\Controllers;

use App\Domain\Events\EventService;
use App\Http\Requests\EventRequest;
use App\Models\Event;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class EventController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', Event::class);

        return view('admin.events.index', ['events' => Event::withCount('participants')->latest()->paginate(12)]);
    }

    public function store(EventRequest $request, EventService $service): RedirectResponse
    {
        Gate::authorize('create', Event::class);

        return redirect()->route('admin.events.show', $service->create($request->validated()))->with('status', 'Evento creado. Ya puedes registrar los nombres y generar sus códigos.');
    }

    public function show(Event $event): View
    {
        Gate::authorize('view', $event);

        $event->loadCount([
            'participants',
            'participants as registered_count' => fn (Builder $query) => $query->whereNotNull('registered_at'),
            'participants as pending_count' => fn (Builder $query) => $query->whereNull('registered_at')->whereHas(
                'invitations', fn (Builder $invitations) => $invitations->active(),
            ),
        ]);

        return view('admin.events.show', [
            'event' => $event,
            'participants' => $event->participants()->withExists([
                'invitations',
                'invitations as has_active_invitation' => fn (Builder $query) => $query->active(),
            ])->orderBy('id')->paginate(20),
        ]);
    }

    public function update(EventRequest $request, Event $event, EventService $service): RedirectResponse
    {
        Gate::authorize('update', $event);
        $service->update($event, $request->validated());

        return back()->with('status', 'Configuración guardada.');
    }

    public function open(Event $event, EventService $service): RedirectResponse
    {
        Gate::authorize('update', $event);
        $service->openRegistration($event);

        return back()->with('status', 'Registro abierto. Los participantes ya pueden ingresar con su código.');
    }

    public function destroy(Event $event, EventService $service): RedirectResponse
    {
        Gate::authorize('delete', $event);
        $service->remove($event);

        return redirect()->route('admin.events.index')->with('status', 'Evento eliminado.');
    }

    public function close(Event $event, EventService $service): RedirectResponse
    {
        Gate::authorize('update', $event);
        $service->closeRegistration($event);

        return back()->with('status', 'Registro cerrado. La lista de participantes confirmados quedó fijada.');
    }
}
