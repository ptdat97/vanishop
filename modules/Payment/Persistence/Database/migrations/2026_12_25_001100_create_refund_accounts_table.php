<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Tài khoản ngân hàng khách nhận tiền hoàn (L152), một tài khoản mỗi đơn: khoản hoàn của đơn đến từ đổi trả, huỷ đơn, huỷ một
 * phần hoặc sửa giảm tiền đều chuyển về đây. Số và tên chủ tài khoản mã hoá nên là `text`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refund_accounts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id')->unique();
            $table->string('bank_name', 100);
            $table->text('account_number');
            $table->text('account_holder');
            $table->string('source', 16);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refund_accounts');
    }
};
