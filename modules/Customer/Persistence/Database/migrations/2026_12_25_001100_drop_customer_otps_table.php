<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Mã một lần chuyển sang bảng chung `otp_challenges`. Mã cũ sống 5 phút nên không chuyển dữ liệu. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('customer_otps');
    }

    public function down(): void
    {
        Schema::create('customer_otps', function (Blueprint $table): void {
            $table->id();
            $table->string('phone', 16);
            $table->string('purpose', 32);
            $table->string('code_hash', 64);
            $table->string('channel', 16);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at');

            $table->index(['phone', 'purpose', 'created_at']);
        });
    }
};
