<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Contracts\StoreCurrencies;
use Plugin\CouponCode\Application\Coupons;
use Plugin\CouponCode\Persistence\Coupon;

/**
 * Tiền tệ của mã (ADR-061): null = mọi tiền tệ. Mã đang có được tạo khi chỉ bán bằng tiền tệ cửa hàng nên giữ tiền tệ đó;
 * đồng bộ lại để khuyến mãi của Core khớp.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plg_coupons', function (Blueprint $table): void {
            $table->char('currency_code', 3)->nullable()->after('min_subtotal_basis');
        });
        Coupon::query()->update(['currency_code' => app(StoreCurrencies::class)->all()[0]]);
        foreach (Coupon::query()->whereNotNull('promotion_id')->get() as $coupon) {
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
            $table->dropColumn('currency_code');
        });
    }
};
