<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Modules\Extension\Application\Plugins\ManifestRepository;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Application\Plugins\PluginStateCache;
use Modules\Extension\Domain\Plugin\PluginStatus;
use Modules\Extension\Persistence\Models\PluginRecord;
use Modules\Extension\PluginServiceProvider;
use RuntimeException;
use Tests\RunsMigrationCommands;

final class MigrationCommandsTest extends TestCase
{
    use RunsMigrationCommands;

    private const MIGRATION = '2026_11_06_000100_create_plg_fixture_transfers';

    public function test_disabled_plugins_roll_back_before_inventory_and_full_refresh_rebuilds_core(): void
    {
        self::assertTrue(Schema::hasTable('locations'));
        self::assertFalse(Schema::hasTable('plg_fixture_transfers'));

        $this->fixturePlugin();
        $plugins = $this->app->make(PluginManager::class);
        foreach (['fixture.transfers', 'vani.cms', 'vani.storefront-extras'] as $id) {
            $plugins->install($id);
        }
        $ran = $this->ran();
        $plugins->enable('fixture.transfers');
        $plugins->disable('fixture.transfers');
        $plugins->uninstall('vani.cms');
        self::assertSame(PluginStatus::Disabled, PluginRecord::query()->findOrFail('fixture.transfers')->status);
        self::assertTrue(Schema::hasTable('plg_cms_pages'));
        $this->command('migrate');
        self::assertSame($ran, $this->ran());
        self::assertNotEmpty(Schema::getForeignKeys('plg_fixture_transfers'));

        // Rollback/refresh chạy được kể cả khi cache provider không có plugin nào.
        $this->app->make(PluginStateCache::class)->forget();
        $this->command('migrate:rollback', ['--step' => count($ran)]);
        self::assertSame([], $this->ran());
        self::assertFalse(Schema::hasTable('locations'));

        $this->command('migrate');
        $plugins->install('fixture.transfers');
        self::assertTrue(Schema::hasTable('plg_fixture_transfers'));
        $this->command('migrate:refresh');
        self::assertTrue(Schema::hasTable('locations'));
        self::assertFalse(Schema::hasTable('plg_fixture_transfers'));
        self::assertSame(0, PluginRecord::query()->count());
        self::assertSame([], $this->app->make(PluginStateCache::class)->read());
    }

    public function test_stepped_refresh_reapplies_only_the_rolled_back_plugin_migrations(): void
    {
        $directory = $this->pluginWithPendingMigration();
        $plugins = $this->app->make(PluginManager::class);
        File::move($directory.'/2026_12_06_230000_add_refresh_probe.php', $this->temporary.'/pending.php');
        $plugins->install('fixture.transfers');
        $plugins->enable('fixture.transfers');
        $plugins->disable('fixture.transfers');
        File::move($this->temporary.'/pending.php', $directory.'/2026_12_06_230000_add_refresh_probe.php');

        $this->command('migrate');
        self::assertFalse(Schema::hasColumn('plg_fixture_transfers', 'refresh_probe'));
        $ran = $this->ran();
        $this->command('migrate:refresh', ['--step' => 1]);

        self::assertSame($ran, $this->ran());
        self::assertSame(PluginStatus::Disabled, PluginRecord::query()->findOrFail('fixture.transfers')->status);
        self::assertTrue(Schema::hasTable('plg_fixture_transfers'));
        self::assertFalse(Schema::hasColumn('plg_fixture_transfers', 'refresh_probe'));

        $this->command('migrate:refresh', ['--step' => count($ran)]);
        self::assertTrue(Schema::hasTable('locations'));
        self::assertFalse(Schema::hasTable('plg_fixture_transfers'));
        self::assertSame(0, PluginRecord::query()->count());
    }

