<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** 同じ品番の掲載がほかにもあるときの、ほかの商品番号（カンマ区切り）。点検で「同じ品番が2つ掲載」を出す（2026-12-01） */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', fn (Blueprint $t) => $t->string('dup_refs')->nullable());
    }

    public function down(): void
    {
        Schema::table('listings', fn (Blueprint $t) => $t->dropColumn('dup_refs'));
    }
};
