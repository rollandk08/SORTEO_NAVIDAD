<?php

namespace Tests\Unit;

use App\Enums\EventStatus;
use PHPUnit\Framework\TestCase;

class EventStatusTest extends TestCase
{
    public function test_only_configuration_and_registration_accept_participants(): void
    {
        $this->assertTrue(EventStatus::Configuration->acceptsParticipants());
        $this->assertTrue(EventStatus::Registration->acceptsParticipants());
        $this->assertFalse(EventStatus::Drawing->acceptsParticipants());
        $this->assertFalse(EventStatus::Finished->acceptsParticipants());
    }
}
