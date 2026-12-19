<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Nhận set trả về theo từng món (ADR-059, L120): món hỏng ghi số lượng, món còn tốt nhập lại kho.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('return_lines', function (Blueprint $table): void {
            $table->json('damaged_components')->nullable()->after('condition')->comment('Set hỏng một phần: SKU món => số lượng hỏng');
            $table->unsignedSmallInteger('restocked_bp')->nullable()->after('restock_location_id')->comment('Phần giá trị của dòng đã nhập lại kho, phần vạn; null = cả dòng theo restock_location_id');
        });
    }

    public function down(): void
    {
        Schema::table('return_lines', function (Blueprint $table): void {
            $table->dropColumn(['damaged_components', 'restocked_bp']);
        });
    }
};
