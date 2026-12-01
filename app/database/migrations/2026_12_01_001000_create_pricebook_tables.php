<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kurage Price Book の表（2026-12-01）。
 * - makers: メーカー（仕入先）ごとの売価の式と、送料・利益率の下限
 * - rate_classes: メーカーの掛け率の区分（価格表の「仕切区分」A・A3・P など）
 * - price_lists / price_list_items: 取り込んだ価格表の版と、その行（品番・品名・定価・区分・仕切）
 * - listings: 自社で売っている商品（通販サイトの掲載）。売価・表示している定価・他店の相場
 * - proposals: 値付けの案。点検や AI が「下書き」で作り、人が承認したものだけが書き出せる
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('makers', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code')->unique();                       // 品番の頭に付ける記号（SWA など）
            $t->string('supplier')->nullable();                 // 仕入先（メーカーと別のとき）
            $t->string('list_tax', 8)->default('excl');         // 価格表の定価が 税抜(excl)・税込(incl)
            $t->decimal('default_rate', 6, 4)->nullable();      // 区分の無い品の掛け率
            $t->decimal('mult', 6, 4)->default(1.09);           // 売価（税抜）= 仕切 × mult ＋ add
            $t->integer('add_amount')->default(1500);
            $t->string('rounding', 8)->default('round');        // round / floor / ceil（1円単位）
            $t->boolean('hide_list_when_over')->default(true);  // 売価（税込）が定価以上なら定価を出さない
            $t->integer('ship_cost')->default(1500);            // 1件あたりの送料（利益の計算に使う）
            $t->decimal('min_margin', 5, 4)->default(0.06);     // 他店に合わせて下げるときの利益率の下限
            $t->decimal('tolerance', 5, 4)->default(0.02);      // 売価が式からこれ以上ずれたら点検で知らせる
            $t->boolean('flag_above')->default(false);          // 式より高い売価も知らせる（既定は安すぎるものだけ）
            $t->text('note')->nullable();
            $t->timestamps();
        });
        Schema::create('rate_classes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('maker_id')->constrained()->cascadeOnDelete();
            $t->string('code');
            $t->decimal('rate', 6, 4);
            $t->string('note')->nullable();
            $t->unique(['maker_id', 'code']);
        });
        Schema::create('price_lists', function (Blueprint $t) {
            $t->id();
            $t->foreignId('maker_id')->constrained()->cascadeOnDelete();
            $t->string('title');
            $t->date('effective_on')->nullable();
            $t->string('source_name')->nullable();
            $t->integer('item_count')->default(0);
            $t->text('note')->nullable();
            $t->timestamps();
        });
        Schema::create('price_list_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('price_list_id')->constrained()->cascadeOnDelete();
            $t->foreignId('maker_id')->constrained()->cascadeOnDelete();
            $t->string('code');
            $t->string('name')->nullable();
            $t->integer('list_price')->nullable();
            $t->string('rate_class')->nullable();
            $t->decimal('rate', 6, 4)->nullable();
            $t->integer('cost')->nullable();
            $t->json('extra')->nullable();
            $t->index(['price_list_id', 'code']);
            $t->index(['maker_id', 'code']);
        });
        Schema::create('listings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('maker_id')->nullable()->constrained()->nullOnDelete();
            $t->string('code');
            $t->string('name')->nullable();
            $t->integer('price')->nullable();                   // 売価（税抜）
            $t->integer('list_price_shown')->nullable();        // 表示している定価（出していなければ空）
            $t->string('store_ref')->nullable();                // 通販サイトの商品番号
            $t->string('url')->nullable();
            $t->integer('benchmark_price')->nullable();         // 他店の相場（税込）
            $t->string('benchmark_note')->nullable();
            $t->boolean('locked')->default(false);              // 売価を式に戻さない（他店に合わせた等）
            $t->string('lock_note')->nullable();
            $t->string('source', 16)->default('csv');
            $t->timestamp('synced_at')->nullable();
            $t->timestamps();
            $t->unique(['maker_id', 'code']);
            $t->index('store_ref');
        });
        Schema::create('proposals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('maker_id')->nullable()->constrained()->nullOnDelete();
            $t->string('code');
            $t->string('name')->nullable();
            $t->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('price_list_item_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind', 16);                             // new / reprice / hide_list / discontinued / benchmark
            $t->integer('current_price')->nullable();
            $t->integer('proposed_price')->nullable();
            $t->integer('cost')->nullable();
            $t->integer('list_price')->nullable();
            $t->boolean('hide_list')->default(false);
            $t->text('reason')->nullable();
            $t->string('status', 12)->default('draft');         // draft / approved / rejected / exported
            $t->string('created_by')->nullable();
            $t->string('decided_by')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->timestamp('exported_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'kind']);
        });
    }

    public function down(): void
    {
        foreach (['proposals', 'listings', 'price_list_items', 'price_lists', 'rate_classes', 'makers'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
