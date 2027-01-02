<?php

declare(strict_types=1);

namespace Modules\Customer;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Auth\PasswordBrokerFactory;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;
use Modules\Customer\Application\AccountEmails;
use Modules\Customer\Application\AuthService;
use Modules\Customer\Application\ConsentService;
use Modules\Customer\Application\CustomerAccountService;
use Modules\Customer\Application\CustomerAdminSearch;
use Modules\Customer\Application\CustomerApiSignInService;
use Modules\Customer\Application\CustomerDirectoryService;
use Modules\Customer\Application\CustomerNoteService;
use Modules\Customer\Application\CustomerNotesPersonalData;
use Modules\Customer\Application\CustomerSegmentService;
use Modules\Customer\Application\CustomerService;
use Modules\Customer\Application\CustomerSessionService;
use Modules\Customer\Application\Listeners\OrderCustomerNotesPanel;
use Modules\Customer\Application\Listeners\RefreshCustomerStats;
use Modules\Customer\Application\Listeners\RememberPreferredLocale;
use Modules\Customer\Application\OtpSenders\EmailOtpSender;
use Modules\Customer\Application\OtpSenders\LogOtpSender;
use Modules\Customer\Application\OtpService;
use Modules\Customer\Application\RegistrationConsents;
use Modules\Customer\Application\SharedCustomerViewAuthorizer;
use Modules\Customer\Console\ReplayProfileEventsCommand;
use Modules\Customer\Contracts\CustomerAccounts;
use Modules\Customer\Contracts\CustomerApiSignIn;
use Modules\Customer\Contracts\CustomerDirectory;
use Modules\Customer\Contracts\CustomerNotes;
use Modules\Customer\Contracts\Customers;
use Modules\Customer\Contracts\CustomerSegments;
use Modules\Customer\Contracts\CustomerSessions;
use Modules\Customer\Contracts\PersonalDataProvider;
use Modules\Customer\Http\Middleware\AuthenticateCustomer;
use Modules\Customer\Http\Middleware\CustomerSession;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Customer\Persistence\Models\CustomerAccessToken;
use Modules\Extension\Contracts\AdminScreen;
use Modules\Extension\Contracts\AdminSearchProvider;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\Contracts\Requirement;
use Modules\Extension\Facades\Hook;
use Modules\Identity\Contracts\AdminNavigation;
use Modules\Identity\Contracts\AuditSubjects;
use Modules\Identity\Contracts\Authorizer;
use Modules\Identity\Contracts\Data\AuditSubject;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Ordering\Contracts\Data\OrderDetail;
use Modules\Ordering\Events\OrderAmountChanged;
use Modules\Ordering\Events\OrderCancelled;
use Modules\Ordering\Events\OrderLinesCancelled;
use Modules\Ordering\Events\OrderPlaced;
use Modules\Pricing\Contracts\CustomerGroupDirectory;
use Modules\Shared\Contracts\Data\OperationTask;
use Modules\Shared\Contracts\Data\SettingDefinition;
use Modules\Shared\Contracts\Data\SettingGroup;
use Modules\Shared\Contracts\OperationTasks;
use Modules\Shared\Contracts\OtpSender;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Http\RateLimits;
use Modules\Shared\Support\ModuleServiceProvider;

/**
 * Khách hàng hợp nhất toàn Owner ("Vani ID"): hồ sơ, xác thực, sổ địa chỉ, consent, merge, ẩn danh hoá.
 *
 * @see docs/03-domains/customer.md
 */
