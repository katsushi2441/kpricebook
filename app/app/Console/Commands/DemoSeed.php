<?php

namespace App\Console\Commands;

use App\Mcp\Server;
use App\Models\Listing;
use App\Models\Maker;
use App\Models\McpLog;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Proposal;
use App\Models\RateClass;
use App\Models\User;
use App\Services\Checker;
use App\Services\PriceListImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/**
 * 見本のデータを入れる（2026-12-01）。メーカー・価格表・掲載はすべて架空のもの。
 * 売価の式・掛け率・送料は、見本のために作った数字（どこかの会社の実際の値付けではない）。
 *   メーカー3社: （架空）くらげ工機 KRG・（架空）しおさい化学 SIO・（架空）あおぞら梱包 AOZ
 *   掲載: 架空の通販サイト「くらげストア」の商品（通販サイトのデータベースは要らない。掲載を直接入れる）
 * 入れたあと点検を流し、値付けの案（下書き）を作る。案の一部は承認・見送りにし、AI（見本）の操作も1回分残す。
 * 買った方が試すときにも、公開デモ（毎時 --fresh で元に戻す）にも使う。
 *   php artisan kpricebook:demo-seed          … 見本のメーカーを足す（同じ記号のメーカーがあれば何もしない）
 *   php artisan kpricebook:demo-seed --fresh  … メーカー・価格表・掲載・案・AIの操作記録をすべて消してから入れ直す（デモの初期化）
 */
class DemoSeed extends Command
{
    protected $signature = 'kpricebook:demo-seed {--fresh : メーカー・価格表・掲載・案・記録をすべて消してから入れ直す}';

    protected $description = '架空のメーカー・価格表・掲載を入れ、点検して値付けの案の見本を作る';

    private const STORE = 'https://example.com/kurage-store/item/';

    public function handle(): int
    {
        if ($this->option('fresh')) {
            McpLog::query()->delete();
            Proposal::query()->delete();
            Listing::query()->delete();
            PriceListItem::query()->delete();
            PriceList::query()->delete();
            RateClass::query()->delete();
            Maker::query()->delete();
            Storage::disk('local')->deleteDirectory('imports');   // 取り込みの途中で残ったファイル
        } elseif (Maker::whereIn('code', ['KRG', 'SIO', 'AOZ'])->exists()) {
            $this->warn('見本のメーカーはもう入っています（入れ直すときは --fresh）');
            $this->demoUser();
            return self::SUCCESS;
        }
        mt_srand(20261201);
        $ref = 1000;
        $krg = $this->kurageKoki($ref);
        $sio = $this->shiosai($ref);
        $aoz = $this->aozora($ref);
        $res = [];
        foreach ([$krg, $sio, $aoz] as $m) {
            $res[$m->code] = Checker::run($m)['proposals'] ?? [];
        }
        $this->decideSome();
        $this->sampleAi();
        $this->demoUser();
        $this->line(json_encode(['makers' => Maker::count(), 'items' => PriceListItem::count(), 'listings' => Listing::count(),
            'proposals' => Proposal::count(), 'check' => $res], JSON_UNESCAPED_UNICODE));
        return self::SUCCESS;
    }

