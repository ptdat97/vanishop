<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Bộ lọc danh sách Admin nhân viên tự lưu (L116). Tên trùng được so chính xác ở SavedFilters, không đặt unique: MySQL so chữ
 * không phân biệt dấu nên sẽ coi "Đơn mới" và "Đơn mời" là một.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_saved_filters', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('staff_user_id')->constrained()->cascadeOnDelete();
            $table->string('screen', 120); // tên route của danh sách: không đổi khi đổi đường dẫn Admin
            $table->string('name', 60);
            $table->text('query'); // query string, không có "?" và số trang
            $table->timestamps();
            $table->index(['staff_user_id', 'screen']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_saved_filters');
    }
};
