<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** 未掲載の品を載せる案は、定価がこの額以上の品だけにする（メーカーごと・2026-12-01） */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('makers', fn (Blueprint $t) => $t->integer('min_list')->default(0));
    }

    public function down(): void
    {
        Schema::table('makers', fn (Blueprint $t) => $t->dropColumn('min_list'));
    }
};