    /** （架空）くらげ工機: 区分 A・B・C の掛け率。4月の価格表と、10月の改定（値上げと新しい品）の2つ */
    private function kurageKoki(int &$ref): Maker
    {
        $m = Maker::create(['name' => '（架空）くらげ工機', 'code' => 'KRG', 'list_tax' => 'excl', 'mult' => 1.2, 'add_amount' => 700, 'rounding' => 'round',
            'hide_list_when_over' => true, 'ship_cost' => 800, 'min_margin' => 0.08, 'tolerance' => 0.02, 'flag_above' => false, 'min_list' => 1000,
            'note' => '見本のメーカーです。式・掛け率・送料は見本のための数字です。']);
        foreach ([['A', 0.62, '電動工具'], ['B', 0.68, '手工具・測定'], ['C', 0.75, '消耗品']] as [$c, $r, $n]) {
            RateClass::create(['maker_id' => $m->id, 'code' => $c, 'rate' => $r, 'note' => $n]);
        }
        $items = [
            ['1001', 'インパクトドライバー 18V 本体のみ', 'A', 28000], ['1002', 'インパクトドライバー 18V セット', 'A', 52000],
            ['1003', '振動ドリル 14.4V', 'A', 24500], ['1004', 'ディスクグラインダー 100mm', 'A', 13800],
            ['1005', '丸のこ 165mm', 'A', 31000], ['1006', 'ジグソー 速度調整付き', 'A', 19800],
            ['1007', '充電器 18V 急速', 'A', 9800], ['1008', 'バッテリー 18V 5.0Ah', 'A', 21000],
            ['1009', 'LEDライト 18V', 'A', 7600], ['1010', 'ブロワー 18V', 'A', 16400],
            ['2001', 'モンキーレンチ 250mm', 'B', 3400], ['2002', 'ラチェットレンチ 3/8', 'B', 5200],
            ['2003', 'トルクレンチ 1/2 200N・m', 'B', 18600], ['2004', 'ドライバーセット 8本組', 'B', 4200],
            ['2005', 'ペンチ 200mm', 'B', 2600], ['2006', 'ニッパー 150mm', 'B', 2400],
            ['2007', '六角レンチセット 9本組', 'B', 2900], ['2008', 'デジタルノギス 150mm', 'B', 8800],
            ['2009', 'レーザー距離計 50m', 'B', 15800], ['2010', '水平器 450mm マグネット付き', 'B', 4600],
            ['2011', 'コンベックス 5.5m', 'B', 1900], ['2012', 'スコヤ 300mm', 'B', 3300],
            ['3001', '切断砥石 105mm 10枚', 'C', 2300], ['3002', 'ドリル刃セット 13本組', 'C', 4900],
            ['3003', 'ドライバービット 2本組', 'C', 900], ['3004', 'ダイヤモンドカッター 105mm', 'C', 5600],
            ['3005', '丸のこ刃 165mm 52P', 'C', 4400], ['3006', 'ジグソー刃 木工用 5枚', 'C', 1300],
            ['3007', '研磨ディスク #80 10枚', 'C', 1800], ['3008', 'ホールソー 32mm', 'C', 3100],
        ];
        // 4月の価格表（取り込み済みの古い版）
        $april = $this->insertList($m, '2026年4月 価格表（見本）', '2026-04-01', $items);
        // 10月の改定: 電動工具と消耗品の一部が値上げ・新しい品が3つ。CSV を作って取り込む（取り込みの見本）
        $up = [];
        foreach ($items as $i => [$code, $name, $cls, $list]) {
            if (in_array($i % 4, [0, 1], true)) {
                $up[] = [$code, $name, $cls, (int) (round($list * 1.06 / 100) * 100)];
            }
        }
        $up[] = ['1011', 'マルチツール 18V', 'A', 23800];
        $up[] = ['1012', 'インパクトレンチ 18V', 'A', 38500];
        $up[] = ['2013', 'デジタル角度計', 'B', 6200];
        $this->importCsv($m, '2026年10月 改定価格表（見本）', '2026-10-01', $up);
        $cur = $m->currentItems();
        $old = PriceListItem::where('price_list_id', $april->id)->get()->keyBy('code');
        $p = new \App\Services\Pricer($m);
        foreach ($items as $i => [$code]) {
            $it = $cur[$code];
            $f = $p->price($it->cost);
            $l = ['code' => $code, 'name' => $it->name, 'price' => $f, 'list_price_shown' => null];
            if ($i % 4 === 0) {
                $l['price'] = $p->price($old[$code]->cost);           // 4月の仕切のまま（値上げを反映していない → 式より安い）
            } elseif ($i % 7 === 3) {
                $l['list_price_shown'] = $it->list_price;              // 定価を出している（売価が定価以上なら「定価を出さない」の案）
            } elseif ($i % 9 === 2) {
                $l['benchmark_price'] = (int) round($f * 1.1 * 0.93); // 他店の相場が7%安い
                $l['benchmark_note'] = '見本: 他店の相場（税込）';
            }
            if (in_array($code, ['1003', '1004', '1005', '1007', '2002', '2008', '3005'], true)) {
                continue;   // まだ載せていない品（「未掲載の品を載せる」の案）
            }
            $this->listing($m, $l, $ref);
        }
        // 他店の相場（税込）。高い品は相場の1円下まで下げられる（案が出る）。安い消耗品は下げると利益率の下限を割る（案は出ない）
        foreach (['1002' => 0.95, '1008' => 0.96, '1006' => 0.97] as $code => $k) {
            Listing::where('maker_id', $m->id)->where('code', $code)->get()->each(fn ($l) => $l->update(['benchmark_price' => (int) round($l->price * 1.1 * $k), 'benchmark_note' => '見本: 他店の相場（税込）']));
        }
        // 他店に合わせて下げ、固定した品（点検で式に戻さない）
        Listing::where('maker_id', $m->id)->where('code', '2009')->update(['price' => 14200, 'locked' => true, 'lock_note' => '見本: 他店に合わせて下げた（式に戻さない）', 'benchmark_price' => 15800]);
        // 価格表に無い品（廃番の疑い）と、同じ品番が2つ載っている品
        $this->listing($m, ['code' => '0907', 'name' => '旧型 インパクトドライバー 14.4V', 'price' => 21800], $ref);
        Listing::where('maker_id', $m->id)->where('code', '2004')->update(['dup_refs' => ($ref + 1).':5900']);
        $ref++;
        return $m;
    }

