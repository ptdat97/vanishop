<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SKU đã báo nhân viên là sắp hết hoặc hết hàng, để không báo lại mỗi lần quét. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_low_notices', function (Blueprint $table): void {
            $table->unsignedBigInteger('variant_id')->primary();
            $table->boolean('out_of_stock');
            $table->timestamp('noticed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_low_notices');
    }
};
