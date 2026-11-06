<?php

namespace App\Http\Controllers;

use App\Domain\Gifts\ChristmasCards;
use App\Http\Requests\ChristmasWishlistRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class ChristmasTreeController extends Controller
{
    public function show(Request $request, ChristmasCards $cards): View
    {
        $participant = Auth::guard('participant')->user()->load('event', 'giftList');
        $display = $cards->display($participant->event, $participant->id);
        $branch = max(1, min($request->integer('branch', 1), $display['branchCount']));

        return view('christmas-tree', [
            ...$display,
            'branch' => $branch,
            'hooksPerBranch' => ChristmasCards::HOOKS_PER_BRANCH,
            'ownerId' => $participant->id,
            'selectedCard' => $request->session()->has('errors') ? $participant->id : $request->integer('note'),
            'playIntro' => $participant->giftList->tree_seen_at === null,
        ]);
    }

    public function update(ChristmasWishlistRequest $request, ChristmasCards $cards): RedirectResponse
    {
        $participant = Auth::guard('participant')->user();
        $cards->save($participant, $request->validated('wishes'));

        return redirect()->route('tree.show', ['branch' => max(1, $request->integer('branch', 1)), 'note' => $participant->id])
            ->with('status', 'Your Christmas wishlist was saved.');
    }

    public function move(Request $request, ChristmasCards $cards): RedirectResponse
    {
        $participant = Auth::guard('participant')->user();
        Gate::forUser($participant)->authorize('update', $participant->giftList);
        $hook = (int) $request->validate(['hook' => ['required', 'integer', 'min:1']])['hook'];
        $cards->move($participant, $hook);

        $location = [
            'branch' => intdiv($hook - 1, ChristmasCards::HOOKS_PER_BRANCH) + 1,
        ];
        if (! $request->boolean('show_tree')) {
            $location['note'] = $participant->id;
        }

        return redirect()->route('tree.show', $location)
            ->with('status', 'Your card is hanging from its new hook.');
    }

    public function seen(ChristmasCards $cards): Response
    {
        $participant = Auth::guard('participant')->user();
        $cards->markSeen($participant->giftList);

        return response()->noContent();
    }
}