    /** （架空）しおさい化学: 価格表の定価が税込・掛け率は一律。式より高い売価も知らせる */
    private function shiosai(int &$ref): Maker
    {
        $m = Maker::create(['name' => '（架空）しおさい化学', 'code' => 'SIO', 'list_tax' => 'incl', 'default_rate' => 0.7, 'mult' => 1.15, 'add_amount' => 500,
            'rounding' => 'floor', 'hide_list_when_over' => true, 'ship_cost' => 600, 'min_margin' => 0.1, 'tolerance' => 0.03, 'flag_above' => true, 'min_list' => 0,
            'note' => '見本のメーカーです。価格表の定価は税込。']);
        $items = [];
        $names = ['パーツクリーナー 840ml', '浸透潤滑剤 420ml', 'シリコンスプレー 420ml', '防錆剤 420ml', 'チェーンルブ 180ml', 'ハンドクリーナー 2.5kg',
            'マルチクリーナー 4L', '油汚れ用洗剤 18L', '接着剤 速乾 50g', 'エポキシ接着剤 2液 100g', 'ねじゆるみ止め 50ml', 'シール剤 白 330ml',
            '補修用パテ 1kg', 'さび止め塗料 赤 0.7L', '耐熱塗料 黒 300ml', '吸着マット 100枚'];
        foreach ($names as $k => $n) {
            $items[] = [sprintf('%03d', 101 + $k), $n, null, [880, 1078, 1078, 1210, 1320, 3080, 4180, 14850, 990, 2970, 2640, 1540, 2860, 2420, 1980, 6380][$k]];
        }
        $this->insertList($m, '2026年7月 価格表（見本・税込）', '2026-07-01', $items);
        $cur = $m->currentItems();
        $p = new \App\Services\Pricer($m);
        foreach ($items as $i => [$code]) {
            $it = $cur[$code];
            $f = $p->price($it->cost);
            $l = ['code' => $code, 'name' => $it->name, 'price' => $f, 'list_price_shown' => $i % 3 === 0 ? $it->list_price : null];
            if ($i === 6) {
                $l['price'] = (int) round($f * 1.12);   // 式より高い（このメーカーは高い方も知らせる）
            } elseif ($i === 9) {
                $l['price'] = (int) round($f * 0.9);    // 式より安い
            } elseif ($i === 12) {
                $l['benchmark_price'] = (int) round($f * 1.1 * 0.96);
                $l['benchmark_note'] = '見本: 他店の相場（税込）';
            }
            if (in_array($i, [14, 15], true)) {
                continue;
            }
            $this->listing($m, $l, $ref);
        }
        return $m;
    }

