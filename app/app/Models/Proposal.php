<?php

namespace App\Models;

use App\Services\Pricer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 値付けの案。点検（Checker）と AI（MCP）は「下書き」しか作れない。人が承認したものだけを書き出す。
 */
class Proposal extends Model
{
    public const KINDS = [
        'new' => '未掲載の品を載せる',
        'reprice' => '売価を式に合わせる',
        'hide_list' => '定価を出さない',
        'discontinued' => '価格表から消えた',
        'duplicate' => '同じ品番が2つ掲載',
        'benchmark' => '他店の相場に合わせる',
        'ai' => 'AI の提案',
    ];

    /** 一覧のバッジに出す短い名前 */
    public const SHORT = ['new' => '未掲載', 'reprice' => '式より安い', 'hide_list' => '定価超え', 'discontinued' => '価格表に無い', 'duplicate' => '重複', 'benchmark' => '相場より高い', 'ai' => 'AI の提案'];

    public const STATUSES = ['draft' => '下書き', 'approved' => '承認', 'rejected' => '見送り', 'exported' => '書き出し済み'];

    /** 売価を動かす案（下限の点検をする） */
    public const PRICED = ['new', 'reprice', 'benchmark', 'ai'];

    protected $guarded = [];

    protected function casts(): array { return ['hide_list' => 'boolean', 'decided_at' => 'datetime', 'exported_at' => 'datetime']; }

    public function maker(): BelongsTo { return $this->belongsTo(Maker::class); }

    public function listing(): BelongsTo { return $this->belongsTo(Listing::class); }

    /** 利益率の下限の売価（税抜）。仕切が無ければ null */
    public function floorPrice(): ?int
    {
        return $this->maker && $this->cost !== null ? (new Pricer($this->maker))->minPrice((int) $this->cost) : null;
    }

    /**
     * この売価にすると、利益率の下限を下回るか。メーカーの式どおりの売価は、式を決めたときに人が選んだ値段なので問わない。
     */
    public function belowFloor(?int $price): bool
    {
        $min = $this->floorPrice();
        if ($min === null || $price === null || ! in_array($this->kind, self::PRICED, true)) {
            return false;
        }
        return $price < $min && $price !== (new Pricer($this->maker))->price((int) $this->cost);
    }

    /** 承認のときに売価を書き換える。「定価を出さない」も新しい売価で決め直し、元の案の値段を理由に残す */
    public function changePrice(int $price): void
    {
        if ($price === $this->proposed_price) {
            return;
        }
        $this->reason = trim($this->reason.'（承認のときに '.($this->proposed_price === null ? '売価なし' : number_format($this->proposed_price).'円').' から '.number_format($price).'円 に変更）');
        $this->proposed_price = $price;
        if ($this->maker) {
            $this->hide_list = (new Pricer($this->maker))->hideList($price, $this->list_price);
        }
    }

    public function priceListItem(): BelongsTo { return $this->belongsTo(PriceListItem::class); }
}
