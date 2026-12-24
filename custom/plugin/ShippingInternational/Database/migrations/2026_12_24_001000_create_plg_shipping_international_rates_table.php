<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plg_shipping_international_rates', function (Blueprint $table): void {
            $table->id();
            $table->char('country_code', 2)->unique();
            $table->char('currency_code', 3);
            // [{"max_grams": 500, "fee": 1500}, …] tăng dần theo khối lượng; phí là số nguyên minor unit của currency_code.
            $table->json('bands');
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plg_shipping_international_rates');
    }
};
