<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** 取り込んだ価格表の版 */
class PriceList extends Model
{
    protected $guarded = [];

    protected function casts(): array { return ['effective_on' => 'date']; }

    public function maker(): BelongsTo { return $this->belongsTo(Maker::class); }

    public function items(): HasMany { return $this->hasMany(PriceListItem::class); }
}
