<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sổ địa chỉ dùng một khuôn cho mọi nước (ADR-062): `region_code`, `region`, `city_code`, `city` thay cho cặp cột tỉnh/phường.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_addresses', function (Blueprint $table): void {
            $table->string('region_code', 16)->nullable()->after('country_code');
            $table->string('city_code', 16)->nullable()->after('region');
        });
        DB::table('customer_addresses')->where('province_name', '!=', '')->update([
            'region_code' => DB::raw("NULLIF(province_code, '')"), 'region' => DB::raw('province_name'),
            'city_code' => DB::raw("NULLIF(ward_code, '')"), 'city' => DB::raw('ward_name'),
        ]);
        Schema::table('customer_addresses', function (Blueprint $table): void {
            $table->dropColumn(['province_code', 'province_name', 'ward_code', 'ward_name']);
        });
    }

    public function down(): void
    {
        Schema::table('customer_addresses', function (Blueprint $table): void {
            $table->string('province_code', 8)->default('')->after('phone');
            $table->string('province_name', 64)->default('')->after('province_code');
            $table->string('ward_code', 8)->default('')->after('province_name');
            $table->string('ward_name', 64)->default('')->after('ward_code');
        });
        DB::table('customer_addresses')->where('country_code', 'VN')->update([
            'province_code' => DB::raw("COALESCE(SUBSTR(region_code, 1, 8), '')"), 'province_name' => DB::raw("COALESCE(SUBSTR(region, 1, 64), '')"),
            'ward_code' => DB::raw("COALESCE(SUBSTR(city_code, 1, 8), '')"), 'ward_name' => DB::raw("COALESCE(SUBSTR(city, 1, 64), '')"),
        ]);
        DB::table('customer_addresses')->where('country_code', 'VN')->update(['region' => null, 'city' => null]);
        Schema::table('customer_addresses', function (Blueprint $table): void {
            $table->dropColumn(['region_code', 'city_code']);
        });
    }
};
