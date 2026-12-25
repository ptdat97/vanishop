<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Không chức năng nào đọc hay ghi bảng này (L146); mã số thuế người bán nằm ở cài đặt của plugin hoá đơn.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('legal_entities');
    }

    public function down(): void
    {
        Schema::create('legal_entities', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name');
            $table->string('tax_code', 20)->unique();
            $table->string('registered_address')->nullable();
            $table->string('status', 16)->default('active');
            $table->timestamps();
        });
    }
};
