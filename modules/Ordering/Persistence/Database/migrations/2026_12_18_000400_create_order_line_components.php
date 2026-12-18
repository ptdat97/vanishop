<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Thành phần của dòng đơn bán theo set (ADR-059), chụp lúc đặt: sửa set sau này không đổi đơn cũ. Bảng riêng thay vì dòng đơn
| con để mọi nơi cộng tiền/số lượng theo `order_lines` không phải biết tới thành phần. Tiền chỉ nằm ở dòng set; `list_amount`
| là giá niêm yết một đơn vị thành phần, làm trọng số chia tiền dòng cho từng món.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_line_components', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_line_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('variant_id')->index(); // không FK: đơn không phụ thuộc catalog
            $table->unsignedBigInteger('product_id');
            $table->string('sku', 64);
            $table->string('product_name');
            $table->json('variant_options')->nullable();
            $table->unsignedSmallInteger('quantity'); // trong một set
            $table->bigInteger('list_amount')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_line_components');
    }
};
