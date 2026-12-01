<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** メーカー（仕入先）。売価の式・送料・利益率の下限を持つ（2026-12-01） */
class Maker extends Model
{
    protected $guarded = [];

    /** 表の既定値と同じ（作った直後のモデルでも式が使えるように） */
    protected $attributes = ['list_tax' => 'excl', 'mult' => 1.09, 'add_amount' => 1500, 'rounding' => 'round', 'hide_list_when_over' => true,
        'ship_cost' => 1500, 'min_margin' => 0.06, 'tolerance' => 0.02, 'flag_above' => false, 'min_list' => 0];

    protected function casts(): array
    {
        return ['default_rate' => 'float', 'mult' => 'float', 'min_margin' => 'float', 'tolerance' => 'float', 'hide_list_when_over' => 'boolean', 'flag_above' => 'boolean'];
    }

    public function rateClasses(): HasMany { return $this->hasMany(RateClass::class); }

    public function priceLists(): HasMany { return $this->hasMany(PriceList::class); }

    public function listings(): HasMany { return $this->hasMany(Listing::class); }

    /** いま使う価格表（いちばん新しい版） */
    public function currentList(): ?PriceList
    {
        return $this->priceLists()->orderByDesc('effective_on')->orderByDesc('id')->first();
    }

    /** 区分 → 掛け率 */
    public function rateMap(): array
    {
        return $this->rateClasses()->pluck('rate', 'code')->map(fn ($r) => (float) $r)->all();
    }

    /** 式の説明（画面と MCP に出す） */
    public function formulaText(): string
    {
        $r = ['round' => '四捨五入', 'floor' => '切り捨て', 'ceil' => '切り上げ'][$this->rounding] ?? $this->rounding;
        return '売価（税抜）= 仕切 × '.rtrim(rtrim(number_format($this->mult, 4), '0'), '.').' ＋ '.number_format($this->add_amount).'円（'.$r.'）';
    }
}
