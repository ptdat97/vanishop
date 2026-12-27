<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Schema;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Persistence\Models\PluginRecord;
use Tests\RunsMigrationCommands;

/** Migration của plugin tuỳ chọn thật đi tới, đi lùi được cùng Core (cơ chế chung: tests/Feature/MigrationCommandsTest). */
final class OptionalPluginMigrationsTest extends TestCase
{
    use RunsMigrationCommands;

    public function test_real_plugins_roll_back_with_core_and_can_be_installed_again(): void
    {
        $plugins = $this->app->make(PluginManager::class);
        foreach (['vani.warehouse', 'vani.cms', 'vani.wishlist', 'vani.promotion-rules', 'vani.coupon-code'] as $id) {
            $plugins->install($id);
        }
        $plugins->uninstall('vani.wishlist');
        self::assertTrue(Schema::hasTable('plg_wishlist_items'));
        self::assertNotEmpty(Schema::getForeignKeys('plg_warehouse_transfers'));

        $this->command('migrate:rollback', ['--step' => count($this->ran())]);
        self::assertSame([], $this->ran());
        self::assertFalse(Schema::hasTable('locations'));

        $this->command('migrate');
        $plugins->install('vani.warehouse');
        self::assertTrue(Schema::hasTable('plg_warehouse_transfers'));
        $this->command('migrate:refresh');
        self::assertFalse(Schema::hasTable('plg_warehouse_transfers'));
        self::assertSame(0, PluginRecord::query()->count());
    }
}
