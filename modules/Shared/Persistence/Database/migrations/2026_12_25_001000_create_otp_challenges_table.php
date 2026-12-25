<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Mã một lần dùng chung cho khách và nhân viên, thay bảng `customer_otps`. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('otp_challenges', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('audience', 16);
            $table->string('purpose', 32);
            $table->string('subject', 64);
            $table->char('code_hash', 64);
            $table->string('status', 16);
            $table->string('channel', 32)->nullable();
            $table->string('provider_reference', 100)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedSmallInteger('resend_count')->default(0);
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('verified_at')->nullable();
            $table->index(['subject', 'audience', 'purpose', 'status'], 'otp_challenges_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('otp_challenges');
    }
};