final class CustomerServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Customer';
    }

    public function register(): void
    {
        $this->app->bind(Customers::class, CustomerService::class);
        $this->app->extend(Authorizer::class, fn (Authorizer $roles, Application $app): Authorizer => new SharedCustomerViewAuthorizer($roles, $app->make(Settings::class)));
        $this->app->bind(CustomerDirectory::class, CustomerDirectoryService::class);
        // Màn hình Admin của module mở cho plugin thêm form/cột/lọc/thao tác/tab (ADR-030).
        $this->app->make(AdminScreen::class)->declareResource('customer');
        // Phân khúc khách: một instance mỗi request (cache nhóm khách khi tính giá nhiều lần).
        $this->app->scoped(CustomerSegmentService::class);
        $this->app->alias(CustomerSegmentService::class, CustomerSegments::class);
        // EP v3 X6: ghi chú CSKH theo khách.
        $this->app->bind(CustomerNotes::class, CustomerNoteService::class);
        $this->app->bind(CustomerGroupDirectory::class, fn (Application $app): CustomerGroupDirectory => $app->make(CustomerSegmentService::class));
        $this->app->bind(CustomerSessions::class, CustomerSessionService::class);
        $this->app->bind(CustomerAccounts::class, CustomerAccountService::class);
        $this->app->bind(AuthService::class, fn (Application $app): AuthService => new AuthService(
            $app->make(OtpService::class), $app->make(CustomerService::class), $app->make(AccountEmails::class), $app->make(ConsentService::class),
            $app->make(Settings::class), $app->make(PasswordBrokerFactory::class), $app->make(RegistrationConsents::class),
            (int) config('vanishop.customer.token_ttl_days', 90),
            (int) config('vanishop.customer.email_auth.verify_ttl_hours', 24),
        ));
        $this->app->bind(CustomerApiSignIn::class, CustomerApiSignInService::class);
        $this->app->bind(LogOtpSender::class, fn (): LogOtpSender => new LogOtpSender((bool) config('vanishop.customer.otp.log_sender', false)));
        $this->app->make(Extensions::class)->tag([EmailOtpSender::class, LogOtpSender::class], OtpSender::TAG);
        $this->app->make(Extensions::class)->requires(OtpSender::TAG, Requirement::AtLeastOne, 'customer::texts.customer_service_provider.otp_delivery_channel');
    }

    public function boot(PermissionRegistry $permissions, AdminNavigation $navigation, Router $router): void
    {
        // Nhật ký thao tác: mã và link của đối tượng.
        $this->app->make(AuditSubjects::class)->define(new AuditSubject('customer', 'admin.customers.show', 'customers.view', fn () => Customer::query(), routeKey: 'public_id'));
        $this->app->make(Extensions::class)->tag([CustomerAdminSearch::class], AdminSearchProvider::TAG);
        $this->app->make(Extensions::class)->tag([CustomerNotesPersonalData::class], PersonalDataProvider::TAG);
        // Xác minh khi khách tự đăng ký (0.5.114): Admin → Cài đặt → Bán hàng & thuế.
        $this->app->make(Settings::class)->define(new SettingDefinition(
            'core', AuthService::VERIFICATION_SETTING, 'customer::texts.registration_verification.label', 'select', AuthService::VERIFY_EMAIL,
            options: [
                AuthService::VERIFY_NONE => 'customer::texts.registration_verification.none',
                AuthService::VERIFY_EMAIL => 'customer::texts.registration_verification.email',
                AuthService::VERIFY_OTP => 'customer::texts.registration_verification.otp',
            ],
            help: 'customer::texts.registration_verification.help',
            group: SettingGroup::Sales,
        ));
        $this->app->make(Settings::class)->define(new SettingDefinition(
            'core', AuthService::PHONE_LOGIN_SETTING, 'customer::texts.phone_login.label', 'bool', false,
            help: 'customer::texts.phone_login.help', group: SettingGroup::Sales,
        ));
        // Bật là cấp quyền cho mọi nhân viên nên cần quyền quản lý nhân viên, không chỉ quyền của nhóm cài đặt.
        $this->app->make(Settings::class)->define(new SettingDefinition(
            'core', SharedCustomerViewAuthorizer::SETTING, 'customer::texts.staff_view_all.label', 'bool', false,
            help: 'customer::texts.staff_view_all.help', group: SettingGroup::Sales, permission: 'staff.manage',
        ));
        $permissions->register('customers.view', 'customer::texts.customer_service_provider.view_customers_owner_level', [PermissionRegistry::PRESET_ORDER_OPS, PermissionRegistry::PRESET_MARKETING, PermissionRegistry::PRESET_ANALYST]);
        $permissions->register('customers.merge', 'customer::texts.customer_service_provider.merge_duplicate_customers', [PermissionRegistry::PRESET_ORDER_OPS]);
        $permissions->register('customers.anonymize', 'customer::texts.customer_service_provider.anonymise_customers_deletion_requests');
        $permissions->register('customers.export', 'customer::texts.customer_service_provider.export_customer_personal_data');
        $permissions->register('customers.segment', 'customer::texts.customer_service_provider.manage_customer_groups_assign_groups', [PermissionRegistry::PRESET_MARKETING]);

        $navigation->group('customers', 'customer::texts.customer_service_provider.customers', 110);
        $navigation->add('customers', 'customer::texts.customer_service_provider.customer_list', 'admin.customers.index', 'customers.view', 10, group: 'customers');
        $navigation->add('customer-groups', 'customer::texts.customer_service_provider.customer_groups', 'admin.customer-groups.index', 'customers.view', 20, group: 'customers');

        // Phiên khách = personal access token của Sanctum (ADR-057): Bearer, hoặc token trong phiên web cùng nguồn (ADR-044).
        Relation::morphMap(['customer' => Customer::class]);
        Sanctum::usePersonalAccessTokenModel(CustomerAccessToken::class);
        Sanctum::getAccessTokenFromRequestUsing(fn (Request $request): string => AuthenticateCustomer::token($request));
        Sanctum::authenticateAccessTokensUsing(fn (CustomerAccessToken $token, bool $isValid): bool => $isValid && $token->isUsableByCustomer());

        $router->aliasMiddleware('vani.customer', AuthenticateCustomer::class);
        $router->aliasMiddleware('vani.customer-session', CustomerSession::class);

        Event::listen(OrderPlaced::class, RefreshCustomerStats::class);
        Event::listen(OrderPlaced::class, RememberPreferredLocale::class);
        Hook::onSlot('vani.admin.order.sidebar', fn (OrderDetail $order) => $this->app->make(OrderCustomerNotesPanel::class)($order), priority: 120);
        Event::listen(OrderCancelled::class, RefreshCustomerStats::class);
        Event::listen(OrderLinesCancelled::class, RefreshCustomerStats::class);
        Event::listen(OrderAmountChanged::class, RefreshCustomerStats::class);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('vani:customers:replay')->dailyAt('04:05')->withoutOverlapping()->onOneServer();
            $schedule->command('auth:clear-resets', [AuthService::PASSWORD_BROKER])->dailyAt('04:25')->onOneServer();
            $schedule->command('auth:clear-resets', [AuthService::EMAIL_VERIFICATION_BROKER])->dailyAt('04:25')->onOneServer();
            $schedule->command('sanctum:prune-expired', ['--hours' => 24])->dailyAt('04:25')->onOneServer();
        });

        $this->callAfterResolving(OperationTasks::class, function (OperationTasks $tasks): void {
            $tasks->define(new OperationTask('customers.replay', 'vani:customers:replay', 'customer::texts.operations.replay.label', 'customer::texts.operations.replay.description', OperationTask::CUSTOMERS, manualCommand: 'vani:customers:replay --days=90'));
            $tasks->define(new OperationTask('customers.prune-tokens', 'sanctum:prune-expired --hours=24', 'customer::texts.operations.prune_tokens.label', 'customer::texts.operations.prune_tokens.description', OperationTask::CLEANUP, run: OperationTask::RUN_NOW));
        });
        if ($this->app->runningInConsole()) {
            $this->commands([ReplayProfileEventsCommand::class]);
        }

        RateLimiter::for('vani-customer-auth', fn (Request $request): Limit => RateLimits::perMinuteByIp($request, (int) config('vanishop.rate_limits.customer_auth', 20), 'customer-auth:'));

        $this->loadStorefrontApiRoutes($this->modulePath('Http/routes/storefront-api.php'));
        $this->loadAdminRoutes($this->modulePath('Http/routes/admin.php'));
        $this->bootModuleResources();
    }
}
