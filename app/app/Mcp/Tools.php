<?php

namespace App\Mcp;

use App\Models\Listing;
use App\Models\Maker;
use App\Models\PriceListItem;
use App\Models\Proposal;
use App\Services\Pricer;
use RuntimeException;

/**
 * MCP の道具（2026-12-01）。AI ができるのは、ここにある操作だけ。
 * 売価を変えることはできない。値付けの案は必ず「下書き」で入り、人が承認したものだけが書き出される。
 * 案の売価は、利益率の下限（メーカーの設定）を下回るものは受け付けない。
 */
class Tools
{
    public static function definitions(): array
    {
        $o = fn (array $props = [], array $req = []) => ['type' => 'object', 'properties' => (object) $props, 'required' => $req];
        $int = fn (string $d) => ['type' => 'integer', 'description' => $d];
        $str = fn (string $d) => ['type' => 'string', 'description' => $d];
        return [
            ['name' => 'list_makers', 'description' => 'メーカーの一覧（記号・売価の式・掛け率の区分・価格表（複数あれば合わせて使う）・掲載数）。', 'inputSchema' => $o()],
            ['name' => 'search_items', 'description' => '価格表（複数あれば合わせたもの）から品番・品名で探す（定価・区分・仕切・式の売価・いまの売価）。', 'inputSchema' => $o([
                'maker' => $str('メーカーの記号（ABC など。省略ですべて）'), 'q' => $str('品番か品名の一部'), 'limit' => $int('最大件数（既定 30・最大 200）')], ['q'])],
            ['name' => 'price_check', 'description' => '1品の値付けを調べる: 定価・仕切・式の売価・いまの売価・表示の定価・他店の相場・利益率・利益率の下限の売価・出ている案。', 'inputSchema' => $o([
                'maker' => $str('メーカーの記号'), 'code' => $str('品番')], ['maker', 'code'])],
            ['name' => 'list_proposals', 'description' => '値付けの案の一覧。', 'inputSchema' => $o([
                'status' => ['type' => 'string', 'enum' => array_keys(Proposal::STATUSES), 'description' => '状態（既定 draft）'],
                'kind' => ['type' => 'string', 'enum' => array_keys(Proposal::KINDS)], 'maker' => $str('メーカーの記号'), 'limit' => $int('最大件数（既定 50・最大 500）')])],
            ['name' => 'propose_price', 'description' => '値付けの案を出す。必ず「下書き」で入り、人が承認するまで何も変わらない。利益率の下限を下回る売価は受け付けない。理由には根拠（他店の相場・定価の変更など）を書く。', 'inputSchema' => $o([
                'maker' => $str('メーカーの記号'), 'code' => $str('品番'), 'price' => $int('案の売価（税抜）'), 'reason' => $str('理由と根拠')], ['maker', 'code', 'price', 'reason'])],
        ];
    }

    private static function maker(array $a): Maker
    {
        return Maker::where('code', (string) ($a['maker'] ?? ''))->firstOrFail();
    }

    private static function item(Maker $m, string $code): ?PriceListItem
    {
        return $m->itemIndex()[$code] ?? null;
    }

