<?php

declare(strict_types=1);

namespace Plugin\ZaloZns;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Customer\Contracts\OtpSender;
use Modules\Extension\Contracts\PluginHealthCheck;
use Modules\Extension\PluginServiceProvider;
use Modules\Notification\Contracts\NotificationChannel;
use Modules\Shared\Contracts\Data\OperationTask;
use Plugin\ZaloZns\Authentication\ZnsOtpSender;
use Plugin\ZaloZns\Connection\ZaloHealthCheck;
use Plugin\ZaloZns\Console\SyncCommand;
use Plugin\ZaloZns\Messaging\ZnsChannel;
use Plugin\ZaloZns\Persistence\Message;

/**
 * Zalo (README.md): `Connection` nối Official Account, `Messaging` gửi tin giao dịch, `Authentication` gửi mã xác thực. Hai phần sau
 * dùng chung kết nối nhưng bật tắt riêng.
 */
final class ZaloZnsServiceProvider extends PluginServiceProvider
{
    public const string ID = 'vani.zalo-zns';

    protected function pluginId(): string
    {
        return self::ID;
    }

    public function boot(): void
    {
        $this->translations($this->pluginPath('Resources/lang'), 'vani-zalo-zns');
        $this->permissions(['zalo_zns.manage' => 'vani-zalo-zns::texts.permission_manage']);
        $this->settings([
            ['key' => 'app_id', 'label' => 'vani-zalo-zns::texts.settings.app_id', 'default' => '', 'help' => 'vani-zalo-zns::texts.settings.app_id_help'],
            ['key' => 'app_secret', 'label' => 'vani-zalo-zns::texts.settings.app_secret', 'type' => 'secret', 'default' => '', 'help' => 'vani-zalo-zns::texts.settings.app_secret_help'],
            ['key' => 'webhook_secret', 'label' => 'vani-zalo-zns::texts.settings.webhook_secret', 'type' => 'secret', 'default' => '', 'help' => 'vani-zalo-zns::texts.settings.webhook_secret_help'],
            ['key' => 'mode', 'label' => 'vani-zalo-zns::texts.settings.mode', 'type' => 'select', 'default' => 'production', 'options' => [
                'production' => 'vani-zalo-zns::texts.settings.production',
                'development' => 'vani-zalo-zns::texts.settings.development',
            ], 'help' => 'vani-zalo-zns::texts.settings.mode_help'],
            ['key' => 'otp_enabled', 'label' => 'vani-zalo-zns::texts.settings.otp_enabled', 'type' => 'bool', 'default' => false, 'help' => 'vani-zalo-zns::texts.settings.otp_enabled_help'],
            ['key' => 'otp_template_id', 'label' => 'vani-zalo-zns::texts.settings.otp_template_id', 'default' => '', 'help' => 'vani-zalo-zns::texts.settings.otp_template_id_help'],
        ]);
        $this->contribute(PluginHealthCheck::TAG, ZaloHealthCheck::class);
        $this->contribute(NotificationChannel::TAG, ZnsChannel::class);
        $this->contribute(OtpSender::TAG, ZnsOtpSender::class);

        $this->webhookRoutes($this->pluginPath('Http/routes/webhook.php'));
        $this->adminRoutes($this->pluginPath('Http/routes/admin.php'));
        $this->adminPages('ZaloZns', $this->pluginPath('Resources/js/Pages'));
        $this->adminMenu('zalo-zns', 'vani-zalo-zns::texts.menu', 'admin.plugins.vani-zalo-zns.index', 'zalo_zns.manage', 300, group: 'system');

        $this->prunableModels([Message::class]);
        if ($this->app->runningInConsole()) {
            $this->commands([SyncCommand::class]);
        }
        $this->schedule(fn (Schedule $schedule) => $schedule->command('vani:zalo-zns:sync')->dailyAt('04:20')->withoutOverlapping()->onOneServer());
        $this->operationTasks([
            new OperationTask('zalo-zns.sync', 'vani:zalo-zns:sync', 'vani-zalo-zns::texts.operations.sync.label', 'vani-zalo-zns::texts.operations.sync.description', OperationTask::INTEGRATION),
        ]);
    }
}
