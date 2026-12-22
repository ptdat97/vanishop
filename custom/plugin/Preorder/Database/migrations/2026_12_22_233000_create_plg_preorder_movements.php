<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Biến động nhập kho đã xét với hàng đang về; biến động có trong sổ tồn mà không có ở đây là sự kiện bị mất. */
    public function up(): void
    {
        Schema::create('plg_preorder_movements', function (Blueprint $table) {
            $table->unsignedBigInteger('movement_id')->primary();
            $table->dateTime('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plg_preorder_movements');
    }
};
