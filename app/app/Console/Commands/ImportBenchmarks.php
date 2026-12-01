<?php

namespace App\Console\Commands;

use App\Models\Listing;
use Illuminate\Console\Command;

/** 他店の相場（税込）を CSV で入れる。列: 商品番号（store_ref）か「記号-品番」, 相場, メモ（2026-12-01） */
class ImportBenchmarks extends Command
{
    protected $signature = 'kpricebook:benchmarks {file : CSV（見出しなし。1列目 商品番号 or 記号-品番、2列目 相場（税込）、3列目 メモ）}';

    protected $description = '他店の相場を掲載に入れる';

    public function handle(): int
    {
        $fh = fopen($this->argument('file'), 'r');
        $n = 0;
        while (($r = fgetcsv($fh, null, ',', '"', '')) !== false) {
            [$key, $price] = [trim((string) ($r[0] ?? '')), (int) ($r[1] ?? 0)];
            if ($key === '' || $price <= 0) {
                continue;
            }
            $q = Listing::where('store_ref', $key);
            if (str_contains($key, '-') && ! ctype_digit($key)) {
                [$mk, $code] = explode('-', $key, 2);
                $q = Listing::where('code', $code)->whereHas('maker', fn ($m) => $m->where('code', $mk));
            }
            $n += $q->update(['benchmark_price' => $price, 'benchmark_note' => mb_substr((string) ($r[2] ?? ''), 0, 250) ?: null]);
        }
        $this->info("相場を入れた掲載: {$n}");
        return self::SUCCESS;
    }
}
