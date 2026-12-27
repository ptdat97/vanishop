<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Application\Plugins\PluginAssets;
use Modules\Extension\Application\Plugins\PluginStateCache;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

/**
 * Chạy lệnh migrate thật trên một database riêng: SQLite trong bộ nhớ, hoặc MySQL đặt ở `VANI_MIGRATION_TEST_DATABASE`.
 */
trait RunsMigrationCommands
{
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
