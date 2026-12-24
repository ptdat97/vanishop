<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Khách chờ hàng (docs/05-plugin/specs/back-in-stock.md §5). Không khoá ngoại sang bảng Core (ADR-027).
 * `waiting_key`: băm SKU + liên hệ khi đang chờ, null khi đã đóng — hai lần gửi form cùng lúc không tạo hai đăng ký.
 * `plg_back_in_stock_batches`: lô báo gần nhất của mỗi SKU (tồn lúc báo, giờ báo) để biết khi nào báo lô kế tiếp.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plg_back_in_stock_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('variant_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('variant_label', 190)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('locale', 10);
            $table->char('currency_code', 3);
            $table->string('token', 64)->unique();
            $table->char('waiting_key', 64)->nullable()->unique();
            $table->string('status', 20)->default('waiting');
            $table->string('source', 20)->default('web');
            $table->timestamp('notified_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->unsignedBigInteger('converted_order_id')->nullable();
            $table->timestamps();
            $table->index(['variant_id', 'status', 'id'], 'plg_bis_variant_status');
            $table->index(['status', 'created_at'], 'plg_bis_status_created');
            $table->index(['email', 'status'], 'plg_bis_email_status');
            $table->index(['phone', 'status'], 'plg_bis_phone_status');
            $table->index('customer_id', 'plg_bis_customer');
        });

        Schema::create('plg_back_in_stock_batches', function (Blueprint $table): void {
            $table->unsignedBigInteger('variant_id')->primary();
            $table->unsignedInteger('available')->default(0);
            $table->timestamp('notified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plg_back_in_stock_batches');
        Schema::dropIfExists('plg_back_in_stock_subscriptions');
    }
};
