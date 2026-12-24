<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dữ liệu hải quan của sản phẩm (ADR-061 §8): thiếu một trong ba thì sản phẩm không bán ra nước ngoài.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('hs_code', 10)->nullable(); // 6–10 chữ số, không dấu chấm
            $table->char('origin_country', 2)->nullable(); // nước xuất xứ, ISO 3166-1
            $table->string('customs_description')->nullable(); // mô tả hàng bằng tiếng Anh
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn(['hs_code', 'origin_country', 'customs_description']);
        });
    }
};
