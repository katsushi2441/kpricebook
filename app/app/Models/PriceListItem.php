<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** 価格表の1行 */
class PriceListItem extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array { return ['rate' => 'float', 'extra' => 'array']; }

    public function priceList(): BelongsTo { return $this->belongsTo(PriceList::class); }

    public function maker(): BelongsTo { return $this->belongsTo(Maker::class); }
}
