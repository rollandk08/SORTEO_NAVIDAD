<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Assignment extends Model
{
    protected $guarded = ['*'];

    protected $hidden = ['giver_id', 'receiver_id', 'giver', 'receiver'];

    protected function casts(): array
    {
        return ['revealed_at' => 'datetime'];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function giver(): BelongsTo
    {
        return $this->belongsTo(Participant::class, 'giver_id');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(Participant::class, 'receiver_id');
    }
}
