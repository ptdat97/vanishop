<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Lệnh thu/huỷ khoản giữ tiền gửi tới cổng CapturesLater: ghi bền trước khi gọi cổng, để tiến trình chết giữa chừng không
 * làm mất lệnh (P1-8, R40). Mỗi khoản tối đa một lệnh thu và một lệnh huỷ.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_authorization_commands', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->string('action', 16); // capture | void
            $table->string('status', 16); // pending | done | failed
            $table->string('reason');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->dateTime('next_attempt_at');
            $table->string('last_error')->nullable();
            $table->timestamps();
            $table->unique(['payment_id', 'action']);
            $table->index(['status', 'next_attempt_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_authorization_commands');
    }
};
