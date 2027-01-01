<?php

declare(strict_types=1);

namespace Modules\Extension\Console;

use Illuminate\Console\Command;
use Modules\Extension\Application\Plugins\PluginDoctor;
use Modules\Extension\Application\Plugins\PluginLoader;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Application\Plugins\PluginOperationFailed;
use Modules\Shared\Support\InstallState;

/**
 * Dựng hệ thống mới (ADR-029): migrate + cài/bật plugin hệ thống (`custom/plugin-base`), rồi các plugin cửa hàng chọn sẵn ở
 * `VANI_INSTALL_PLUGINS`. Chạy lại an toàn.
 */
final class InstallCommand extends Command
{
    protected $signature = 'vani:install {--no-migrate : Bỏ qua bước migrate}';

    protected $description = 'Cài đặt VaniShop: migrate, cài + bật plugin hệ thống (COD, chuyển khoản, phí giao) và plugin ở VANI_INSTALL_PLUGINS';

    public function handle(PluginManager $plugins, PluginDoctor $doctor, PluginLoader $loader): int
    {
        // Trước migrate: release thiếu mã plugin (quên clone vanishop-plugins, ADR-063) phải dừng khi DB đang phục vụ chưa bị đổi.
        $missing = $plugins->runningWithoutSource();
        if ($missing !== []) {
            $this->error('Plugin đang bật nhưng thiếu mã nguồn: '.implode(', ', $missing).'. Clone vanishop-plugins vào custom/plugin, hoặc tắt chúng bằng vani:plugin:disable ở bản còn mã nguồn.');

            return self::FAILURE;
        }

        if (! $this->option('no-migrate') && $this->call('migrate', ['--force' => true]) !== self::SUCCESS) {
            return self::FAILURE;
        }

        try {
            $result = $plugins->installSystem();
            $listed = $plugins->installListed((array) config('vanishop.install.plugins'));
            $result['installed'] = [...$result['installed'], ...$listed['installed']];
        } catch (PluginOperationFailed $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info($result['installed'] === []
            ? 'Plugin hệ thống đã được cài từ trước.'
            : 'Đã cài + bật: '.implode(', ', $result['installed']).'.');

        // Thư mục release mới chưa có cache nạp plugin: tiến trình này và `vani:plugin:doctor` chạy sau không thấy plugin nào.
        // Dựng cache rồi nạp provider chưa nạp (kể cả plugin vừa cài) để doctor thấy implementation của chúng.
        $plugins->rebuildCache();
        $loader->load();

        // Kho mặc định để cửa hàng mới bán được ngay (module Inventory; gọi theo tên lệnh — ring 0 không phụ thuộc Inventory).
        if ($this->getApplication()?->has('vani:inventory:ensure-location')) {
            $this->call('vani:inventory:ensure-location');
        }

        $errors = array_filter($doctor->diagnose(), fn (array $issue): bool => $issue['level'] === PluginDoctor::ERROR);
        foreach ($errors as $issue) {
            $this->warn("[{$issue['plugin']}] {$issue['code']}: {$issue['message']}");
        }

        // Cửa hàng cài từ trước khi có trang `/install` cũng được khoá trang đó ở lần deploy kế tiếp.
        if ($this->laravel->isProduction() && ! InstallState::isOpen()) {
            InstallState::finish();
        }

        $this->line('Tiếp theo: php artisan vani:staff:create-owner');

        return $errors === [] ? self::SUCCESS : self::FAILURE;
    }
}
