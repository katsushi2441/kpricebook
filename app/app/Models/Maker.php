<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** メーカー（仕入先）。売価の式・送料・利益率の下限を持つ（2026-12-01） */
class Maker extends Model
{
    protected $guarded = [];

    /** 表の既定値と同じ（作った直後のモデルでも式が使えるように） */
    protected $attributes = ['list_tax' => 'excl', 'mult' => 1.2, 'add_amount' => 0, 'rounding' => 'round', 'round_unit' => 1, 'hide_list_when_over' => true,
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

    /**
     * いまの価格表の行（品番 → 行）。価格表が複数あれば、どれかに載っている品番はすべて入れ、
     * 同じ品番は適用日の新しい価格表の行を使う（部品の価格表＋公式サイト・カタログで確かめた機械、のように足していける）。
     */
    public function currentItems(): array
    {
        $out = [];
        $lists = $this->priceLists()->orderBy('effective_on')->orderBy('id')->pluck('id');
        foreach ($lists as $id) {
            foreach (PriceListItem::where('price_list_id', $id)->get() as $i) {
                $out[$i->code] = $i;
            }
        }
        return $out;
    }

    /**
     * いまの価格表の行を、品番と照合用の型式の両方から引けるようにしたもの。
     * 価格表を適用日の古い順に重ね、品番でも照合用の型式でも、新しい価格表の行が勝つ。
     */
    public function itemIndex(): array
    {
        $by = [];
        foreach ($this->priceLists()->orderBy('effective_on')->orderBy('id')->pluck('id') as $id) {
            foreach (PriceListItem::where('price_list_id', $id)->get() as $i) {
                $by[$i->code] = $i;
                if ($i->alias !== null && $i->alias !== '') {
                    $by[$i->alias] = $i;
                }
            }
        }
        return $by;
    }

    /**
     * 掲載（通販サイトの型番）→ 価格表の行。照合用の型式がある行は、その型式の掲載だけとつなぎ、品番が同じ別の掲載とはつながない
     * （2026-12-15 平和テクニカ S-5 に照合用型式 OYA16-S-5 を入れても、信栄物産の掲載 S-5 と比べていた）。
     */
    public function listingIndex(): array
    {
        $by = [];
        foreach ($this->priceLists()->orderBy('effective_on')->orderBy('id')->pluck('id') as $id) {
            foreach (PriceListItem::where('price_list_id', $id)->get() as $i) {
                $by[($i->alias !== null && $i->alias !== '') ? $i->alias : $i->code] = $i;
            }
        }
        return $by;
    }

    /** 通販サイトの型番の頭の記号（prefixes があればそれ、無ければ code） */
    public function prefixList(): array
    {
        $p = array_values(array_filter(array_map('trim', explode(',', (string) $this->prefixes))));
        return $p ?: [$this->code];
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
        $u = max(1, (int) ($this->round_unit ?? 1));
        $unit = $u > 1 ? number_format($u).'円単位で'.$r : $r;
        return '売価（税抜）= 仕切 × '.rtrim(rtrim(number_format($this->mult, 4), '0'), '.').' ＋ '.number_format($this->add_amount).'円（'.$unit.'）';
    }
}
