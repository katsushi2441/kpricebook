<?php

namespace App\Services;

use App\Models\Maker;
use App\Models\PriceList;
use App\Models\PriceListItem;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use RuntimeException;

/**
 * 価格表（Excel・CSV）の取り込み（2026-12-01）。
 * 見出しの行を探し、品番・品名・定価・区分・掛け率の列を見出しの言葉で見つける（列の名前を指定して上書きもできる）。
 * 「新定価」と「現定価」があれば新定価を使う。品名の半角カナは全角に直す。
 */
class PriceListImporter
{
    public const HEADS = [
        'code' => ['品目コード', '商品コード', '部品番号', '品番', '型番', '型式', 'コード'],
        'name' => ['品名', '商品名', '名称', '製品名'],
        'list' => ['新定価', 'メーカー希望小売価格', '希望小売価格', '標準価格', '定価', '価格'],
        'class' => ['仕切区分名', '仕切区分', '掛率区分', '区分'],
        'rate' => ['掛け率', '掛率', '仕切率'],
        'alias' => ['照合用型式'],
        'cost' => ['仕切価格', '仕切'],
    ];

    /** ファイルの行を読む（最初のシートか、名前・番号で選んだシート） */
    public static function rows(string $path, ?string $sheet = null, ?string $origName = null): array
    {
        $ext = strtolower(pathinfo($origName ?: $path, PATHINFO_EXTENSION));
        if (in_array($ext, ['csv', 'txt', 'tsv'], true)) {
            $raw = (string) file_get_contents($path);
            if (! mb_check_encoding($raw, 'UTF-8')) {
                $raw = mb_convert_encoding($raw, 'UTF-8', 'SJIS-win');
            }
            $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
            $fh = fopen('php://temp', 'r+');
            fwrite($fh, $raw);
            rewind($fh);
            $out = [];
            $sep = $ext === 'tsv' ? "\t" : ',';
            while (($r = fgetcsv($fh, null, $sep, '"', '')) !== false) {
                $out[] = $r;
            }
            return $out;
        }
        if ($ext !== 'xlsx') {
            throw new RuntimeException('Excel（.xlsx）か CSV を選んでください（.xls は Excel で .xlsx に保存し直してください）');
        }
        $reader = new XlsxReader;
        $reader->open($path);
        $out = [];
        $i = 0;
        foreach ($reader->getSheetIterator() as $s) {
            $i++;
            $match = $sheet === null || $sheet === '' ? $i === 1 : ($s->getName() === $sheet || (string) $i === $sheet);
            if (! $match) {
                continue;
            }
            foreach ($s->getRowIterator() as $row) {
                $out[] = array_map(fn ($c) => $c instanceof \DateTimeInterface ? $c->format('Y-m-d') : $c, $row->toArray());
            }
            break;
        }
        $reader->close();
        if (! $out) {
            throw new RuntimeException('シートが見つからないか、空です'.($sheet ? '（'.$sheet.'）' : ''));
        }
        return $out;
    }

    /** 見出しの行と列を見つける。$over は ['code' => '見出しの文字', ...] で上書き */
    public static function detect(array $rows, array $over = []): array
    {
        $norm = fn ($v) => preg_replace('/\s+/u', '', mb_convert_kana((string) $v, 'KVas'));
        foreach (array_slice($rows, 0, 30, true) as $ri => $row) {
            $cells = array_map($norm, $row);
            $map = [];
            foreach (self::HEADS as $key => $words) {
                if (! empty($over[$key])) {
                    $j = array_search($norm($over[$key]), $cells, true);
                    if ($j !== false) {
                        $map[$key] = $j;
                    }
                    continue;
                }
                foreach ($words as $w) {   // 言葉の順に、まず完全一致、次に含む
                    $j = array_search($w, $cells, true);
                    if ($j === false) {
                        foreach ($cells as $k => $c) {
                            if ($c !== '' && mb_strpos($c, $w) !== false && ! in_array($k, $map, true) && ! str_contains($c, '現定価') && ! str_contains($c, 'JAN')) {
                                $j = $k;
                                break;
                            }
                        }
                    }
                    if ($j !== false && ! in_array($j, $map, true)) {
                        $map[$key] = $j;
                        break;
                    }
                }
            }
            if (isset($map['code'], $map['list'])) {
                return ['header_row' => $ri, 'columns' => $map, 'headers' => array_map(fn ($j) => (string) $row[$j], $map)];
            }
        }
        throw new RuntimeException('見出しの行が見つかりません（品番と定価の列が要ります）。見出しの言葉を指定してください');
    }

