<?php

namespace App\Console\Commands;

use App\Models\Maker;
use App\Services\Checker;
use Illuminate\Console\Command;

/** 点検して値付けの案（下書き）を作る（2026-12-01） */
class RunCheck extends Command
{
    protected $signature = 'kpricebook:check {maker? : メーカーの記号（省略ですべて）} {--min-list=0 : 未掲載の品は定価がこれ以上のものだけ}';

    protected $description = 'いまの価格表と掲載を突き合わせて、値付けの案を作る';

    public function handle(): int
    {
        $q = Maker::query();
        if ($this->argument('maker')) {
            $q->where('code', $this->argument('maker'));
        }
        foreach ($q->get() as $m) {
            $this->line($m->name.': '.json_encode(Checker::run($m, (int) $this->option('min-list')), JSON_UNESCAPED_UNICODE));
        }
        return self::SUCCESS;
    }
}
