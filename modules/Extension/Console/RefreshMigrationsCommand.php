<?php

declare(strict_types=1);

namespace Modules\Extension\Console;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Console\Migrations\RefreshCommand;
use Illuminate\Database\Events\DatabaseRefreshed;
use Illuminate\Support\Facades\Schema;
use Modules\Extension\Application\PluginMigrator;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'migrate:refresh')]
final class RefreshMigrationsCommand extends RefreshCommand
{
    public function handle(): int
    {
        $steps = (int) $this->option('step');
        if ($steps <= 0 || $this->option('path')) {
            return parent::handle();
        }

        if ($this->isProhibited() || ! $this->confirmToProceed()) {
            return self::FAILURE;
        }

        $database = $this->option('database');
        $migrator = $this->laravel->make(PluginMigrator::class);
        $pluginFiles = $migrator->usingConnection($database, fn (): ?array => $migrator->repositoryExists() ? $migrator->pluginFilesToRefresh($steps) : null);
        $options = array_filter(['--database' => $database, '--force' => true]);

        if ($pluginFiles !== null && $this->call('migrate:rollback', $options + ['--step' => $steps]) !== self::SUCCESS) {
            return self::FAILURE;
        }
        if ($pluginFiles && ! $migrator->usingConnection($database, fn (): bool => Schema::hasTable('plugins'))) {
            $pluginFiles = [];
        }
        if ($this->call('migrate', $options) !== self::SUCCESS) {
            return self::FAILURE;
        }

        foreach ($pluginFiles ?? [] as $file) {
            if ($this->call('migrate', $options + ['--path' => [$file], '--realpath' => true]) !== self::SUCCESS) {
                return self::FAILURE;
            }
        }

        $this->laravel->make(Dispatcher::class)->dispatch(new DatabaseRefreshed($database, $this->needsSeeding()));
        if ($this->needsSeeding()) {
            $this->runSeeder($database);
        }

        return self::SUCCESS;
    }
}