    public function test_missing_migration_stops_a_rollback_or_refresh_before_any_down_runs(): void
    {
        $this->pluginWithPendingMigration();
        $plugins = $this->app->make(PluginManager::class);
        $plugins->install('fixture.transfers');
        $missing = $this->temporary.'/plugins/Transfers/Database/migrations/'.self::MIGRATION.'.php';
        File::move($missing, $this->temporary.'/missing.php');
        $ran = $this->ran();

        foreach ([['migrate:rollback', []], ['migrate:refresh', []], ['migrate:refresh', ['--step' => 1]]] as [$command, $options]) {
            try {
                Artisan::call($command, $options + ['--force' => true]);
                self::fail('Expected the command to stop on the missing migration.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString(self::MIGRATION, $exception->getMessage());
                self::assertSame($ran, $this->ran());
                self::assertTrue(Schema::hasColumn('plg_fixture_transfers', 'refresh_probe'));
                self::assertTrue(Schema::hasTable('locations'));
            }
        }

        self::assertSame(0, Artisan::call('migrate:fresh', ['--force' => true]));
        self::assertTrue(Schema::hasTable('locations'));
        self::assertFalse(Schema::hasTable('plg_fixture_transfers'));
        self::assertSame([], $this->app->make(PluginStateCache::class)->read());
    }

    public function test_purge_reverts_all_plugin_batches_and_rejects_older_core_batch(): void
    {
        $directory = $this->pluginWithPendingMigration();
        $plugins = $this->app->make(PluginManager::class);
        File::move($directory.'/2026_12_06_230000_add_refresh_probe.php', $this->temporary.'/pending.php');
        $plugins->install('fixture.transfers');
        File::move($this->temporary.'/pending.php', $directory.'/2026_12_06_230000_add_refresh_probe.php');
        $this->command('migrate', ['--path' => [$directory], '--realpath' => true]);

        try {
            Artisan::call('migrate:rollback', ['--batch' => 1, '--force' => true]);
            self::fail('Expected the command to reject a batch with newer migrations still applied.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('batch 1', $exception->getMessage());
            self::assertTrue(Schema::hasColumn('plg_fixture_transfers', 'refresh_probe'));
        }

        try {
            $path = 'modules/Inventory/Persistence/Database/migrations/2026_10_02_000100_create_inventory_tables.php';
            Artisan::call('migrate:reset', ['--path' => [$path], '--force' => true]);
            self::fail('Expected the command to reject a Core-only reset while the plugin is applied.');
        } catch (RuntimeException $exception) {
            self::assertSame(__('extension::texts.migrations.plugin_dependencies'), $exception->getMessage());
            self::assertTrue(Schema::hasTable('locations'));
        }

        $plugins->uninstall('fixture.transfers', purge: true);
        self::assertFalse(Schema::hasTable('plg_fixture_transfers'));
        self::assertTrue(Schema::hasTable('locations'));
        self::assertNotContains(self::MIGRATION, $this->ran());
        self::assertNotContains('2026_12_06_230000_add_refresh_probe', $this->ran());
    }

    private function pluginWithPendingMigration(): string
    {
        $directory = $this->fixturePlugin();
        File::put($directory.'/2026_12_06_230000_add_refresh_probe.php', <<<'MIGRATION'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plg_fixture_transfers', fn (Blueprint $table) => $table->boolean('refresh_probe')->default(false));
    }

    public function down(): void
    {
        Schema::table('plg_fixture_transfers', fn (Blueprint $table) => $table->dropColumn('refresh_probe'));
    }
};
MIGRATION);

        return $directory;
    }

    /** Plugin giả có bảng tham chiếu bảng của Core, đứng cạnh plugin hệ thống. Trả về thư mục migration. */
    private function fixturePlugin(): string
    {
        $root = $this->temporary.'/plugins';
        $directory = $root.'/Transfers/Database/migrations';
        File::ensureDirectoryExists($directory);
        File::put($root.'/Transfers/vanishop.json', (string) json_encode([
            'id' => 'fixture.transfers', 'name' => ['vi' => 'Chuyển kho giả'], 'version' => '1.0.0', 'kind' => 'feature',
            'provider' => FixtureTransfersProvider::class, 'requires' => ['vanishop' => '^0.5'],
        ]));
        File::put($directory.'/'.self::MIGRATION.'.php', <<<'MIGRATION'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plg_fixture_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('from_location_id')->constrained('locations')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plg_fixture_transfers');
    }
};
MIGRATION);
        $this->app->instance(ManifestRepository::class, new ManifestRepository(base_path('custom/plugin-base'), $root));

        return $directory;
    }
}

final class FixtureTransfersProvider extends PluginServiceProvider
{
    protected function pluginId(): string
    {
        return 'fixture.transfers';
    }
}
