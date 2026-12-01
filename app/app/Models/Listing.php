<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** 自社で売っている商品（通販サイトの掲載） */
class Listing extends Model
{
    protected $guarded = [];

    protected function casts(): array { return ['locked' => 'boolean', 'synced_at' => 'datetime']; }

    public function maker(): BelongsTo { return $this->belongsTo(Maker::class); }
}
