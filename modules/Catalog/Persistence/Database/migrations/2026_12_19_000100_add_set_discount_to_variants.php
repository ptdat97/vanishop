<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Giá tự tính của set (ADR-059): phần trăm giảm trên tổng giá niêm yết các món. NULL = giá set nhập tay như SKU thường.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('variants', function (Blueprint $table): void {
            $table->unsignedTinyInteger('set_discount_percent')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('variants', function (Blueprint $table): void {
            $table->dropColumn('set_discount_percent');
        });
    }
};
