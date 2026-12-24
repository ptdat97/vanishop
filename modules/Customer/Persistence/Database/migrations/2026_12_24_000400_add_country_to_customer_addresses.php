<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Địa chỉ có quốc gia (ADR-061 §6): địa chỉ đã có thuộc nước của cửa hàng. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_addresses', function (Blueprint $table): void {
            $table->char('country_code', 2)->default(strtoupper((string) config('vanishop.locale.country')));
            $table->string('city', 120)->nullable();         // nước không dùng tỉnh/phường
            $table->string('region', 120)->nullable();       // bang, vùng
            $table->string('postal_code', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('customer_addresses', function (Blueprint $table): void {
            $table->dropColumn(['country_code', 'city', 'region', 'postal_code']);
        });
    }
};
