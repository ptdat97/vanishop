<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Chênh lệch với cổng nay ghi vào sổ chung `reconciliation_entries` (hàng đợi "Đối soát lệch"), nhân viên xem và xử lý được
 * (L143). `payment_reconciliations` giữ lại làm nhật ký các lần chạy.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('payment_reconciliation_lines');
    }

    public function down(): void
    {
        Schema::create('payment_reconciliation_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reconciliation_id')->constrained('payment_reconciliations')->cascadeOnDelete();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->string('gateway_code', 64);
            $table->string('issue', 32);
            $table->string('expected', 64)->nullable();
            $table->string('actual', 64)->nullable();
            $table->timestamp('detected_at');
            $table->timestamp('resolved_at')->nullable();
            $table->string('resolution')->nullable();
            $table->index(['payment_id', 'issue']);
        });
    }
};
