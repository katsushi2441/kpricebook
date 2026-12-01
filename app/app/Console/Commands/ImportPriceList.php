<?php

namespace App\Console\Commands;

use App\Models\Maker;
use App\Services\PriceListImporter;
use Illuminate\Console\Command;

/** 価格表（Excel・CSV）を取り込む。管理画面の「価格表を取り込む」と同じ処理（2026-12-01） */
class ImportPriceList extends Command
{
    protected $signature = 'kpricebook:import {maker : メーカーの記号（SWA など）} {file : .xlsx か .csv}
        {--sheet= : シートの名前か番号（既定 1枚目）} {--title= : 価格表の名前} {--date= : 適用日（YYYY-MM-DD）}
        {--code= : 品番の列の見出し} {--name= : 品名の列の見出し} {--list= : 定価の列の見出し} {--class= : 区分の列の見出し} {--rate= : 掛け率の列の見出し}';

    protected $description = '価格表を取り込む（見出しの行と列は自動で見つける）';

    public function handle(): int
    {
        $m = Maker::where('code', $this->argument('maker'))->firstOrFail();
        $cols = array_filter(['code' => $this->option('code'), 'name' => $this->option('name'), 'list' => $this->option('list'),
            'class' => $this->option('class'), 'rate' => $this->option('rate')]);
        $pl = PriceListImporter::import($m, $this->argument('file'), ['sheet' => $this->option('sheet'), 'columns' => $cols,
            'title' => $this->option('title'), 'effective_on' => $this->option('date'), 'orig_name' => basename($this->argument('file'))]);
        $this->info("取り込んだ: #{$pl->id} {$pl->title} {$pl->item_count}行 / {$pl->note}");
        return self::SUCCESS;
    }
}
