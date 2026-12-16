<?php

declare(strict_types=1);

namespace Plugin\VietQr;

use Illuminate\Contracts\Foundation\Application;
use Modules\Extension\PluginServiceProvider;
use Modules\Payment\Contracts\PaymentGateway;
use Modules\Shared\Contracts\Settings;
use Plugin\VietQr\Infrastructure\VietQrGateway;

final class VietQrServiceProvider extends PluginServiceProvider
{
    public const string ID = 'vani.vietqr';

    protected function pluginId(): string
    {
        return self::ID;
    }

    public function register(): void
    {
        $this->mergeConfigFrom($this->pluginPath('Config/vietqr.php'), 'vani.vietqr');

        $this->app->bind(VietQrGateway::class, function (Application $app): VietQrGateway {
            $settings = $app->make(Settings::class);

            return new VietQrGateway(
                account: [
                    'bank_id' => (string) $settings->get(self::ID, 'bank_id', config('vani.vietqr.account.bank_id', '970436')),
                    'account_no' => (string) $settings->get(self::ID, 'account_no', config('vani.vietqr.account.account_no', '')),
                    'account_name' => (string) $settings->get(self::ID, 'account_name', config('vani.vietqr.account.account_name', '')),
                    'template' => (string) $settings->get(self::ID, 'template', config('vani.vietqr.account.template', 'compact2')),
                ],
                secret: (string) $settings->get(self::ID, 'secret', config('vani.vietqr.secret', '')),
                ttlSeconds: (int) $settings->get(self::ID, 'ttl', config('vani.vietqr.ttl', 900)),
            );
        });
    }

    public function boot(): void
    {
        $this->translations($this->pluginPath('Resources/lang'), 'vani-vietqr');
        $this->settings([
            ['key' => 'bank_id', 'label' => 'vani-vietqr::texts.viet_qr_service_provider.bank_id', 'default' => config('vani.vietqr.account.bank_id', '970436'), 'help' => 'vani-vietqr::texts.viet_qr_service_provider.leave_empty_use_default'],
            ['key' => 'account_no', 'label' => 'vani-vietqr::texts.viet_qr_service_provider.account_number', 'default' => config('vani.vietqr.account.account_no', ''), 'help' => 'vani-vietqr::texts.viet_qr_service_provider.leave_empty_use_default'],
            ['key' => 'account_name', 'label' => 'vani-vietqr::texts.viet_qr_service_provider.account_holder', 'default' => config('vani.vietqr.account.account_name', ''), 'help' => 'vani-vietqr::texts.viet_qr_service_provider.leave_empty_use_default'],
            ['key' => 'template', 'label' => 'vani-vietqr::texts.viet_qr_service_provider.qr_template', 'default' => config('vani.vietqr.account.template', 'compact2'), 'help' => 'vani-vietqr::texts.viet_qr_service_provider.leave_empty_use_default'],
            ['key' => 'secret', 'label' => 'vani-vietqr::texts.viet_qr_service_provider.callback_secret', 'type' => 'secret', 'default' => config('vani.vietqr.secret', ''), 'help' => 'vani-vietqr::texts.viet_qr_service_provider.secret_help'],
            ['key' => 'ttl', 'label' => 'vani-vietqr::texts.viet_qr_service_provider.payment_timeout_seconds', 'type' => 'int', 'default' => config('vani.vietqr.ttl', 900), 'help' => 'vani-vietqr::texts.viet_qr_service_provider.leave_empty_use_default', 'rules' => ['min:300']],
        ]);
        $this->contribute(PaymentGateway::TAG, VietQrGateway::class);
    }
}
