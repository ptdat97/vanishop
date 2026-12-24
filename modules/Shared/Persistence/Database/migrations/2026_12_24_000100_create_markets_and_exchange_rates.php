<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Thị trường và tỷ giá (ADR-061). Thị trường mặc định để trống tiền tệ và ngôn ngữ: lấy theo cấu hình cửa hàng, không lưu
 * hai nơi. Khoá chính theo mã nước bảo đảm mỗi nước thuộc tối đa một thị trường. Bảng tỷ giá chỉ thêm dòng.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('markets', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();
            $table->char('currency_code', 3)->nullable();
            $table->string('default_locale', 10)->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
        Schema::create('market_countries', function (Blueprint $table) {
            $table->char('country_code', 2)->primary();
            $table->foreignId('market_id')->constrained('markets')->cascadeOnDelete();
        });
        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->id();
            $table->char('base_code', 3);
            $table->char('quote_code', 3);
            $table->unsignedBigInteger('rate_micros');
            $table->dateTime('effective_at');
            $table->timestamp('created_at')->nullable();

            $table->index(['base_code', 'quote_code', 'effective_at']);
        });

        $now = now();
        $country = strtoupper((string) config('vanishop.locale.country'));
        $home = DB::table('markets')->insertGetId(['code' => strtolower($country), 'is_default' => true, 'is_active' => true, 'sort_order' => 0, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('market_countries')->insert(['country_code' => $country, 'market_id' => $home]);
        DB::table('markets')->insert(['code' => 'intl', 'currency_code' => 'USD', 'default_locale' => 'en', 'is_default' => false, 'is_active' => false, 'sort_order' => 10, 'created_at' => $now, 'updated_at' => $now]);
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_rates');
        Schema::dropIfExists('market_countries');
        Schema::dropIfExists('markets');
    }
};
