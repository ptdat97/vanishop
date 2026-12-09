<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Extension\Facades\Hook;
use Modules\Inventory\Application\LowStockThreshold;
use Modules\Inventory\Contracts\LowStockThresholds;
use Modules\Tenancy\Contracts\Settings;

it('ngưỡng chung lấy từ cài đặt cửa hàng; ngưỡng theo sản phẩm đi qua filter với id sản phẩm và danh mục', function () {
    T::seed(fn () => app(Settings::class)->set('core', LowStockThreshold::SETTING, 4));
    $thresholds = app(LowStockThresholds::class);
    expect($thresholds->storeDefault())->toBe(4)->and($thresholds->forProduct(7))->toBe(4);

    $seen = null;
    Hook::onFilter(LowStockThreshold::HOOK, function (int $threshold, int $productId, array $categories) use (&$seen): int {
        $seen = [$threshold, $productId, $categories];

        return $productId === 7 ? 1 : -5;
    });

    expect($thresholds->forProduct(7, [['id' => 3, 'slug' => 'vay']]))->toBe(1)
        ->and($seen)->toBe([4, 7, [['id' => 3, 'slug' => 'vay']]])
        ->and($thresholds->forProduct(8))->toBe(0) // không âm
        ->and($thresholds->storeDefault())->toBe(4); // Admin không qua filter
});

it('listener lỗi bị bỏ qua (điểm hiển thị): giữ ngưỡng chung', function () {
    T::seed(fn () => app(Settings::class)->set('core', LowStockThreshold::SETTING, 2));
    Hook::onFilter(LowStockThreshold::HOOK, fn (int $threshold): int => throw new RuntimeException('plugin hỏng'));

    expect(app(LowStockThresholds::class)->forProduct(1))->toBe(2);
});
