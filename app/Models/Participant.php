<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;

class Participant extends Authenticatable
{
    protected $fillable = ['name', 'email'];

    protected $hidden = ['email', 'registration_name_key'];

    protected function casts(): array
    {
        return ['event_id' => 'integer', 'registered_at' => 'datetime'];
    }

    public function isRegistered(): bool
    {
        return $this->registered_at !== null;
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(Invitation::class);
    }

    public function giftList(): HasOne
    {
        return $this->hasOne(GiftList::class);
    }

    public function assignment(): HasOne
    {
        return $this->hasOne(Assignment::class, 'giver_id');
    }
}
