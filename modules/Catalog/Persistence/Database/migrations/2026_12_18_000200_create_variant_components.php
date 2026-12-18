<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Set bán một SKU (ADR-059): SKU có dòng ở đây là set, mỗi dòng là một SKU thành phần và số lượng trong một set. Set không
| có tồn riêng; tồn bán được và hàng giữ tính theo SKU thành phần. Thành phần không thể là một set khác.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('variant_components', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('variant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('component_variant_id')->constrained('variants')->restrictOnDelete();
            $table->unsignedSmallInteger('quantity');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['variant_id', 'component_variant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('variant_components');
    }
};
