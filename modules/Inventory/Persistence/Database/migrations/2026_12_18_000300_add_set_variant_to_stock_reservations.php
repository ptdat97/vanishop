<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Hàng giữ của set (ADR-059): `variant_id` là SKU thành phần nằm trong kho, `set_variant_id` là SKU set khách mua. null = SKU
| bán lẻ. Nhờ cột này biết kho nào giữ bao nhiêu bộ và nhả đúng phần của set khi món đó cũng được mua lẻ trong cùng đơn.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_reservations', function (Blueprint $table): void {
            $table->unsignedBigInteger('set_variant_id')->nullable()->after('variant_id');
        });
    }

    public function down(): void
    {
        Schema::table('stock_reservations', function (Blueprint $table): void {
            $table->dropColumn('set_variant_id');
        });
    }
};
