<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GiftList extends Model
{
    protected $fillable = [];

    protected function casts(): array
    {
        return ['participant_id' => 'integer', 'ornament_hook' => 'integer', 'tree_seen_at' => 'datetime'];
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(GiftItem::class);
    }
}
