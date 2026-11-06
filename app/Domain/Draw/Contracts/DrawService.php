<?php

namespace App\Domain\Draw\Contracts;

use App\Domain\Draw\DrawResult;
use App\Models\Event;

interface DrawService
{
    /**
     * Only closed Drawing events with at least two participants, all registered.
     * Generate a uniform derangement with one incoming and outgoing pair each.
     * Reject pending registrations, self assignments and cross-event pairs.
     * Persist atomically; refuse repeat draws; transition to Finished on success.
     * Never expose pairs in HTTP responses or logs.
     */
    public function draw(Event $event): DrawResult;
}