    /** （架空）あおぞら梱包: 区分 P・Q。価格表の品番と通販サイトの型番が違う品は「照合用型式」でつなぐ */
    private function aozora(int &$ref): Maker
    {
        $m = Maker::create(['name' => '（架空）あおぞら梱包', 'code' => 'AOZ', 'list_tax' => 'excl', 'mult' => 1.3, 'add_amount' => 300, 'rounding' => 'ceil',
            'hide_list_when_over' => true, 'ship_cost' => 1000, 'min_margin' => 0.07, 'tolerance' => 0.02, 'flag_above' => false, 'min_list' => 2000,
            'note' => '見本のメーカーです。重い品が多いので送料を高めにしています。']);
        RateClass::create(['maker_id' => $m->id, 'code' => 'P', 'rate' => 0.55, 'note' => '紙製品']);
        RateClass::create(['maker_id' => $m->id, 'code' => 'Q', 'rate' => 0.6, 'note' => 'フィルム・テープ']);
        $items = [
            ['AZ-0001', '段ボール 60サイズ 50枚', 'P', 4200, 'B60-50'], ['AZ-0002', '段ボール 100サイズ 20枚', 'P', 3800, 'B100-20'],
            ['AZ-0003', '段ボール 140サイズ 10枚', 'P', 3600, 'B140-10'], ['AZ-0004', '緩衝材 紙 ロール', 'P', 5400, null],
            ['AZ-0005', 'クラフト紙 ロール 900mm', 'P', 6800, null], ['AZ-0101', 'ストレッチフィルム 500mm 6巻', 'Q', 9800, 'SF500-6'],
            ['AZ-0102', 'エアキャップ ロール 1200mm', 'Q', 4800, null], ['AZ-0103', 'OPPテープ 48mm 50巻', 'Q', 7200, 'OPP48-50'],
            ['AZ-0104', 'クラフトテープ 50mm 50巻', 'Q', 8600, null], ['AZ-0105', 'PPバンド 15mm 1巻', 'Q', 2400, null],
            ['AZ-0106', '養生テープ 50mm 30巻', 'Q', 6900, null], ['AZ-0107', 'ポリ袋 透明 90L 100枚', 'Q', 3200, null],
        ];
        $pl = PriceList::create(['maker_id' => $m->id, 'title' => '2026年9月 価格表（見本・照合用型式つき）', 'effective_on' => '2026-09-01',
            'source_name' => 'aozora_2026-09_sample.xlsx', 'item_count' => count($items), 'note' => '見本の価格表です']);
        $p = new \App\Services\Pricer($m);
        foreach ($items as [$code, $name, $cls, $list, $alias]) {
            PriceListItem::create(['price_list_id' => $pl->id, 'maker_id' => $m->id, 'code' => $code, 'name' => $name, 'alias' => $alias,
                'list_price' => $list, 'rate_class' => $cls, 'rate' => $p->rateFor($cls), 'cost' => $p->cost($list, $cls)]);
        }
        $cur = $m->currentItems();
        foreach ($items as $i => [$code, , , , $alias]) {
            $it = $cur[$code];
            $f = $p->price($it->cost);
            $l = ['code' => $alias ?: $code, 'name' => $it->name, 'price' => $f];
            if ($i === 5) {
                $l['price'] = $f - 900;   // 式より安い
            } elseif ($i === 7) {
                $l['benchmark_price'] = (int) round($f * 1.1 * 0.9);   // 相場は安いが、下げると利益率の下限を割る → 案は出ない
                $l['benchmark_note'] = '見本: 他店の相場（税込）';
            } elseif ($i === 1) {
                $l['benchmark_price'] = (int) round($f * 1.1 * 0.97);
                $l['benchmark_note'] = '見本: 他店の相場（税込）';
            }
            if (in_array($i, [4, 10], true)) {
                continue;
            }
            $this->listing($m, $l, $ref);
        }
        return $m;
    }

