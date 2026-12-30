<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\Maker;
use App\Models\Proposal;
use Illuminate\Support\Facades\DB;

/**
 * 点検（2026-12-01）。メーカーのいまの価格表と、自社の掲載を突き合わせて、値付けの案（下書き）を作る。
 *   new          価格表にあって掲載していない（定価が min_list 以上。取り下げると決めて反映した品番は除く）
 *   reprice      売価が式より tolerance 以上安い（flag_above のメーカーは高い方も。固定した商品は除く）
 *   hide_list    定価を出しているのに、売価（税込）が定価以上
 *   discontinued 掲載しているのに、いまの価格表に無い
 *   duplicate    同じ品番の商品が通販サイトに2つ以上載っている（値段が違えば片方は古い）
 *   benchmark    他店の相場より高く、利益率の下限を守ったまま相場の1円下にできる
 * やり直すたびに、そのメーカーの点検の下書きは作り直す（承認・見送りにしたものは残す）。
 * 同じ案は、見送りにしたもの・承認したもの・書き出したものは出さない。ただし書き出したあとに掲載を読み直しても
 * まだ直っていないものは、反映し忘れなので、もう一度出す。
 */
class Checker
{
    public const BY = '点検';

    public static function run(Maker $maker, int $minList = 0): array
    {
        $pl = $maker->currentList();
        if (! $pl) {
            return ['error' => '価格表がありません'];
        }
        $minList = max($minList, (int) $maker->min_list);
        $p = new Pricer($maker);
        $items = $maker->currentItems();   // 価格表が複数あれば合わせる（同じ品番は新しい価格表の行）
        $index = $maker->listingIndex();   // 掲載とつなぐときは、照合用の型式があればそれで・無ければ品番で引く
        $listings = Listing::where('maker_id', $maker->id)->get()->keyBy('code');
        $rejected = $waiting = $exported = [];
        foreach (Proposal::where('maker_id', $maker->id)->whereIn('status', ['approved', 'rejected', 'exported'])->orderBy('id')
            ->get(['code', 'kind', 'status', 'proposed_price', 'exported_at']) as $x) {
            $key = $x->code.'|'.$x->kind.'|'.$x->proposed_price;
            match ($x->status) {
                'rejected' => $rejected[$key] = true,
                'approved' => $waiting[$x->code.'|'.$x->kind] = true,   // 値段を直して承認したものも、書き出すまでは同じ品番の案を出さない
                'exported' => $exported[$key] = $x->exported_at,
            };
        }
        $out = [];
        $add = function (array $r) use (&$out, $rejected, $waiting, $exported, $listings, $maker) {
            $key = $r['code'].'|'.$r['kind'].'|'.($r['proposed_price'] ?? '');
            if (isset($rejected[$key]) || isset($waiting[$r['code'].'|'.$r['kind']])) {
                return;   // 同じ案を見送りにしてある・承認して書き出しを待っている
            }
            if (array_key_exists($key, $exported)) {
                $seen = ($listings[$r['code']] ?? null)?->synced_at;
                if (! $seen || ! $exported[$key] || $seen->lte($exported[$key])) {
                    return;   // 書き出したあと、まだ掲載を読み直していない
                }
                $r['reason'] = '【反映し忘れの疑い】'.$exported[$key]->format('Y-m-d').' に書き出したが、そのあと読み直した掲載でも直っていない。'.$r['reason'];
            }
            $out[] = $r + ['maker_id' => $maker->id, 'status' => 'draft', 'created_by' => self::BY, 'created_at' => now(), 'updated_at' => now()];
        };
        // 取り下げると決めて反映した品番（価格表に無い・重複を書き出し済み）は、価格表に残っていても「載せる」に出さない
        // （2026-12-01 RG-1 を公式で廃番として取り下げたのに、2025年11月の価格表に残っていて「未掲載」に出ていた）
        $retired = Proposal::where('maker_id', $maker->id)->whereIn('kind', ['discontinued', 'duplicate'])
            ->whereIn('status', ['approved', 'exported'])->pluck('code')->flip()->all();
        foreach ($items as $code => $i) {
            $listedAs = isset($listings[$code]) || ($i->alias && isset($listings[$i->alias]));
            if ($listedAs || isset($retired[$code]) || ($i->alias && isset($retired[$i->alias])) || $i->cost === null || ($i->list_price ?? 0) < $minList) {
                continue;
            }
            $price = $p->price($i->cost);
            $add(['code' => $code, 'name' => $i->name, 'price_list_item_id' => $i->id, 'kind' => 'new', 'proposed_price' => $price,
                'cost' => $i->cost, 'list_price' => $i->list_price, 'hide_list' => $p->hideList($price, $i->list_price),
                'reason' => '価格表にあって掲載していない。'.$maker->formulaText()]);
        }
        foreach ($listings as $code => $l) {
            if ($l->dup_refs) {
                $add(['code' => $code, 'name' => $l->name, 'listing_id' => $l->id, 'kind' => 'duplicate', 'current_price' => $l->price,
                    'reason' => '同じ品番の商品が通販サイトにほかにもある（商品番号 '.$l->store_ref.':'.$l->price.' のほかに '.$l->dup_refs.'＝商品番号:売価）。片方を取り下げる']);
            }
            $i = $index[$code] ?? null;
            if (! $i) {
                $add(['code' => $code, 'name' => $l->name, 'listing_id' => $l->id, 'kind' => 'discontinued', 'current_price' => $l->price,
                    'reason' => 'いまの価格表（'.$maker->priceLists()->pluck('title')->implode('・').'）のどれにも品番が無い。廃番か品番の変更を確かめる']);
                continue;
            }
            if ($i->cost === null || $l->price === null) {
                continue;
            }
            $f = $p->price($i->cost);
            $base = ['code' => $code, 'name' => $l->name, 'listing_id' => $l->id, 'price_list_item_id' => $i->id,
                'current_price' => $l->price, 'cost' => $i->cost, 'list_price' => $i->list_price];
            $gap = ($l->price - $f) / max(1, $f);
            // 式の1.5倍以上で、しかも定価も超えている売価は、メーカーの設定にかかわらず知らせる（移したときの古い値段・別の品の値段の疑い）
            $far = $gap >= 0.5 && $l->price > (int) $i->list_price;
            if (! $l->locked && ($gap < -(float) $maker->tolerance || ($maker->flag_above && $gap > (float) $maker->tolerance) || $far)) {
                $add($base + ['kind' => 'reprice', 'proposed_price' => $f, 'hide_list' => $p->hideList($f, $i->list_price),
                    'reason' => ($far ? '売価が式の'.number_format($l->price / $f, 1).'倍で定価も超えている（古い値段か別の品の値段の疑い）。' : '')
                        .sprintf('売価 %s円 が式の %s円 から %+.1f%% ずれている（定価 %s円・仕切 %s円）', number_format($l->price), number_format($f),
                        ($l->price - $f) / $f * 100, number_format((int) $i->list_price), number_format($i->cost))]);
            }
            if ($l->list_price_shown && $p->hideList($l->price, $i->list_price)) {
                $add($base + ['kind' => 'hide_list', 'proposed_price' => $l->price, 'hide_list' => true,
                    'reason' => '売価（税込）'.number_format((int) round($l->price * 1.1)).'円 が定価 '.number_format((int) $i->list_price).'円 以上なのに定価を出している']);
            }
            if ($l->benchmark_price && $l->price * 1.1 > $l->benchmark_price) {
                $target = (int) floor(($l->benchmark_price - 1) / 1.1);
                $min = $p->minPrice($i->cost);
                if ($target >= $min && $target < $l->price) {
                    $add($base + ['kind' => 'benchmark', 'proposed_price' => $target, 'hide_list' => $p->hideList($target, $i->list_price),
                        'reason' => sprintf('他店の相場 %s円（税込）より高い。相場の1円下にしても利益率 %.1f%%（下限 %.0f%%）', number_format($l->benchmark_price),
                            $p->margin($target, $i->cost) * 100, $maker->min_margin * 100)]);
                }
            }
        }
        DB::transaction(function () use ($maker, $out) {
            Proposal::where('maker_id', $maker->id)->where('status', 'draft')->where('created_by', self::BY)->delete();
            foreach (array_chunk($out, 300) as $chunk) {
                Proposal::insert(array_map(fn ($r) => array_merge(['listing_id' => null, 'price_list_item_id' => null, 'current_price' => null,
                    'proposed_price' => null, 'cost' => null, 'list_price' => null, 'hide_list' => false, 'name' => null], $r), $chunk));
            }
        });
        $count = [];
        foreach ($out as $r) {
            $count[$r['kind']] = ($count[$r['kind']] ?? 0) + 1;
        }
        return ['price_lists' => $maker->priceLists()->count(), 'min_list' => $minList, 'items' => count($items), 'listings' => $listings->count(), 'proposals' => $count];
    }
}
