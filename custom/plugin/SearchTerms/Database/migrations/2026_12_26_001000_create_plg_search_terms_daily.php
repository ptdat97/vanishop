<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Số lượt khách tìm theo từ khoá và ngày. Không lưu ai tìm. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plg_search_terms_daily', function (Blueprint $table): void {
            $table->id();
            $table->date('day');
            $table->string('term_key', 80);
            $table->string('term', 80);
            $table->unsignedInteger('searches');
            $table->unsignedInteger('results');
            $table->unique(['day', 'term_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plg_search_terms_daily');
    }
};
