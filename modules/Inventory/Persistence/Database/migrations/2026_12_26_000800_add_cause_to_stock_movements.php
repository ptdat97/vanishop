<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Loại lý do khi trừ tồn (hỏng, mất, hàng mẫu…). Dòng cũ để trống vì chỉ có lý do chữ tự do. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->string('cause', 16)->nullable();
            $table->index(['cause', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->dropIndex(['cause', 'created_at']);
            $table->dropColumn('cause');
        });
    }
};
