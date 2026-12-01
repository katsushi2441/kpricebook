<?php

namespace App\Console\Commands;

use App\Models\Listing;
use Illuminate\Console\Command;

/** 掲載を「固定」（売価を式に戻さない）にする。入力 JSON: [{"store_ref":"12345","note":"理由"}]（2026-12-01） */
class LockListings extends Command
{
    protected $signature = 'kpricebook:lock {file : 固定にする掲載の JSON}';

    protected $description = '他店に合わせた・別の式で付けたなどの掲載を、点検で式に戻さない「固定」にする';

    public function handle(): int
    {
        $n = 0;
        foreach ((array) json_decode((string) file_get_contents($this->argument('file')), true) as $r) {
            $n += Listing::where('store_ref', (string) $r['store_ref'])->update(['locked' => true, 'lock_note' => mb_substr((string) ($r['note'] ?? ''), 0, 250)]);
        }
        $this->info("固定にした {$n}");
        return self::SUCCESS;
    }
}
