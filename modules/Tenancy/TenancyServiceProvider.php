<?php

declare(strict_types=1);

namespace Modules\Tenancy;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Support\Facades\Event;
use Modules\Shared\Support\ModuleServiceProvider;
use Modules\Shared\Support\StorefrontOrigin;
use Modules\Tenancy\Application\DatabaseSettings;
use Modules\Tenancy\Application\EloquentLegalEntityDirectory;
use Modules\Tenancy\Application\SettingDefinitions;
use Modules\Tenancy\Application\StoreTimezone;
use Modules\Tenancy\Contracts\LegalEntityDirectory;
use Modules\Tenancy\Contracts\Settings;

final class TenancyServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Tenancy';
    }

    public function register(): void
    {
        $this->app->bind(LegalEntityDirectory::class, EloquentLegalEntityDirectory::class);
        // Định nghĩa sống suốt tiến trình; giá trị nạp một lần mỗi request/job (scoped).
        $this->app->singleton(SettingDefinitions::class);
        $this->app->scoped(Settings::class, DatabaseSettings::class);
        $this->app->scoped(StorefrontOrigin::class, fn (): StorefrontOrigin => new StorefrontOrigin(
            fn (string $key, mixed $default): mixed => $this->app->make(Settings::class)->explicit('core')[$key] ?? $default,
        ));
    }

    public function boot(): void
    {
        $this->bootModuleResources();
        // Migration có thể sửa thẳng bảng `settings` — bỏ cache cài đặt.
        Event::listen(MigrationsEnded::class, fn () => DatabaseSettings::invalidate($this->app->make(Cache::class)));
        StoreTimezone::register($this->app, $this->app->make(Settings::class));
    }
}
