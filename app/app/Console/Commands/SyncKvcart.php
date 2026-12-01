<?php

namespace App\Console\Commands;

use App\Services\KvcartSync;
use Illuminate\Console\Command;

/** kvcart（通販システム）の掲載を読み込む（2026-12-01） */
class SyncKvcart extends Command
{
    protected $signature = 'kpricebook:sync-kvcart {--db= : kvcart の shop.sqlite（既定 KPRICEBOOK_KVCART_DB）}';

    protected $description = 'kvcart の表示中の商品を、メーカーの記号で掲載に取り込む（読むだけ）';

    public function handle(): int
    {
        foreach (KvcartSync::run($this->option('db')) as $maker => $r) {
            $this->line("{$maker}: 掲載 {$r['listings']}・消えた {$r['removed']}・同じ品番が2つ以上 {$r['duplicates']}");
        }
        return self::SUCCESS;
    }
}