    public static function call(string $name, array $a, string $client): array
    {
        switch ($name) {
            case 'list_makers':
                $rows = Maker::withCount('listings')->orderBy('name')->get()->map(fn (Maker $m) => [
                    'code' => $m->code, 'name' => $m->name, 'formula' => $m->formulaText(), 'rate_classes' => $m->rateMap(),
                    'list_tax' => $m->list_tax === 'incl' ? '税込' : '税抜', 'min_margin' => $m->min_margin, 'ship_cost' => $m->ship_cost,
                    'price_lists' => $m->priceLists()->orderBy('effective_on')->orderBy('id')->get()->map(fn ($l) => ['title' => $l->title, 'effective_on' => $l->effective_on?->toDateString(), 'items' => $l->item_count])->all(),
                    'items' => count($m->currentItems()),
                    'listings' => $m->listings_count])->all();
                return [$rows, count($rows).'件'];
            case 'search_items':
                $lim = min(200, max(1, (int) ($a['limit'] ?? 30)));
                $makers = empty($a['maker']) ? Maker::all() : collect([self::maker($a)]);
                $q = (string) ($a['q'] ?? '');
                $out = [];
                foreach ($makers as $m) {
                    $p = new Pricer($m);
                    $listed = Listing::where('maker_id', $m->id)->pluck('price', 'code');
                    foreach ($m->currentItems() as $i) {
                        if (count($out) >= $lim) {
                            break;
                        }
                        if ($q !== '' && mb_stripos($i->code, $q) === false && mb_stripos((string) $i->name, $q) === false) {
                            continue;
                        }
                        $out[] = ['maker' => $m->code, 'code' => $i->code, 'name' => $i->name, 'list_price' => $i->list_price, 'rate_class' => $i->rate_class,
                            'cost' => $i->cost, 'formula_price' => $i->cost !== null ? $p->price($i->cost) : null, 'current_price' => $listed[$i->alias ?: $i->code] ?? null];
                    }
                }
                return [array_slice($out, 0, $lim), count($out).'件'];
            case 'price_check':
                $m = self::maker($a);
                $code = (string) $a['code'];
                $i = self::item($m, $code);
                $l = Listing::where('maker_id', $m->id)->where('code', ($i && $i->alias) ? $i->alias : $code)->first();   // 照合用の型式があればその掲載
                $p = new Pricer($m);
                $r = ['maker' => $m->name, 'code' => $code, 'formula' => $m->formulaText(), 'in_price_list' => (bool) $i];
                if ($i) {
                    $r += ['name' => $i->name, 'list_price' => $i->list_price, 'rate_class' => $i->rate_class, 'rate' => $i->rate, 'cost' => $i->cost];
                    if ($i->cost !== null) {
                        $f = $p->price($i->cost);
                        $r += ['formula_price' => $f, 'formula_hide_list' => $p->hideList($f, $i->list_price), 'min_price' => $p->minPrice($i->cost),
                            'note' => 'min_price は利益率の下限 '.($m->min_margin * 100).'%・送料 '.$m->ship_cost.'円で出した売価の下限'];
                    }
                }
                if ($l) {
                    $r['listing'] = ['price' => $l->price, 'price_incl' => $l->price !== null ? (int) round($l->price * 1.1) : null, 'list_price_shown' => $l->list_price_shown,
                        'benchmark_price_incl' => $l->benchmark_price, 'locked' => $l->locked, 'lock_note' => $l->lock_note, 'url' => $l->url,
                        'margin' => ($i && $i->cost !== null && $l->price) ? round($p->margin($l->price, $i->cost), 4) : null];
                }
                $r['proposals'] = Proposal::where('maker_id', $m->id)->where('code', $code)->latest('id')->limit(10)
                    ->get(['id', 'kind', 'status', 'proposed_price', 'reason', 'created_by'])->toArray();
                return [$r, $m->code.'-'.$code];
            case 'list_proposals':
                $q = Proposal::with('maker')->where('status', $a['status'] ?? 'draft');
                if (! empty($a['kind'])) {
                    $q->where('kind', $a['kind']);
                }
                if (! empty($a['maker'])) {
                    $q->where('maker_id', self::maker($a)->id);
                }
                $rows = $q->orderBy('id')->limit(min(500, max(1, (int) ($a['limit'] ?? 50))))->get()->map(fn (Proposal $p) => [
                    'id' => $p->id, 'maker' => $p->maker?->code, 'code' => $p->code, 'name' => $p->name, 'kind' => Proposal::KINDS[$p->kind] ?? $p->kind,
                    'status' => Proposal::STATUSES[$p->status] ?? $p->status, 'current_price' => $p->current_price, 'proposed_price' => $p->proposed_price,
                    'list_price' => $p->list_price, 'hide_list' => $p->hide_list, 'reason' => $p->reason, 'created_by' => $p->created_by])->all();
                return [$rows, count($rows).'件'];
            case 'propose_price':
                $m = self::maker($a);
                $code = (string) $a['code'];
                $price = (int) ($a['price'] ?? 0);
                $reason = trim((string) ($a['reason'] ?? ''));
                if ($price <= 0 || $reason === '') {
                    throw new RuntimeException('売価（税抜）と理由が要ります');
                }
                $i = self::item($m, $code);
                $l = Listing::where('maker_id', $m->id)->where('code', $code)->first();
                if (! $i && ! $l) {
                    throw new RuntimeException('価格表にも掲載にも無い品番です: '.$code);
                }
                $p = new Pricer($m);
                if ($i && $i->cost !== null && $price < $p->minPrice($i->cost)) {
                    throw new RuntimeException('利益率の下限を下回ります（下限の売価 '.$p->minPrice($i->cost).'円・仕切 '.$i->cost.'円）');
                }
                $pr = Proposal::create(['maker_id' => $m->id, 'code' => $code, 'name' => $i?->name ?? $l?->name, 'listing_id' => $l?->id, 'price_list_item_id' => $i?->id,
                    'kind' => 'ai', 'current_price' => $l?->price, 'proposed_price' => $price, 'cost' => $i?->cost, 'list_price' => $i?->list_price,
                    'hide_list' => $p->hideList($price, $i?->list_price), 'reason' => $reason, 'status' => 'draft', 'created_by' => 'AI（'.$client.'）']);
                return [['proposal_id' => $pr->id, 'status' => '下書き', 'url' => rtrim(config('app.url'), '/').'/admin/proposals',
                    'note' => '人が承認するまで、売価は変わりません。'], '#'.$pr->id.' '.$m->code.'-'.$code.' '.$price];
        }
        throw new RuntimeException('その道具はありません: '.$name);
    }
}
