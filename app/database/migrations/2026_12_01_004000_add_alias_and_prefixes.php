<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 問屋の価格表のように、価格表の品番（永久品番など）と通販サイトの型番が違うときのために（2026-12-01 岸保）。
 * - price_list_items.alias: 照合用の型式（通販サイトの「記号-」のあとと同じもの）。点検は品番か照合用の型式のどちらかで掲載とつなぐ
 * - makers.prefixes: 通販サイトの型番の頭の記号を複数（KYS,KYS15,KYS16,KNM のようにカンマ区切り）。空なら code だけ
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('price_list_items', function (Blueprint $t) {
            $t->string('alias')->nullable();
            $t->index(['maker_id', 'alias']);
        });
        Schema::table('makers', fn (Blueprint $t) => $t->string('prefixes')->nullable());
    }

    public function down(): void
    {
        Schema::table('price_list_items', fn (Blueprint $t) => $t->dropColumn('alias'));
        Schema::table('makers', fn (Blueprint $t) => $t->dropColumn('prefixes'));
    }
};
