<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GiftItem extends Model
{
    protected $fillable = ['title', 'notes', 'url'];

    public function giftList(): BelongsTo
    {
        return $this->belongsTo(GiftList::class);
    }
}
