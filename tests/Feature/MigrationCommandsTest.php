<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Modules\Extension\Application\Plugins\ManifestRepository;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Application\Plugins\PluginAssets;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Application\Plugins\PluginStateCache;
use Modules\Extension\Domain\Plugin\PluginStatus;
use Modules\Extension\Persistence\Models\PluginRecord;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use RuntimeException;

final class MigrationCommandsTest extends TestCase
{
    private const WAREHOUSE = '2026_11_06_000100_create_plg_warehouse_transfers';

    private string $temporary;

    protected function setUp(): void
    {
        parent::setUp();
        $this->temporary = storage_path('framework/testing/migrations-'.uniqid());
        File::ensureDirectoryExists($this->temporary);
        $this->app->instance(PluginStateCache::class, new PluginStateCache(new Filesystem, $this->temporary.'/cache.php'));
        // Cài/gỡ plugin trong test không đụng tài nguyên đã publish của bản dev (`public/plugins`).
        $this->app->instance(PluginAssets::class, new PluginAssets($this->temporary.'/public'));
        PluginActivation::forgetCache();

        $mysqlDatabase = getenv('VANI_MIGRATION_TEST_DATABASE');
        $connection = $mysqlDatabase === false
            ? [...config('database.connections.sqlite'), 'url' => null, 'database' => ':memory:', 'foreign_key_constraints' => true]
            : [...config('database.connections.mysql'), 'url' => null, 'database' => $mysqlDatabase];
        if ($mysqlDatabase !== false) {
            self::assertMatchesRegularExpression('/^vanishop_migration_test_[a-z0-9_]+$/D', $mysqlDatabase);
        }
        config(['database.connections.migration_test' => $connection]);
        DB::setDefaultConnection('migration_test');
        if ($mysqlDatabase !== false) {
            Schema::dropAllTables();
        }

        $this->app->make(CurrentContext::class)->set(ContextScope::system('migration commands test'));
        $this->command('migrate');
    }

    protected function tearDown(): void
    {
        DB::purge('migration_test');
        PluginActivation::forgetCache();
        File::deleteDirectory($this->temporary);
        parent::tearDown();
    }

    public function test_disabled_plugins_roll_back_before_inventory_and_full_refresh_rebuilds_core(): void
    {
        self::assertTrue(Schema::hasTable('locations'));
        self::assertFalse(Schema::hasTable('plg_warehouse_transfers'));

        $plugins = $this->app->make(PluginManager::class);
        foreach (['vani.warehouse', 'vani.cms', 'vani.wishlist', 'vani.promotion-rules', 'vani.coupon-code'] as $id) {
            $plugins->install($id);
        }
        $ran = $this->ran();
        $plugins->enable('vani.warehouse');
        $plugins->disable('vani.warehouse');
        $plugins->uninstall('vani.wishlist');
        self::assertSame(PluginStatus::Disabled, PluginRecord::query()->findOrFail('vani.warehouse')->status);
        self::assertTrue(Schema::hasTable('plg_wishlist_items'));
        $this->command('migrate');
        self::assertSame($ran, $this->ran());
        self::assertNotEmpty(Schema::getForeignKeys('plg_warehouse_transfers'));

        // Rollback/refresh chạy được kể cả khi cache provider không có plugin nào.
        $this->app->make(PluginStateCache::class)->forget();
        $this->command('migrate:rollback', ['--step' => count($ran)]);
        self::assertSame([], $this->ran());
        self::assertFalse(Schema::hasTable('locations'));

        $this->command('migrate');
        $plugins->install('vani.warehouse');
        self::assertTrue(Schema::hasTable('plg_warehouse_transfers'));
        $this->command('migrate:refresh');
        self::assertTrue(Schema::hasTable('locations'));
        self::assertFalse(Schema::hasTable('plg_warehouse_transfers'));
        self::assertSame(0, PluginRecord::query()->count());
        self::assertSame([], $this->app->make(PluginStateCache::class)->read());
    }

    public function test_stepped_refresh_reapplies_only_the_rolled_back_plugin_migrations(): void
    {
        $directory = $this->warehouseWithPendingMigration();
        $plugins = $this->app->make(PluginManager::class);
        File::move($directory.'/2026_12_06_230000_add_refresh_probe.php', $this->temporary.'/pending.php');
        $plugins->install('vani.warehouse');
        $plugins->enable('vani.warehouse');
        $plugins->disable('vani.warehouse');
        File::move($this->temporary.'/pending.php', $directory.'/2026_12_06_230000_add_refresh_probe.php');

        $this->command('migrate');
        self::assertFalse(Schema::hasColumn('plg_warehouse_transfers', 'refresh_probe'));
        $ran = $this->ran();
        $this->command('migrate:refresh', ['--step' => 1]);

        self::assertSame($ran, $this->ran());
        self::assertSame(PluginStatus::Disabled, PluginRecord::query()->findOrFail('vani.warehouse')->status);
        self::assertTrue(Schema::hasTable('plg_warehouse_transfers'));
        self::assertFalse(Schema::hasColumn('plg_warehouse_transfers', 'refresh_probe'));

        $this->command('migrate:refresh', ['--step' => count($ran)]);
        self::assertTrue(Schema::hasTable('locations'));
        self::assertFalse(Schema::hasTable('plg_warehouse_transfers'));
        self::assertSame(0, PluginRecord::query()->count());
    }

