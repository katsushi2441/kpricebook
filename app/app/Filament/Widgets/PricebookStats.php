<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Proposals\ProposalResource;
use App\Models\Listing;
use App\Models\Maker;
use App\Models\Proposal;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** ダッシュボードの数字: メーカー・価格表の行・掲載・承認を待つ案（案の種類ごと）（2026-12-01） */
class PricebookStats extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        // 価格表が複数あるメーカーは合わせて数える（同じ品番は1つ。点検と同じ数え方）
        $items = Maker::all()->sum(fn ($m) => count($m->currentItems()));
        $lists = \App\Models\PriceList::count();
        $stats = [
            Stat::make('メーカー', number_format(Maker::count())),
            Stat::make('価格表の品番', number_format($items))->description('価格表 '.$lists.'つを合わせた数（同じ品番は1つ）'),
            Stat::make('掲載している商品', number_format(Listing::count())),
        ];
        $drafts = Proposal::where('status', 'draft')->selectRaw('kind, count(*) n')->groupBy('kind')->pluck('n', 'kind');
        foreach (Proposal::KINDS as $k => $label) {
            if ($n = (int) ($drafts[$k] ?? 0)) {
                $stats[] = Stat::make('承認を待つ案: '.$label, number_format($n))->color('warning')
                    ->url(ProposalResource::getUrl('index', ['filters' => ['kind' => ['value' => $k], 'status' => ['value' => 'draft']]]));
            }
        }
        $stats[] = Stat::make('承認して書き出していない案', number_format(Proposal::where('status', 'approved')->count()))->color('success');
        return $stats;
    }
}