    private function insertList(Maker $m, string $title, string $on, array $items): PriceList
    {
        $pl = PriceList::create(['maker_id' => $m->id, 'title' => $title, 'effective_on' => $on, 'source_name' => 'sample_'.strtolower($m->code).'_'.str_replace('-', '', $on).'.xlsx',
            'item_count' => count($items), 'note' => '見本の価格表です']);
        $p = new \App\Services\Pricer($m);
        foreach ($items as [$code, $name, $cls, $list]) {
            PriceListItem::create(['price_list_id' => $pl->id, 'maker_id' => $m->id, 'code' => $code, 'name' => $name, 'list_price' => $list,
                'rate_class' => $cls, 'rate' => $p->rateFor($cls), 'cost' => $p->cost($list, $cls)]);
        }
        return $pl;
    }

    /** CSV を作って、画面の「価格表を取り込む」と同じ処理で取り込む */
    private function importCsv(Maker $m, string $title, string $on, array $items): PriceList
    {
        $csv = "品番,品名,仕切区分,定価\n";
        foreach ($items as [$code, $name, $cls, $list]) {
            $csv .= implode(',', [$code, '"'.$name.'"', $cls, $list])."\n";
        }
        $path = tempnam(sys_get_temp_dir(), 'kpb').'.csv';
        file_put_contents($path, $csv);
        try {
            return PriceListImporter::import($m, $path, ['title' => $title, 'effective_on' => $on, 'orig_name' => 'sample_'.strtolower($m->code).'_'.str_replace('-', '', $on).'.csv']);
        } finally {
            @unlink($path);
        }
    }

    private function listing(Maker $m, array $l, int &$ref): void
    {
        $ref++;
        Listing::create($l + ['maker_id' => $m->id, 'store_ref' => (string) $ref, 'url' => self::STORE.$ref, 'source' => 'demo', 'synced_at' => now()]);
    }

    /** 案の一部を承認・見送りにする（画面で状態の違いが見えるように） */
    private function decideSome(): void
    {
        $by = 'demo@example.com';
        foreach (Proposal::where('kind', 'reprice')->orderBy('id')->limit(2)->get() as $p) {
            $p->forceFill(['status' => 'approved', 'decided_by' => $by, 'decided_at' => now()->subHours(2)])->save();
        }
        if ($p = Proposal::where('kind', 'new')->orderByDesc('id')->first()) {
            $p->forceFill(['status' => 'rejected', 'decided_by' => $by, 'decided_at' => now()->subHours(1)])->save();
        }
    }

    /** AI（見本）が MCP で調べて案を1つ出した記録（「AIの操作記録」と「AI の提案」の見本） */
    private function sampleAi(): void
    {
        $client = 'Claude（見本）';
        $call = fn (int $id, string $tool, array $args) => Server::handle(['jsonrpc' => '2.0', 'id' => $id, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $args]], $client);
        $call(1, 'list_makers', []);
        $call(2, 'list_proposals', ['kind' => 'benchmark']);
        $call(3, 'price_check', ['maker' => 'KRG', 'code' => '2010']);
        $m = Maker::where('code', 'KRG')->first();
        $i = $m?->itemIndex()['2010'] ?? null;
        if ($i) {
            $min = (new \App\Services\Pricer($m))->minPrice($i->cost);
            $l = Listing::where('maker_id', $m->id)->where('code', '2010')->first();
            $target = max($min, (int) round(($l?->price ?? $min) * 0.97));
            $call(4, 'propose_price', ['maker' => 'KRG', 'code' => '2010', 'price' => $target,
                'reason' => '見本: 同じ品の他店の値段（税込）がこの1か月で3%下がっている。利益率の下限は守れる']);
        }
    }

    private function demoUser(): void
    {
        $pw = (string) config('kpricebook.demo_password');
        if (! config('kpricebook.demo') || $pw === '') {
            return;
        }
        User::updateOrCreate(['email' => config('kpricebook.demo_email')], ['name' => 'デモ', 'password' => Hash::make($pw)]);
    }
}