    public function test_missing_migration_stops_a_rollback_or_refresh_before_any_down_runs(): void
    {
        $this->warehouseWithPendingMigration();
        $plugins = $this->app->make(PluginManager::class);
        $plugins->install('vani.warehouse');
        $missing = $this->temporary.'/plugins/Warehouse/Database/migrations/'.self::WAREHOUSE.'.php';
        File::move($missing, $this->temporary.'/missing.php');
        $ran = $this->ran();

        foreach ([['migrate:rollback', []], ['migrate:refresh', []], ['migrate:refresh', ['--step' => 1]]] as [$command, $options]) {
            try {
                Artisan::call($command, $options + ['--force' => true]);
                self::fail('Expected the command to stop on the missing migration.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString(self::WAREHOUSE, $exception->getMessage());
                self::assertSame($ran, $this->ran());
                self::assertTrue(Schema::hasColumn('plg_warehouse_transfers', 'refresh_probe'));
                self::assertTrue(Schema::hasTable('locations'));
            }
        }

        self::assertSame(0, Artisan::call('migrate:fresh', ['--force' => true]));
        self::assertTrue(Schema::hasTable('locations'));
        self::assertFalse(Schema::hasTable('plg_warehouse_transfers'));
        self::assertSame([], $this->app->make(PluginStateCache::class)->read());
    }

    public function test_purge_reverts_all_plugin_batches_and_rejects_older_core_batch(): void
    {
        $directory = $this->warehouseWithPendingMigration();
        $plugins = $this->app->make(PluginManager::class);
        File::move($directory.'/2026_12_06_230000_add_refresh_probe.php', $this->temporary.'/pending.php');
        $plugins->install('vani.warehouse');
        File::move($this->temporary.'/pending.php', $directory.'/2026_12_06_230000_add_refresh_probe.php');
        $this->command('migrate', ['--path' => [$directory], '--realpath' => true]);

        try {
            Artisan::call('migrate:rollback', ['--batch' => 1, '--force' => true]);
            self::fail('Expected the command to reject a batch with newer migrations still applied.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('batch 1', $exception->getMessage());
            self::assertTrue(Schema::hasColumn('plg_warehouse_transfers', 'refresh_probe'));
        }

        try {
            $path = 'modules/Inventory/Persistence/Database/migrations/2026_10_02_000100_create_inventory_tables.php';
            Artisan::call('migrate:reset', ['--path' => [$path], '--force' => true]);
            self::fail('Expected the command to reject a Core-only reset while Warehouse is applied.');
        } catch (RuntimeException $exception) {
            self::assertSame(__('extension::texts.migrations.plugin_dependencies'), $exception->getMessage());
            self::assertTrue(Schema::hasTable('locations'));
        }

        $plugins->uninstall('vani.warehouse', purge: true);
        self::assertFalse(Schema::hasTable('plg_warehouse_transfers'));
        self::assertTrue(Schema::hasTable('locations'));
        self::assertNotContains(self::WAREHOUSE, $this->ran());
        self::assertNotContains('2026_12_06_230000_add_refresh_probe', $this->ran());
    }

    private function warehouseWithPendingMigration(): string
    {
        $root = $this->temporary.'/plugins';
        $directory = $root.'/Warehouse/Database/migrations';
        File::ensureDirectoryExists($directory);
        File::copy(base_path('custom/plugin/Warehouse/vanishop.json'), $root.'/Warehouse/vanishop.json');
        File::copy(base_path('custom/plugin/Warehouse/Database/migrations/'.self::WAREHOUSE.'.php'), $directory.'/'.self::WAREHOUSE.'.php');
        File::put($directory.'/2026_12_06_230000_add_refresh_probe.php', <<<'MIGRATION'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plg_warehouse_transfers', fn (Blueprint $table) => $table->boolean('refresh_probe')->default(false));
    }

    public function down(): void
    {
        Schema::table('plg_warehouse_transfers', fn (Blueprint $table) => $table->dropColumn('refresh_probe'));
    }
};
MIGRATION);
        $this->app->instance(ManifestRepository::class, new ManifestRepository($root));

        return $directory;
    }

    private function command(string $command, array $options = []): void
    {
        self::assertSame(0, Artisan::call($command, $options + ['--force' => true]), Artisan::output());
    }

    /** @return list<string> */
    private function ran(): array
    {
        return $this->app['migrator']->getRepository()->getRan();
    }
}
