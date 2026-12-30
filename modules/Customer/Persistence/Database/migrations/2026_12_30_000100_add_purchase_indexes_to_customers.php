<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Danh sách khách ở Admin lọc và sắp xếp theo hành vi mua.
        Schema::table('customers', function (Blueprint $table) {
            $table->index('orders_count');
            $table->index('total_spent');
            $table->index('last_order_at');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropIndex(['orders_count']);
            $table->dropIndex(['total_spent']);
            $table->dropIndex(['last_order_at']);
        });
    }
};
