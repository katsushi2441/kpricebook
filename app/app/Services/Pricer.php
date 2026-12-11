<?php

namespace App\Services;

use App\Models\Maker;

/**
 * 売価の計算（2026-12-01）。メーカーごとの式で、定価・区分から仕切と売価を出す。
 *   仕切 = 定価（税抜）× 掛け率（1円未満は四捨五入）
 *   売価（税抜）= 仕切 × mult ＋ add_amount（メーカーの丸め方）
 *   定価を出さない = 売価 × 1.1 が定価以上（hide_list_when_over のとき）
 *   利益率の下限の売価 = (仕切 ＋ 送料) ÷ (1 − 利益率の下限)（切り上げ）
 */
class Pricer
{
    private array $rates;

    public function __construct(public Maker $maker)
    {
        $this->rates = $maker->rateMap();
    }

    public function listExcl(?int $list): ?float
    {
        if ($list === null) {
            return null;
        }
        return $this->maker->list_tax === 'incl' ? $list / 1.1 : (float) $list;
    }

    public function rateFor(?string $class, ?float $rate = null): ?float
    {
        if ($rate !== null && $rate > 0) {
            return $rate > 1 ? $rate / 100 : $rate;      // 「58」と書かれた掛け率は 0.58 とみなす
        }
        if ($class !== null && $class !== '' && isset($this->rates[$class])) {
            return $this->rates[$class];
        }
        return $this->maker->default_rate ? (float) $this->maker->default_rate : null;
    }

    public function cost(?int $list, ?string $class, ?float $rate = null): ?int
    {
        $ex = $this->listExcl($list);
        $r = $this->rateFor($class, $rate);
        return ($ex === null || $r === null) ? null : (int) round($ex * $r);
    }

    public function price(int $cost): int
    {
        $v = $cost * (float) $this->maker->mult + (int) $this->maker->add_amount;
        $u = max(1, (int) ($this->maker->round_unit ?? 1));   // 丸める桁（100 なら 100円単位）
        $v = round($v, 6) / $u;                                // 浮動小数の誤差で .5 がずれないように
        return (int) (match ($this->maker->rounding) { 'floor' => floor($v), 'ceil' => ceil($v), default => round($v) } * $u);
    }

    public function hideList(int $price, ?int $list): bool
    {
        return $this->maker->hide_list_when_over && $list !== null && $price * 1.1 >= $list;
    }

    public function minPrice(int $cost): int
    {
        return (int) ceil(($cost + (int) $this->maker->ship_cost) / (1 - (float) $this->maker->min_margin));
    }

    /** 売価（税抜）での利益率（送料を引いたあと） */
    public function margin(int $price, int $cost): float
    {
        return $price > 0 ? ($price - $cost - (int) $this->maker->ship_cost) / $price : 0.0;
    }
}
