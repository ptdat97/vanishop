<?php

declare(strict_types=1);

namespace Modules\Extension\Application;

use Closure;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Migrations\MigrationRepositoryInterface;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Arr;
use RuntimeException;

/**
 * Laravel tiếp tục quản lý batch và chạy migration. Chỉ discovery khi rollback cần biết cả plugin không được nạp.
 */
final class PluginMigrator extends Migrator
{
    /** @var list<string> */
    private array $pluginPaths = [];

    /** @param Closure(): list<string> $discoverPluginPaths */
    public function __construct(
        MigrationRepositoryInterface $repository,
        ConnectionResolverInterface $resolver,
        Filesystem $files,
        Dispatcher $dispatcher,
        private readonly Closure $discoverPluginPaths,
        private readonly string $defaultPath,
    ) {
        parent::__construct($repository, $resolver, $files, $dispatcher);
    }

    public function pluginPath(string $path): void
    {
        $this->pluginPaths[] = $path;
    }

    /**
     * Các migration plugin sẽ bị rollback bởi refresh --step, theo thứ tự áp dụng ban đầu.
     *
     * @return list<string>
     */
    public function pluginFilesToRefresh(int $steps): array
    {
        $files = $this->pluginFiles();
        $names = array_column(array_reverse($this->getRepository()->getMigrations($steps)), 'migration');

        return array_values(array_filter(array_map(fn (string $name): ?string => $files[$name] ?? null, $names)));
    }

    /**
     * @param  array<object{migration: string, batch?: int}>  $migrations
     * @param  list<string>|string  $paths
     * @param  array<string, mixed>  $options
     * @return list<string>
     */
    protected function rollbackMigrations(array $migrations, mixed $paths, array $options): array
    {
        $paths = Arr::wrap($paths);
        $defaultPaths = [...$this->paths(), $this->defaultPath];
        $scoped = $paths !== [] && $paths !== $defaultPaths;
        $pluginFiles = $this->pluginFiles();
        $available = $this->getMigrationFiles([...$defaultPaths, ...$paths]) + $pluginFiles;
        $available = array_filter($available, static fn (string $file): bool => is_file($file) && is_readable($file));
        $applied = $this->getRepository()->getRan();
        $missing = array_diff($applied, array_keys($available));

        if ($missing !== []) {
            throw new RuntimeException(__('extension::texts.migrations.missing', ['names' => implode(', ', $missing)]));
        }

        if (($batch = (int) ($options['batch'] ?? 0)) > 0 && ($this->getRepository()->getLast()[0]->batch ?? $batch) > $batch) {
            throw new RuntimeException(__('extension::texts.migrations.newer_batch', ['batch' => $batch]));
        }

        if ($scoped) {
            $selected = $this->getMigrationFiles($paths);
            $migrations = array_values(array_filter($migrations, fn (object $migration): bool => isset($selected[$migration->migration])));
            $this->assertScopedCoreOrder($applied, array_column($migrations, 'migration'), $pluginFiles);
        }

        return parent::rollbackMigrations($migrations, array_map(fn (object $migration): string => $available[$migration->migration], $migrations), $options);
    }

    /**
     * @param  list<string>  $applied
     * @param  list<string>  $selected
     * @param  array<string, string>  $pluginFiles
     */
    private function assertScopedCoreOrder(array $applied, array $selected, array $pluginFiles): void
    {
        $selected = array_fill_keys($selected, true);
        $core = array_diff_key($selected, $pluginFiles);
        $remainingPlugins = array_diff_key($pluginFiles, $selected);
        $removingCore = false;
        foreach ($applied as $name) {
            $removingCore = $removingCore || isset($core[$name]);
            if ($removingCore && isset($remainingPlugins[$name])) {
                throw new RuntimeException(__('extension::texts.migrations.plugin_dependencies'));
            }
        }
    }

    /** @return array<string, string> */
    private function pluginFiles(): array
    {
        return $this->getMigrationFiles(array_unique([...($this->discoverPluginPaths)(), ...$this->pluginPaths]));
    }
}
