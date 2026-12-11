<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** 売価を丸める桁（1・10・100・1000円）。既定は 1円（1円未満だけを丸める・これまでと同じ）（2026-12-11） */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('makers', fn (Blueprint $t) => $t->integer('round_unit')->default(1));
    }

    public function down(): void
    {
        Schema::table('makers', fn (Blueprint $t) => $t->dropColumn('round_unit'));
    }
};
