<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Không code nào ghi bảng này. Còn dữ liệu (nhập tay ngoài ứng dụng) thì dừng để người vận hành xem trước. */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('integration_mappings')->exists()) {
            throw new RuntimeException('Bảng integration_mappings còn dữ liệu — sao lưu rồi xoá các dòng trước khi migrate.');
        }

        Schema::drop('integration_mappings');
    }

    public function down(): void
    {
        Schema::create('integration_mappings', function (Blueprint $table) {
            $table->id();
            $table->string('system', 64);
            $table->string('type', 32);
            $table->string('internal_value', 128);
            $table->string('external_value', 128);
            $table->timestamps();

            $table->unique(['system', 'type', 'internal_value']);
        });
    }
};
