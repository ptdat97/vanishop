<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Plugins;

use Composer\Semver\Comparator;
use Modules\Extension\Domain\Plugin\CircularDependency;
use Modules\Extension\Domain\Plugin\DependencyProblem;
use Modules\Extension\Domain\Plugin\DependencyResolver;
use Modules\Extension\Domain\Plugin\PluginBulkAction;
use Modules\Extension\Persistence\Models\PluginRecord;
use Throwable;

final class BulkPluginOperations
{
    public const int MAX_SELECTION = 50;

    public function __construct(
        private readonly ManifestRepository $manifests,
        private readonly DependencyResolver $resolver,
        private readonly PluginManager $plugins,
    ) {}

    /**
     * @param  list<string>  $ids
     * @return array{action: string, completed: list<string>, skipped: list<string>, failed: list<array{id: string, message: string}>}
     */
    public function run(PluginBulkAction $action, array $ids): array
    {
        $selected = [];
        $failed = [];
        $skipped = [];
        $records = PluginRecord::query()->whereKey($ids)->get()->keyBy('id');
        foreach ($ids as $id) {
            $manifest = $this->manifests->find($id);
            if ($manifest === null) {
                $failed[$id] = __('extension::texts.plugin_manager.plugin_plugin_id_not_found', ['plugin_id' => $id]);
            } elseif (! $action->supports($records->get($id)?->status)
                || ($action === PluginBulkAction::Upgrade && Comparator::equalTo($manifest->version, (string) $records->get($id)?->version) && PluginMigrations::pending($manifest) === [])) {
                // Upgrade: đã ở version trong code và hết migration chờ → không có gì để nâng. Manifest cũ hơn bản đã cài để PluginManager báo lỗi.
                $skipped[] = $id;
            } else {
                $selected[$id] = $manifest;
            }
        }

        while (true) {
            try {
                $ordered = $this->resolver->loadOrder($selected);
                break;
            } catch (CircularDependency $exception) {
                // loadOrder includes the path to the cycle. Plugins outside the cycle can still be processed.
                $cycleStart = array_search($exception->cycle[array_key_last($exception->cycle)], $exception->cycle, true);
                foreach (array_slice($exception->cycle, (int) $cycleStart) as $id) {
                    $failed[$id] = $exception->getMessage();
                    unset($selected[$id]);
                }
            }
        }

        $pending = in_array($action, [PluginBulkAction::Disable, PluginBulkAction::Uninstall], true) ? array_reverse($ordered) : $ordered;
        $completed = [];
        do {
            $before = count($completed);
            $retry = [];
            foreach ($pending as $id) {
                if (! $action->supports(PluginRecord::query()->find($id)?->status)) {
                    $skipped[] = $id;
                    unset($failed[$id]);

                    continue;
                }

                try {
                    match ($action) {
                        PluginBulkAction::Install => $this->plugins->install($id),
                        PluginBulkAction::Enable => $this->plugins->enable($id),
                        PluginBulkAction::Disable => $this->plugins->disable($id),
                        PluginBulkAction::Uninstall => $this->plugins->uninstall($id),
                        PluginBulkAction::Upgrade => $this->plugins->upgrade($id),
                    };
                    $completed[] = $id;
                    unset($failed[$id]);
                } catch (PluginAlreadyCurrent) {
                    $skipped[] = $id;
                    unset($failed[$id]);
                } catch (PluginOperationFailed $exception) {
                    $failed[$id] = $exception->getMessage();
                    if ($this->canRetry($action, $exception)) {
                        $retry[] = $id;
                    }
                } catch (Throwable $exception) {
                    report($exception);
                    $failed[$id] = __('extension::texts.plugin_controller.bulk_unexpected_error');
                }
            }
            $pending = $retry;
        } while ($pending !== [] && count($completed) > $before);

        return [
            'action' => $action->value,
            'completed' => $completed,
            'skipped' => $skipped,
            'failed' => array_map(fn (string $id, string $message): array => ['id' => $id, 'message' => $message], array_keys($failed), array_values($failed)),
        ];
    }

    private function canRetry(PluginBulkAction $action, PluginOperationFailed $exception): bool
    {
        // Disable checks can unblock after another selected plugin stops depending on a capability.
        return $action === PluginBulkAction::Disable
            || ($action === PluginBulkAction::Enable && $exception->problems !== []
                && array_all($exception->problems, fn (DependencyProblem $problem): bool => in_array($problem->code, ['inactive_dependency', 'missing_capability'], true)));
    }
}
