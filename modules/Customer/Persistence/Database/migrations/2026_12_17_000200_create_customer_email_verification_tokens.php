<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Link xác minh email của khách sau khi đổi/thêm email trong hồ sơ (broker `customer_email_verifications`, config/auth.php).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_email_verification_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_email_verification_tokens');
    }
};