    public static function num($v): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }
        $s = preg_replace('/[^\d.\-]/', '', mb_convert_kana((string) $v, 'n'));
        return $s === '' || $s === '-' ? null : (float) $s;
    }

    /** Excel のシートの名前 */
    public static function sheetNames(string $path): array
    {
        $reader = new XlsxReader;
        $reader->open($path);
        $names = [];
        foreach ($reader->getSheetIterator() as $s) {
            $names[] = $s->getName();
        }
        $reader->close();
        return $names;
    }

    /** 取り込む。返り値は作った価格表。シートを選ばない Excel は、見出しが見つかったシートのうち行のいちばん多いものを使う */
    public static function import(Maker $maker, string $path, array $opt = []): PriceList
    {
        $isXlsx = strtolower(pathinfo($opt['orig_name'] ?? $path, PATHINFO_EXTENSION)) === 'xlsx';
        if ($isXlsx && empty($opt['sheet'])) {
            $best = null;
            foreach (self::sheetNames($path) as $name) {
                try {
                    $r = self::rows($path, $name, $opt['orig_name'] ?? null);
                    $dd = self::detect($r, $opt['columns'] ?? []);
                } catch (RuntimeException) {
                    continue;
                }
                if (! $best || count($r) - $dd['header_row'] > count($best[0]) - $best[1]['header_row']) {
                    $best = [$r, $dd, $name];
                }
            }
            if (! $best) {
                throw new RuntimeException('見出しの行が見つかるシートがありません（品番と定価の列が要ります）');
            }
            [$rows, $d, $opt['sheet']] = $best;
        } else {
            $rows = self::rows($path, $opt['sheet'] ?? null, $opt['orig_name'] ?? null);
            $d = self::detect($rows, $opt['columns'] ?? []);
        }
        $c = $d['columns'];
        $pricer = new Pricer($maker);
        $items = [];
        $seen = [];
        foreach (array_slice($rows, $d['header_row'] + 1) as $r) {
            $code = trim(mb_convert_kana((string) ($r[$c['code']] ?? ''), 'as'));
            $list = self::num($r[$c['list']] ?? null);
            if ($code === '' || $list === null || $list <= 0 || isset($seen[$code])) {
                continue;
            }
            $seen[$code] = true;
            $class = isset($c['class']) ? trim((string) ($r[$c['class']] ?? '')) : null;
            $rate = isset($c['rate']) ? self::num($r[$c['rate']] ?? null) : null;
            $name = isset($c['name']) ? trim(preg_replace('/\s{2,}/u', ' ', mb_convert_kana((string) ($r[$c['name']] ?? ''), 'KVas'))) : null;
            $costCol = isset($c['cost']) ? self::num($r[$c['cost']] ?? null) : null;   // 仕切の金額があればそのまま使う（掛率から計算し直すと1円ずれることがある）
            $alias = isset($c['alias']) ? (trim(mb_convert_kana((string) ($r[$c['alias']] ?? ''), 'as')) ?: null) : null;
            $items[] = ['code' => $code, 'name' => $name, 'alias' => $alias, 'list_price' => (int) round($list), 'rate_class' => $class ?: null,
                'rate' => $costCol ? round($costCol / $list, 4) : $pricer->rateFor($class, $rate),
                'cost' => $costCol ? (int) round($costCol) : $pricer->cost((int) round($list), $class, $rate)];
        }
        if (! $items) {
            throw new RuntimeException('取り込める行がありません');
        }
        return DB::transaction(function () use ($maker, $opt, $items, $d) {
            $pl = PriceList::create(['maker_id' => $maker->id, 'title' => $opt['title'] ?? ($opt['orig_name'] ?? '価格表'),
                'effective_on' => $opt['effective_on'] ?? now()->toDateString(), 'source_name' => $opt['orig_name'] ?? null,
                'item_count' => count($items), 'note' => (! empty($opt['sheet']) ? 'シート: '.$opt['sheet'].' / ' : '').'見出し: '.implode('・', array_map(fn ($k, $h) => $k.'='.$h, array_keys($d['headers']), $d['headers']))]);
            foreach (array_chunk($items, 500) as $chunk) {
                PriceListItem::insert(array_map(fn ($i) => $i + ['price_list_id' => $pl->id, 'maker_id' => $maker->id], $chunk));
            }
            return $pl;
        });
    }
}
