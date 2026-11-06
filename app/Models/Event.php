<?php

namespace App\Models;

use App\Enums\EventStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Event extends Model
{
    protected $fillable = ['slug', 'name', 'description', 'exchange_date'];

    protected function casts(): array
    {
        return ['status' => EventStatus::class, 'exchange_date' => 'date', 'registration_closed_at' => 'datetime', 'drawn_at' => 'datetime'];
    }

    public function participants(): HasMany
    {
        return $this->hasMany(Participant::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }
}
