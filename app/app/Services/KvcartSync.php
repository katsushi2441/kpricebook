<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\Maker;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

/**
 * 掲載の読み込み: kvcart（Kurage の通販システム）の SQLite を読むだけで開き、表示中の商品をメーカーごとに取り込む（2026-12-01）。
 * 型番（model_number）が「<メーカーの記号>-<品番>」の商品を、そのメーカーの掲載とする（例: ABC-12345 → 記号 ABC のメーカーの 12345）。
 * 記号が複数あるメーカー（例: AB・AB15・AB16・CD）は makers.prefixes に並べる。
 * 消えた商品の掲載は消す（kvcart から読んだものだけ）。
 */
class KvcartSync
{
    public static function run(?string $db = null, ?string $base = null): array
    {
        $db = $db ?: (string) config('kpricebook.kvcart_db');
        $base = rtrim($base ?: (string) config('kpricebook.kvcart_url'), '/');
        if ($db === '' || ! is_file($db)) {
            throw new RuntimeException('kvcart のデータベースが見つかりません（KPRICEBOOK_KVCART_DB）');
        }
        $flagKey = class_exists(\Pdo\Sqlite::class) ? \Pdo\Sqlite::ATTR_OPEN_FLAGS : PDO::SQLITE_ATTR_OPEN_FLAGS;
        $ro = class_exists(\Pdo\Sqlite::class) ? \Pdo\Sqlite::OPEN_READONLY : PDO::SQLITE_OPEN_READONLY;
        $pdo = new PDO('sqlite:'.$db, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, $flagKey => $ro]);
        $st = $pdo->prepare("SELECT id, name, model_number, price, list_price FROM products WHERE hidden = 0 AND model_number LIKE ? ORDER BY id");
        $res = [];
        foreach (Maker::whereNotNull('code')->get() as $m) {
            $seen = [];
            $dups = [];
            $n = 0;
            DB::beginTransaction();
            foreach ($m->prefixList() as $pre) {
            $st->execute([$pre.'-%']);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $code = $plain = substr((string) $r['model_number'], strlen($pre) + 1);
                if ($code === '') {
                    continue;
                }
                if (isset($seen[$code])) {   // 同じ品番の2つ目以降は、最初の掲載に「ほかの商品番号」として残す（黙って捨てない）
                    $dups[$code][] = $r['id'].':'.$r['price'];
                    // あわせて記号付きの型番（例: OYA16-S-5）でも掲載にする。価格表の行の照合用型式にこれを書けば、
                    // 最初の掲載（別メーカーの同じ品番）ではなく、この商品とつながる（2026-12-15・平和テクニカ S-5 と信栄物産 S-5）
                    $code = (string) $r['model_number'];
                    if (isset($seen[$code])) {
                        continue;
                    }
                }
                $seen[$code] = true;
                $name = trim(preg_replace(['/^'.preg_quote($plain, '/').'\s*/u', '/\s*'.preg_quote($m->name, '/').'\s*(\([^)]*\))?\s*/u'], ['', ' '], (string) $r['name']));
                Listing::updateOrCreate(['maker_id' => $m->id, 'code' => $code], [
                    'name' => $name, 'price' => $r['price'] !== null ? (int) $r['price'] : null,
                    'list_price_shown' => $r['list_price'] ? (int) $r['list_price'] : null, 'store_ref' => (string) $r['id'],
                    'url' => $base ? $base.'/product/'.$r['id'] : null, 'source' => 'kvcart', 'synced_at' => now(), 'dup_refs' => null,
                ]);
                $n++;
            }
            }
            foreach ($dups as $code => $refs) {
                Listing::where('maker_id', $m->id)->where('code', $code)->update(['dup_refs' => implode(',', $refs)]);
            }
            DB::commit();
            $gone = Listing::where('maker_id', $m->id)->where('source', 'kvcart')->whereNotIn('code', array_keys($seen) ?: [''])->delete();
            if ($n || $gone) {
                $res[$m->name] = ['listings' => $n, 'removed' => $gone, 'duplicates' => count($dups)];
            }
        }
        return $res;
    }
}
