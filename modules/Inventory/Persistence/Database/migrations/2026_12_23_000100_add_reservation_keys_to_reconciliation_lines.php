<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Khoá giữ hàng của dòng `orphan_hold`: màn Đối soát tồn kho nhả / trừ kho theo từng đơn, `note` chỉ là chữ hiển thị (cắt 250
| ký tự). Dòng cũ để trống: lượt rà kế tiếp ghi dòng mới có khoá.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_reconciliation_lines', function (Blueprint $table): void {
            $table->json('reservation_keys')->nullable()->after('note');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_reconciliation_lines', function (Blueprint $table): void {
            $table->dropColumn('reservation_keys');
        });
    }
};
