<?php

declare(strict_types=1);

namespace Plugin\Workflow;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Customer\Events\CustomerAnonymized;
use Modules\Customer\Events\CustomerMerged;
use Modules\Extension\PluginServiceProvider;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Shared\Contracts\Data\OperationTask;
use Plugin\Workflow\Application\EventListeners;
use Plugin\Workflow\Application\NotificationTypes;
use Plugin\Workflow\Console\PruneRunsCommand;
use Plugin\Workflow\Console\RunDueCommand;

/**
 * Tự động hoá theo sự kiện (spec docs/05-plugin/specs/workflow.md): luật "Khi · Nếu · Thì" trên event Core, chạy nền
 * trên hàng đợi `low`; bước Chờ lưu hạn trong DB, lịch mỗi phút nhận lượt đến hạn.
 */
final class WorkflowServiceProvider extends PluginServiceProvider
{
    public const string ID = 'vani.workflow';

    protected function pluginId(): string
    {
        return self::ID;
    }

    public function boot(): void
    {
        $this->translations($this->pluginPath('Resources/lang'), 'vani-workflow');
        $this->permissions([
            'workflow.view' => 'vani-workflow::texts.permission_view',
            'workflow.manage' => 'vani-workflow::texts.permission_manage',
        ], [PermissionRegistry::PRESET_MARKETING]);

        $this->adminMenu('workflow', 'vani-workflow::texts.menu', 'admin.plugins.vani-workflow.index', 'workflow.view', 260, group: 'marketing');
        $this->adminMenuTab('workflow', 'rules', 'vani-workflow::texts.tabs.rules', 'admin.plugins.vani-workflow.index', 'workflow.view', 10);
        $this->adminMenuTab('workflow', 'runs', 'vani-workflow::texts.tabs.runs', 'admin.plugins.vani-workflow.runs.index', 'workflow.view', 20);
        $this->adminRoutes($this->pluginPath('Http/routes/admin.php'));
        $this->adminPages('Workflow', $this->pluginPath('Resources/js/Pages'));

        foreach (array_keys(EventListeners::TRIGGERS) as $event) {
            $this->onEvent($event, [EventListeners::class, 'handle']);
        }
        $this->onEvent(CustomerAnonymized::class, [EventListeners::class, 'anonymized']);
        $this->onEvent(CustomerMerged::class, [EventListeners::class, 'merged']);

        // Mỗi bước "Gửi tin" là một loại tin của Core (spec §7.4).
        $this->app->make(NotificationTypes::class)->defineAll();

        if ($this->app->runningInConsole()) {
            $this->commands([RunDueCommand::class, PruneRunsCommand::class]);
        }
        $this->schedule(function (Schedule $schedule): void {
            $schedule->command('vani:workflow:run-due')->everyMinute()->withoutOverlapping(5);
            $schedule->command('vani:workflow:prune')->dailyAt('04:40')->onOneServer();
        });
        $this->operationTasks([
            new OperationTask('workflow.run-due', 'vani:workflow:run-due', 'vani-workflow::texts.operations.run_due.label', 'vani-workflow::texts.operations.run_due.description', OperationTask::INTEGRATION),
            new OperationTask('workflow.prune', 'vani:workflow:prune', 'vani-workflow::texts.operations.prune.label', 'vani-workflow::texts.operations.prune.description', OperationTask::CLEANUP, run: OperationTask::RUN_NOW),
        ]);
    }
}
