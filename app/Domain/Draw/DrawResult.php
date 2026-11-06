<?php

namespace App\Domain\Draw;

final readonly class DrawResult
{
    public function __construct(public int $eventId, public int $assignmentCount) {}
}
