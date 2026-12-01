<?php

namespace App\Filament\Resources\Proposals\Pages;

use App\Filament\Resources\Proposals\ProposalResource;
use App\Models\Proposal;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

class ListProposals extends ListRecords
{
    protected static string $resource = ProposalResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // 承認した案を CSV（Excel で開ける UTF-8 BOM 付き）で書き出し、「書き出し済み」にする
            Action::make('export')->label('承認した案を CSV で書き出す')->icon('heroicon-o-arrow-down-tray')
                ->visible(fn () => Proposal::where('status', 'approved')->exists())
                ->action(function () {
                    $rows = Proposal::with('maker', 'listing')->where('status', 'approved')->orderBy('maker_id')->orderBy('code')->get();
                    $ids = $rows->pluck('id')->all();
                    $csv = "\xEF\xBB\xBF".implode(',', ['メーカー', '記号', '品番', '品名', '案', '商品番号', 'いまの売価', '新しい売価（税抜）', '定価', '定価を出さない', '仕切', '理由', '承認した人', '承認した日'])."\r\n";
                    $q = fn ($v) => '"'.str_replace('"', '""', preg_replace('/^([=+\-@])/', "'$1", (string) $v)).'"';
                    foreach ($rows as $p) {
                        $csv .= implode(',', array_map($q, [$p->maker?->name, $p->maker?->code, $p->code, $p->name, Proposal::KINDS[$p->kind] ?? $p->kind,
                            $p->listing?->store_ref, $p->current_price, $p->proposed_price, $p->list_price, $p->hide_list ? '出さない' : '',
                            $p->cost, $p->reason, $p->decided_by, $p->decided_at?->format('Y-m-d H:i')]))."\r\n";
                    }
                    Proposal::whereIn('id', $ids)->update(['status' => 'exported', 'exported_at' => now()]);
                    return response()->streamDownload(fn () => print ($csv), 'kpricebook-'.now()->format('Ymd-Hi').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
                }),
        ];
    }
}
