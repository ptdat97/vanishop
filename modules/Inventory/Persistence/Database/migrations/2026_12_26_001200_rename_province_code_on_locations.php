<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Địa chỉ dùng một khuôn cho mọi nước (ADR-062): mã tỉnh của kho thành mã vùng.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table): void {
            $table->renameColumn('province_code', 'region_code');
        });
    }

    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table): void {
            $table->renameColumn('region_code', 'province_code');
        });
    }
};
