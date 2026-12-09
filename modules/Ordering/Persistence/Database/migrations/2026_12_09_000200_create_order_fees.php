<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Phí của đơn (0.5.185, Checkout FeeProvider): khắc tên, gói quà… gắn với một dòng (`order_line_id`) hoặc cả đơn.
| `amount` là phí còn tính trên đơn (đã trừ phần huỷ), đã gồm thuế; `cancelled_amount` là phần đã huỷ cùng dòng.
| `orders.fee_amount` = Σ amount; `orders.total_amount` đã gồm phí.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_fees', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_line_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('source', 64); // core | plugin id
            $table->string('code', 64);
            $table->string('label');
            $table->bigInteger('amount');
            $table->bigInteger('cancelled_amount')->default(0);
            $table->unsignedInteger('tax_rate_bp');
            $table->bigInteger('tax_amount');
            $table->boolean('refundable')->default(false);
            $table->json('meta')->nullable();
            $table->timestamps();
        });
        Schema::table('orders', function (Blueprint $table): void {
            $table->bigInteger('fee_amount')->default(0)->after('shipping_amount');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn('fee_amount');
        });
        Schema::dropIfExists('order_fees');
    }
};
