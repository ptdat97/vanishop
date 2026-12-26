<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Thống kê từ khoá khách tìm chuyển sang plugin `vani.search-terms` (bảng riêng của plugin). Core chỉ còn beacon + event
 * ProductsSearched. Chưa go-live nên không chép dữ liệu cũ.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('search_term_daily');
    }

    public function down(): void
    {
        Schema::create('search_term_daily', function (Blueprint $table): void {
            $table->id();
            $table->date('day');
            $table->string('term_key', 80);
            $table->string('term', 80);
            $table->unsignedInteger('searches');
            $table->unsignedInteger('results');
            $table->unique(['day', 'term_key']);
        });
    }
};
