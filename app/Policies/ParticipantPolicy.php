<?php

namespace App\Policies;

use App\Models\Participant;
use App\Models\User;

class ParticipantPolicy
{
    public function update(User $user, Participant $participant): bool
    {
        return $user->is_admin === true;
    }

    public function invite(User $user, Participant $participant): bool
    {
        return $user->is_admin === true;
    }

    public function delete(User $user, Participant $participant): bool
    {
        return $user->is_admin === true;
    }
}
