<?php

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Domain\Plugin\PluginStatus;
use Modules\Extension\Persistence\Models\PluginRecord;

/*
| Danh sách plugin đang bật cache ở store mặc định có hạn 1 ngày (§6b L61): sót một chỗ xoá cache thì không giữ giá trị cũ mãi.
*/

it('bản ghi plugin đổi mà không xoá cache: tối đa một ngày sau tự đọc lại DB', function () {
    $this->useArrayCache(); // travel() vượt TTL: Redis tính TTL theo đồng hồ thật
    expect(app(PluginActivation::class)->isActive('vani.wishlist'))->toBeFalse();
    PluginRecord::query()->create(['id' => 'vani.wishlist', 'version' => '1.5.0', 'status' => PluginStatus::Enabled, 'installed_at' => now()]);

    app(PluginActivation::class)->flush();
    expect(app(PluginActivation::class)->isActive('vani.wishlist'))->toBeFalse();

    $this->travel(25)->hours();
    app(PluginActivation::class)->flush();
    expect(app(PluginActivation::class)->isActive('vani.wishlist'))->toBeTrue();
});

it('tắt plugin trong lúc request khác đang đọc danh sách: danh sách cũ ghi sau không bật lại plugin', function () {
    PluginRecord::query()->create(['id' => 'vani.wishlist', 'version' => '1.5.0', 'status' => PluginStatus::Enabled, 'installed_at' => now()]);
    PluginActivation::forgetCache();
    $disabled = false;
    DB::listen(function (QueryExecuted $query) use (&$disabled): void {
        if (! $disabled && preg_match('/^select .* from ["`]plugins["`]/', $query->sql) === 1) {
            $disabled = true;
            DB::table('plugins')->where('id', 'vani.wishlist')->update(['status' => PluginStatus::Disabled->value]);
            PluginActivation::forgetCache();
        }
    });
    app(PluginActivation::class)->flush();
    expect(app(PluginActivation::class)->isActive('vani.wishlist'))->toBeTrue()->and($disabled)->toBeTrue();

    app(PluginActivation::class)->flush(); // request kế tiếp
    expect(app(PluginActivation::class)->isActive('vani.wishlist'))->toBeFalse();
});
