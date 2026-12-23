<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Plugin\CouponCode\Application\Coupons;
use Plugin\CouponCode\Persistence\Coupon;

/**
 * Phạm vi bộ sưu tập/thương hiệu so theo id (§6b L76): slug đổi được, mã không được ngừng áp dụng theo. Id đã có sẵn ở
 * `scope_values`; đồng bộ lại điều kiện sang khuyến mãi của Core.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plg_coupons', function (Blueprint $table): void {
            $table->dropColumn('scope_slugs');
        });
        foreach (Coupon::query()->whereIn('scope_type', ['collections', 'brands'])->whereNotNull('promotion_id')->get() as $coupon) {
            try {
                app(Coupons::class)->sync($coupon);
            } catch (ValidationException $invalid) {
                report($invalid); // vd. nhóm khách của mã đã xoá: nhân viên mở mã ra lưu lại, các mã khác vẫn chuyển
            }
        }
    }

    public function down(): void
    {
        Schema::table('plg_coupons', function (Blueprint $table): void {
            $table->json('scope_slugs')->nullable()->after('scope_values');
        });
    }
};
