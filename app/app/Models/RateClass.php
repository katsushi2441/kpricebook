<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** 掛け率の区分（価格表の「仕切区分」） */
class RateClass extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array { return ['rate' => 'float']; }

    public function maker(): BelongsTo { return $this->belongsTo(Maker::class); }
}
