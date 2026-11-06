<?php

namespace App\Policies;

use App\Models\GiftList;
use App\Models\Participant;

class GiftListPolicy
{
    public function view(Participant $participant, GiftList $list): bool
    {
        return $participant->id === $list->participant_id;
    }

    public function update(Participant $participant, GiftList $list): bool
    {
        return $this->view($participant, $list) && $participant->isRegistered();
    }
}
