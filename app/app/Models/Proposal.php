<?php

namespace App\Models;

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

    protected $guarded = [];

    protected function casts(): array { return ['hide_list' => 'boolean', 'decided_at' => 'datetime', 'exported_at' => 'datetime']; }

    public function maker(): BelongsTo { return $this->belongsTo(Maker::class); }

    public function listing(): BelongsTo { return $this->belongsTo(Listing::class); }

    public function priceListItem(): BelongsTo { return $this->belongsTo(PriceListItem::class); }
}
