<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Catalog\Contracts\MediaDirectory;

/*
 * Đánh giá sản phẩm (docs/05-plugin/specs/product-reviews.md §6). Không khoá ngoại sang bảng Core (ADR-027).
 * `purchases`: sổ "đã nhận hàng", mỗi dòng đơn đã giao một dòng; chỉ dòng trong sổ mới đánh giá được.
 * `summaries`: tóm tắt theo sản phẩm, tính lại mỗi khi đánh giá đổi — trang và thẻ sản phẩm chỉ đọc bảng này.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plg_product_reviews_purchases', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->string('order_number', 40);
            $table->unsignedBigInteger('order_line_id')->unique('plg_pr_purchase_line');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('variant_id');
            $table->unsignedBigInteger('product_id');
            $table->string('product_name', 255);
            $table->string('variant_label', 190)->nullable();
            $table->string('invite_token', 64)->nullable();
            $table->timestamp('delivered_at');
            $table->timestamp('invited_at')->nullable();
            $table->timestamps();
            $table->index('order_id', 'plg_pr_purchase_order');
            $table->index('invite_token', 'plg_pr_purchase_token');
            $table->index(['customer_id', 'delivered_at'], 'plg_pr_purchase_customer');
            $table->index(['invited_at', 'delivered_at'], 'plg_pr_purchase_invite');
        });

        Schema::create('plg_product_reviews_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_id')->unique('plg_pr_review_purchase')->constrained('plg_product_reviews_purchases')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('variant_id');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('display_name', 120)->nullable();
            $table->boolean('anonymous')->default(false);
            $table->unsignedTinyInteger('rating');
            $table->string('title', 120)->nullable();
            $table->text('body');
            $table->string('fit', 10)->nullable();
            $table->string('locale', 10);
            $table->string('status', 20);
            $table->string('reject_reason', 255)->nullable();
            $table->text('reply')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->unsignedBigInteger('replied_by')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('edited_at')->nullable();
            $table->timestamps();
            $table->index(['product_id', 'status', 'published_at'], 'plg_pr_review_product');
            $table->index(['status', 'created_at'], 'plg_pr_review_status');
            $table->index('customer_id', 'plg_pr_review_customer');
        });

        Schema::create('plg_product_reviews_photos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('review_id')->constrained('plg_product_reviews_reviews')->cascadeOnDelete();
            $table->unsignedBigInteger('media_id');
            $table->unsignedSmallInteger('position')->default(0);
            $table->unique(['review_id', 'media_id'], 'plg_pr_photo_media');
        });

        Schema::create('plg_product_reviews_summaries', function (Blueprint $table): void {
            $table->unsignedBigInteger('product_id')->primary();
            $table->unsignedInteger('count')->default(0);
            $table->unsignedInteger('rating_sum')->default(0);
            $table->json('distribution')->nullable();
            $table->unsignedInteger('fit_small')->default(0);
            $table->unsignedInteger('fit_true')->default(0);
            $table->unsignedInteger('fit_large')->default(0);
            $table->unsignedInteger('photos_count')->default(0);
            $table->timestamp('updated_at')->nullable();
        });

        Schema::create('plg_product_reviews_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('review_id')->constrained('plg_product_reviews_reviews')->cascadeOnDelete();
            $table->unsignedBigInteger('staff_id')->nullable();
            $table->string('staff_name', 120)->nullable();
            $table->string('action', 30);
            $table->string('note', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        app(MediaDirectory::class)->releaseUsages('vani.product-reviews.review');
        foreach (['events', 'summaries', 'photos', 'reviews', 'purchases'] as $table) {
            Schema::dropIfExists("plg_product_reviews_{$table}");
        }
    }
};
