<?php

declare(strict_types=1);

namespace Modules\Extension\Tests\Fixtures;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Filesystem\Filesystem;
use Modules\Customer\Events\CustomerRegistered;
use Modules\Extension\Application\Plugins\ManifestRepository;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Application\Plugins\PluginStateCache;
use Modules\Extension\Persistence\Models\PluginRecord;
use Modules\Extension\PluginServiceProvider;
use Modules\Payment\Events\PaymentCaptured;
use Modules\Shared\Context\CurrentContext;

/**
 * Plugin giả cho test: ghi vanishop.json vào thư mục tạm và trỏ Extension tới đó.
 */
final class FixturePlugins
{
    public static function install(array $plugins): string
    {
        $root = self::write($plugins);

        app()->instance(ManifestRepository::class, new ManifestRepository($root));
        app()->instance(PluginStateCache::class, new PluginStateCache(new Filesystem, "{$root}/cache.php"));

        // Chỉ có plugin giả trong thư mục tạm: bỏ bản ghi plugin hệ thống do TestCase bật sẵn.
        PluginRecord::query()->delete();
        PluginActivation::forgetCache();
        app(PluginActivation::class)->flush();

        return $root;
    }

    /**
     * Chỉ ghi manifest vào thư mục tạm.
     *
     * @param  array<string, array<string, mixed>>  $plugins
     */
    public static function write(array $plugins): string
    {
        $root = storage_path('framework/testing/plugins-'.uniqid());
        $files = new Filesystem;

        foreach ($plugins as $directory => $manifest) {
            $files->ensureDirectoryExists("{$root}/{$directory}");
            $files->put("{$root}/{$directory}/vanishop.json", json_encode($manifest + [
                'name' => ['vi' => $manifest['id']],
                'version' => '1.0.0',
                'kind' => 'feature',
                'provider' => GreetingPluginProvider::class,
                'requires' => ['vanishop' => '^0.5'],
            ], JSON_PRETTY_PRINT));
        }

        return $root;
    }

    /**
     * Seeder giả trong `Database/Seeders/` của plugin (namespace theo provider giả) — nạp ngay vì thư mục tạm không
     * nằm trong autoload. `$body` là thân hàm run().
     */
    public static function withSeeder(string $root, string $directory, string $class, string $body, string $parent = '\\Illuminate\\Database\\Seeder'): void
    {
        $files = new Filesystem;
        $files->ensureDirectoryExists("{$root}/{$directory}/Database/Seeders");
        $file = "{$root}/{$directory}/Database/Seeders/{$class}.php";
        $files->put($file, "<?php\n\nnamespace Modules\\Extension\\Tests\\Fixtures\\Database\\Seeders;\n\nfinal class {$class} extends {$parent}\n{\n    public function run(): void\n    {\n        {$body}\n    }\n}\n");
        if (! class_exists("Modules\\Extension\\Tests\\Fixtures\\Database\\Seeders\\{$class}", false)) {
            require $file;
        }
    }

    public static function withMigration(string $root, string $directory): void
    {
        $files = new Filesystem;
        $files->ensureDirectoryExists("{$root}/{$directory}/Database/migrations");
        $files->put("{$root}/{$directory}/Database/migrations/2026_01_01_000000_create_plg_fixture_items.php", <<<'PHP'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plg_fixture_items', fn (Blueprint $table) => $table->id());
    }

    public function down(): void
    {
        Schema::dropIfExists('plg_fixture_items');
    }
};
PHP);
    }
}

/**
 * Provider giả: thêm lời chào qua hook test.greeting.
 */
final class GreetingPluginProvider extends PluginServiceProvider
{
    public static string $id = 'fixture.greeting';

    protected function pluginId(): string
    {
        return self::$id;
    }

    public function boot(): void
    {
        $this->onFilter('test.greeting', fn (string $greeting): string => $greeting.' + '.self::$id);
    }
}

/**
 * Provider giả có mặt trên storefront (slot `vani.storefront.*`) và công khai hai cài đặt (G19); khoá `secret` khai
 * công khai cũng không được trả ra.
 */
final class StorefrontFeaturePluginProvider extends PluginServiceProvider
{
    protected function pluginId(): string
    {
        return 'fixture.storefront';
    }

    public function boot(): void
    {
        $this->settings([
            ['key' => 'title', 'label' => 'Tiêu đề', 'default' => 'Đã xem'],
            ['key' => 'limit', 'label' => 'Số lượng', 'type' => 'int', 'default' => 6],
            ['key' => 'token', 'label' => 'Khoá', 'type' => 'secret'],
            ['key' => 'internal', 'label' => 'Nội bộ', 'type' => 'bool', 'default' => true],
        ]);
        $this->storefrontSettings(['title', 'limit', 'token']);
        $this->onSlot('vani.storefront.pdp.badges', fn (): null => null);
        $this->storefrontToast('viewed', 'storefront::messages.voucher_applied', 'info', 5000);
        $this->contentSources(['https://*.tags.example.com'], ['https://collect.example.com']);
    }
}

/**
 * Extension point giả: Core đăng ký implementation mặc định bằng `Extensions::tag()`,
 * plugin đóng góp bằng `PluginServiceProvider::contribute()`.
 */
interface FixtureExtension
{
    public function code(): string;
}

final class FixtureCoreExtension implements FixtureExtension
{
    public function code(): string
    {
        return 'fixture.core';
    }
}

final class FixturePluginExtension implements FixtureExtension
{
    public function code(): string
    {
        return 'fixture.plugin';
    }
}

/**
 * Provider giả: đóng góp implementation cho `ContributingPluginProvider::TAG` (tag giả của Core).
 */
final class ContributingPluginProvider extends PluginServiceProvider
{
    public const string TAG = 'test.scoped_extensions';

    protected function pluginId(): string
    {
        return 'fixture.extensions';
    }

    public function boot(): void
    {
        $this->contribute(self::TAG, FixturePluginExtension::class);
    }
}

/**
 * Plugin nghe domain event qua onEvent(): ghi lại event nhận được và phạm vi brand lúc chạy.
 */
final class EventListeningPluginProvider extends PluginServiceProvider
{
    /** @var list<array{event: string, actor: string}> */
    public static array $received = [];

    public static bool $explode = false;

    protected function pluginId(): string
    {
        return 'fixture.events';
    }

    public function boot(): void
    {
        $record = function (object $event): void {
            if (self::$explode) {
                throw new \RuntimeException('plugin listener lỗi');
            }
            self::$received[] = ['event' => $event::class, 'actor' => app(CurrentContext::class)->actor()->type->value];
        };

        $this->onEvent(PaymentCaptured::class, $record);
        $this->onEvent(CustomerRegistered::class, $record);
    }
}

final class SchedulingPluginProvider extends PluginServiceProvider
{
    protected function pluginId(): string
    {
        return 'fixture.scheduling';
    }

    public function boot(): void
    {
        $this->schedule(fn (Schedule $schedule) => $schedule->command('inspire')->hourly());
    }
}
