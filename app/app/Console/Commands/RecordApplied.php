<?php

namespace App\Console\Commands;

use App\Models\Listing;
use App\Models\Maker;
use App\Models\Proposal;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 通販サイトに反映した値付けの変更を、値付けの案に「書き出し済み」として記録する（2026-12-01）。
 * 点検の案を経ずに直した変更（取り下げ・公式サイトの定価での値付けなど）も、ここに残して、いつ・なぜその値段にしたかを kpricebook で追えるようにする。
 * 入力 JSON: [{"maker":"ABC","code":"221640","kind":"reprice|hide_list|discontinued|...","current_price":..,"proposed_price":..,
 *              "list_price":..,"cost":..,"hide_list":false,"store_ref":"12345","reason":"...","decided_by":"...","at":"2026-12-01T16:00:00+09:00"}]
 * 同じ品番・案・売価の記録が、承認済みか書き出し済みですでにあれば足さない（何度流しても二重にならない）。
 */
class RecordApplied extends Command
{
    protected $signature = 'kpricebook:record-applied {file : 反映した変更の JSON}';

    protected $description = '通販サイトに反映した値付けの変更を、書き出し済みの案として記録する';

    public function handle(): int
    {
        $rows = json_decode((string) file_get_contents($this->argument('file')), true);
        if (! is_array($rows)) {
            $this->error('JSON を読めません');
            return self::FAILURE;
        }
        $makers = Maker::pluck('id', 'code');
        $n = $dup = 0;
        DB::transaction(function () use ($rows, $makers, &$n, &$dup) {
            foreach ($rows as $r) {
                $mid = $makers[$r['maker']] ?? null;
                if (! $mid || empty($r['code']) || ! isset(Proposal::KINDS[$r['kind'] ?? ''])) {
                    continue;
                }
                $q = Proposal::where('maker_id', $mid)->where('code', $r['code'])->where('kind', $r['kind'])->whereIn('status', ['approved', 'exported']);
                isset($r['proposed_price']) ? $q->where('proposed_price', (int) $r['proposed_price']) : $q->whereNull('proposed_price');
                $exists = $q->exists();
                if ($exists) {
                    $dup++;
                    continue;
                }
                $l = Listing::where('maker_id', $mid)->where('code', $r['code'])->first();
                $at = $r['at'] ?? now();
                Proposal::create(['maker_id' => $mid, 'code' => $r['code'], 'name' => $r['name'] ?? $l?->name, 'listing_id' => $l?->id,
                    'kind' => $r['kind'], 'current_price' => $r['current_price'] ?? null, 'proposed_price' => $r['proposed_price'] ?? null,
                    'cost' => $r['cost'] ?? null, 'list_price' => $r['list_price'] ?? null, 'hide_list' => (bool) ($r['hide_list'] ?? false),
                    'reason' => $r['reason'] ?? null, 'status' => 'exported', 'created_by' => '反映の記録（'.($r['store_ref'] ?? '').'）',
                    'decided_by' => $r['decided_by'] ?? null, 'decided_at' => $at, 'exported_at' => $at]);
                $n++;
            }
        });
        $this->info("記録した {$n}・すでにあった {$dup}");
        return self::SUCCESS;
    }
}
