<?php

declare(strict_types=1);

namespace Modules\Extension;

use Closure;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\FileViewFinder;
use InvalidArgumentException;
use Modules\Extension\Application\Admin\AdminExtensions;
use Modules\Extension\Application\Checkout\CheckoutFieldRegistry;
use Modules\Extension\Application\Hooks\HookManager;
use Modules\Extension\Application\Hooks\HookRegistry;
use Modules\Extension\Application\PluginMigrator;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Application\Plugins\PluginEventListeners;
use Modules\Extension\Application\Storefront\StorefrontFeatureNames;
use Modules\Extension\Application\Storefront\StorefrontFeatureRegistry;
use Modules\Extension\Application\Storefront\StorefrontPrefixes;
use Modules\Extension\Contracts\AccountPages;
use Modules\Extension\Contracts\ContentSources;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\Contracts\PluginDirectory;
use Modules\Extension\Contracts\PluginViews;
use Modules\Extension\Contracts\SettingPermissions;
use Modules\Extension\Contracts\StorefrontToasts;
use Modules\Identity\Contracts\AdminNavigation;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Shared\Console\PruneModelsCommand;
use Modules\Shared\Contracts\Data\OperationTask;
use Modules\Shared\Contracts\Data\SettingDefinition;
use Modules\Shared\Contracts\OperationTasks;
use Modules\Shared\Contracts\PageCacheInvalidator;
use Modules\Shared\Contracts\PageCacheTags;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Http\StorefrontRouteMiddleware;
use Modules\Shared\Support\AdminPath;
use Modules\Shared\Support\InstalledLocales;
use Modules\Shared\Support\StoreLocale;
use ReflectionClass;

/**
 * Lớp cơ sở (public API) cho ServiceProvider của plugin.
 *
 * Mọi listener/menu đăng ký qua các helper ở đây gắn với plugin id, nên chỉ có hiệu lực
 * khi plugin đang bật.
 *
 * @see docs/05-plugin/plugin-system.md
 */
abstract class PluginServiceProvider extends ServiceProvider
{
    /**
     * Id plugin, trùng với "id" trong vanishop.json.
     */
    abstract protected function pluginId(): string;

    protected function pluginPath(string $path = ''): string
    {
        $directory = dirname((string) (new ReflectionClass(static::class))->getFileName());

        return $directory.($path !== '' ? '/'.$path : '');
    }

    /**
     * Tên tính năng của plugin trên Storefront API (manifest `storefront.feature`, ADR-065); chưa khai thì là id plugin. Dùng để
     * đọc dữ liệu của chính plugin trong slot: `$product['extensions'][$this->feature()]`.
     */
    protected function feature(): string
    {
        return $this->app->make(StorefrontFeatureNames::class)->of($this->pluginId());
    }

    /**
     * URL tài nguyên tĩnh đã publish của plugin này (manifest `assets`, tên file có hash). Chuỗi rỗng khi file không có
     * hoặc chưa publish. Ngoài provider: inject `Extension\Contracts\PluginDirectory`.
     */
    protected function asset(string $path): string
    {
        return $this->app->make(PluginDirectory::class)->asset($this->pluginId(), $path) ?? '';
    }

    protected function onFilter(string $hook, callable $callback, int $priority = HookManager::DEFAULT_PRIORITY): void
    {
        $this->app->make(HookManager::class)->onFilter($hook, $callback, $priority, $this->pluginId());
    }

    protected function onValidate(string $hook, callable $callback, int $priority = HookManager::DEFAULT_PRIORITY): void
    {
        $this->app->make(HookManager::class)->onValidate($hook, $callback, $priority, $this->pluginId());
    }

    protected function onSlot(string $hook, callable $callback, int $priority = HookManager::DEFAULT_PRIORITY): void
    {
        if (str_starts_with($hook, StorefrontFeatureRegistry::SLOT_PREFIX)) {
            $this->app->make(StorefrontFeatureRegistry::class)->mark($this->pluginId());
        }
        $this->app->make(HookManager::class)->onSlot($hook, $callback, $priority, $this->pluginId());
    }

    /**
     * Nghe domain event (`Modules\<Ctx>\Events\*`) — chỉ chạy khi plugin đang bật; lỗi được ghi log, không làm
     * hỏng flow. Không dùng `Event::listen()` trực tiếp: listener khi đó chạy cả khi plugin đã tắt.
     *
     * @param  class-string  $event
     * @param  callable|class-string|array{0: class-string, 1: string}  $handler  class-string → `handle($event)`
     */
    protected function onEvent(string $event, callable|string|array $handler): void
    {
        $this->app->make(PluginEventListeners::class)->listen($event, $handler, $this->pluginId());
    }

    /**
     * Tác vụ định kỳ của plugin: chỉ chạy khi plugin đang bật. Tác vụ chạy không có
     * CurrentContext — cần thì tự đặt (vd. `CurrentContext::runAs(ContextScope::system('…'), …)`).
     *
     *   $this->schedule(fn (Schedule $schedule) => $schedule->command('vani:einvoice:sync')->everyFiveMinutes());
     *
     * @param  Closure(Schedule): mixed  $define
     */
    protected function schedule(Closure $define): void
    {
        $pluginId = $this->pluginId();
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) use ($define, $pluginId): void {
            $before = count($schedule->events());
            $define($schedule);
            foreach (array_slice($schedule->events(), $before) as $event) {
                $event->when(fn (): bool => $this->app->make(PluginActivation::class)->isActive($pluginId));
            }
        });
    }

    /**
     * Model của plugin có dữ liệu cần dọn định kỳ: model dùng `MassPrunable` (hoặc `Prunable`) của Laravel, điều kiện xoá
     * ở `prunable()`. Lệnh `model:prune` theo lịch của Core (Tác vụ vận hành "Dọn dữ liệu cũ") dọn model của plugin đang bật.
     *
     *   $this->prunableModels([WorkflowRun::class]);
     *
     * @param  list<class-string<Model>>  $models
     */
    protected function prunableModels(array $models): void
    {
        $pluginId = $this->pluginId();
        $this->callAfterResolving(PruneModelsCommand::class, function () use ($models, $pluginId): void {
            if ($this->app->make(PluginActivation::class)->isActive($pluginId)) {
                $this->app->tag($models, PruneModelsCommand::TAG);
            }
        });
    }

    /**
     * Tác vụ vận hành của plugin (Admin → Hệ thống → Tác vụ vận hành): lệnh chạy theo lịch hoặc chạy tay để giữ dữ liệu
     * đúng. Chỉ hiện khi plugin đang bật. Lịch vẫn khai bằng `schedule()`; trang đọc lịch theo dòng lệnh `command`.
     * Không khai lệnh quản trị hay lệnh cần tham số nhập tay. Loại chạy khi bấm "Chạy ngay": mặc định chạy ngầm; việc xong
     * trong vài giây thì khai `run: OperationTask::RUN_NOW` để chạy luôn (OperationTask).
     *
     *   $this->operationTasks([new OperationTask('loyalty.expire', 'vani:loyalty:expire',
     *       'vani-loyalty::texts.operations.expire.label', 'vani-loyalty::texts.operations.expire.description', OperationTask::CUSTOMERS)]);
     *
     * @param  list<OperationTask>  $tasks
     */
    protected function operationTasks(array $tasks): void
    {
        $pluginId = $this->pluginId();
        $this->callAfterResolving(OperationTasks::class, function (OperationTasks $registry) use ($tasks, $pluginId): void {
            foreach ($tasks as $task) {
                $registry->define($task, $pluginId);
            }
        });
    }

    /**
     * Model của plugin có dữ liệu hiện trên trang công khai (trang CMS, bài viết, lookbook, bảng size…): lưu/xoá bản ghi thì
     * cache trang hết hiệu lực trong lô xoá kế tiếp (~1 phút, ADR-051). Mặc định xoá mọi trang (`PageCacheTags::EVERYTHING`)
     * — đơn giản, không sót. Plugin muốn xoá hẹp hơn trả tag riêng (tiền tố mã plugin) và tự ghi tag đó khi render
     * (`PageCacheTags::add`).
     *
     *   $this->pageCacheModels([Page::class, Post::class]);
     *   $this->pageCacheModels([Page::class], fn (Page $page): array => ["vani.cms:page:{$page->id}"]);
     *
     * @template TModel of Model
     *
     * @param  list<class-string<TModel>>  $models
     * @param  (Closure(TModel): list<string>)|null  $tags
     */
    protected function pageCacheModels(array $models, ?Closure $tags = null): void
    {
        foreach ($models as $model) {
            $invalidate = fn (Model $record) => $this->app->make(PageCacheInvalidator::class)->invalidate(...($tags === null ? [PageCacheTags::EVERYTHING] : $tags($record)));
            $model::saved($invalidate);
            $model::deleted($invalidate);
        }
    }

    /**
     * Khai báo cấu hình của plugin (namespace = plugin id) → Admin → Cài đặt sinh form.
     * Đọc lúc chạy qua contract `Modules\Shared\Contracts\Settings::get($pluginId, $key, $default)`.
     *
     * Giá trị theo ngôn ngữ: khai một khoá cho mỗi ngôn ngữ cửa hàng, vd. `message.vi`, `message.en` (`StoreLocale::supported()`).
     *
     * Quyền sửa cấu hình của plugin: `settings.plugin.<plugin id>` (tự đăng ký; `settings.manage` bao trùm), `$presets` =
     * vai trò mẫu được sửa (vd. Tracking Pixels → `marketing`). Ô `secret` chỉ `settings.manage` sửa được.
     *
     * @param  list<array{key: string, label: string, type?: string, default?: mixed, options?: array<string, string>, help?: string, rules?: list<mixed>}>  $definitions
     * @param  list<string>  $presets
     */
    protected function settings(array $definitions, array $presets = []): void
    {
        $this->app->make(PermissionRegistry::class)->register(SettingPermissions::forPlugin($this->pluginId()), 'extension::texts.permissions.plugin_settings', $presets, ['plugin' => $this->pluginId()]);
        $settings = $this->app->make(Settings::class);
        foreach ($definitions as $definition) {
            $settings->define(new SettingDefinition(
                $this->pluginId(), $definition['key'], $definition['label'], $definition['type'] ?? 'string', $definition['default'] ?? null,
                $definition['options'] ?? [], $definition['help'] ?? null, rules: $definition['rules'] ?? [],
            ));
        }
    }

    /**
     * Cài đặt của plugin mà storefront ngoài được đọc (G19, 0.5.156): `GET /store` → `features.<tính năng>.<khoá>` khi
     * plugin đang bật. Chỉ khoá đã khai ở settings(), kiểu không phải `secret`/`media`; giá trị là giá trị hiện hành
     * (chưa đặt → mặc định). Plugin có Storefront API/trang/slot/enricher đã tự có mặt ở `features` (cài đặt rỗng).
     *
     * @param  list<string>  $keys
     */
    protected function storefrontSettings(array $keys): void
    {
        $this->app->make(StorefrontFeatureRegistry::class)->publish($this->pluginId(), $keys);
    }

    /**
     * Trường khách nhập ở checkout (G25, 0.5.159): giá trị gửi trong `extra[<tính năng>][<khoá>]` (form Blade và Storefront
     * API). Core kiểm theo `FieldDefinition::rules()` khi đặt hàng (lỗi `checkout.invalid`, `field` = `extra.<tính năng>.<khoá>`),
     * `POST /checkout/{cart}/quote` trả `extra_fields` và trang checkout Blade dựng ô nhập — plugin không cần slot riêng.
     * Kiểu: string, text, int, bool, select, date; tối đa 20 trường. Lưu giá trị vào đơn bằng hook `vani.order.before_create`.
     * Chỉ có hiệu lực khi plugin đang bật.
     *
     * Trường phụ thuộc ô tích: `FieldDefinition::string(…)->onlyWhen('<khoá bool>')` — ẩn và không kiểm tới khi khách tích ô đó.
     *
     * Trường theo từng lần (0.5.203): truyền closure nhận `Modules\Checkout\Contracts\Data\CheckoutFieldContext` (khách đang
     * đăng nhập, tổng tiền) và trả danh sách trường — trả `[]` để ẩn, đặt `help` hay giới hạn `int` (min/max) theo khách.
     * Quote, trang checkout Blade, Storefront API và phép kiểm khi đặt hàng dùng cùng kết quả; giá trị của trường bị ẩn bị
     * bỏ qua (không kiểm, plugin tự bỏ qua).
     *
     * @param  list<FieldDefinition>|Closure(object): list<FieldDefinition>  $fields  closure nhận CheckoutFieldContext
     */
    protected function checkoutFields(array|Closure $fields): void
    {
        $this->app->make(CheckoutFieldRegistry::class)->register($this->pluginId(), $fields);
        $this->app->make(StorefrontFeatureRegistry::class)->mark($this->pluginId());
    }

    /**
     * Đóng góp implementation cho một extension point (vd. `vani.promotion.rules`).
     * Registry của Core chỉ thấy implementation này trong phạm vi plugin được bật.
     */
    protected function contribute(string $tag, string $implementation): void
    {
        if (in_array($tag, StorefrontFeatureRegistry::DATA_TAGS, true)) {
            $this->app->make(StorefrontFeatureRegistry::class)->mark($this->pluginId());
        }
        $this->app->make(Extensions::class)->contribute($tag, $implementation, $this->pluginId());
    }

    /**
     * Phần form của plugin trên màn hình tạo/sửa tài nguyên của Core (ADR-030 §4.A). `save` chạy trong transaction
     * lưu của Core, sau Core; lỗi → rollback cả form.
     *
     * @param  list<FieldDefinition>|Closure(): list<FieldDefinition>  $fields  closure: tính khi mở/lưu form, vd. lựa chọn đọc từ DB (0.3.44)
     * @param  Closure(int): array<string, mixed>  $load  id → giá trị hiện tại
     * @param  Closure(int, array<string, mixed>): void  $save
     */
    protected function adminFormSection(string $resource, string $key, string $label, array|Closure $fields, Closure $load, Closure $save, int $order = 500, ?string $permission = null): void
    {
        $this->app->make(AdminExtensions::class)->section($resource, $this->pluginId(), $key, $label, $fields, $load, $save, $order, $permission);
    }

    /**
     * Cột trên trang danh sách. `resolve` nhận cả trang id (batch) và trả id => giá trị. `permission`: chỉ nhân viên có
     * quyền đó thấy cột (vd. giá vốn) — áp cho cả form section, tab, bộ lọc; không có quyền thì phần đó không hiện,
     * form section không bị validate/lưu.
     *
     * @param  Closure(list<int>): array<int, scalar|null>  $resolve
     */
    protected function adminColumn(string $resource, string $key, string $label, Closure $resolve, int $order = 500, ?string $permission = null): void
    {
        $this->app->make(AdminExtensions::class)->column($resource, $this->pluginId(), $key, $label, $resolve, $order, $permission);
    }

    /**
     * Nút thao tác trên trang chi tiết (`detail`) hoặc chọn nhiều ở danh sách (`bulk`). Core kiểm tra quyền + audit; nút chỉ
     * hiện với nhân viên có `permission`.
     *
     * `fields` (0.5.203): ô nhập hỏi trước khi chạy (vd. số điểm + lý do khi cộng/trừ điểm khách) — Core kiểm `required`/`max`
     * rồi truyền giá trị (chuỗi đã trim, ô bỏ trống = '') làm tham số thứ hai của `handle`; có `options` → ô chọn, Core chỉ
     * nhận giá trị trong danh sách.
     *
     * @param  Closure(int, array<string, string>): (string|null)  $handle
     * @param  'detail'|'bulk'|'both'  $scope
     * @param  list<array{key: string, label: string, required?: bool, placeholder?: string, max?: int, options?: array<string, string>}>  $fields
     */
    protected function adminAction(string $resource, string $key, string $label, string $permission, Closure $handle, string $scope = 'detail', bool $confirm = false, int $order = 500, array $fields = []): void
    {
        $this->app->make(AdminExtensions::class)->action($resource, $this->pluginId(), $key, $label, $permission, $handle, $scope, $confirm, $order, $fields);
    }

    /**
     * Tab trên trang chi tiết: danh sách dòng nhãn/giá trị. UI phức tạp hơn → trang riêng của plugin (`adminPages`).
     *
     * @param  Closure(int): list<array{label: string, value: string}>  $rows
     */
    protected function adminTab(string $resource, string $key, string $label, Closure $rows, int $order = 500, ?string $permission = null): void
    {
        $this->app->make(AdminExtensions::class)->tab($resource, $this->pluginId(), $key, $label, $rows, $order, $permission);
    }

    /**
     * Bộ lọc trên trang danh sách: `apply` nhận giá trị đã chọn và trả id thoả (plugin không chạm truy vấn của Core).
     *
     * @param  array<string, string>|Closure(): array<string, string>  $options
     * @param  Closure(string): list<int>  $apply
     */
    protected function adminFilter(string $resource, string $key, string $label, array|Closure $options, Closure $apply, int $order = 500, ?string $permission = null): void
    {
        $this->app->make(AdminExtensions::class)->filter($resource, $this->pluginId(), $key, $label, $options, $apply, $order, $permission);
    }

    /**
     * Công cụ tải file ở đầu danh sách Admin (EP v3 X1): Core kiểm quyền, loại và dung lượng file, ghi audit; `handle`
     * nhận file + ô phụ và trả thông báo (lỗi nghiệp vụ: ném ValidationException/BusinessRuleViolation).
     *
     * @param  Closure(UploadedFile, array<string, string>): (string|null)  $handle
     * @param  list<array{key: string, label: string, placeholder?: string}>  $fields
     */
    protected function adminTool(string $resource, string $key, string $label, string $permission, Closure $handle, string $accept = '.xlsx,.csv', int $maxKb = 5120, ?string $help = null, array $fields = [], int $order = 500): void
    {
        $this->app->make(AdminExtensions::class)->tool($resource, $this->pluginId(), $key, $label, $permission, $handle, $accept, $maxKb, $help, $fields, $order);
    }

    /**
     * Plugin công bố hook cho plugin khác (ADR-030 §4.H): file trả mảng khai báo cùng định dạng hooks.php của module Core.
     * Tên hook phải bắt đầu bằng id plugin (`vani.loyalty.points.earned`). Plugin dùng hook này khai báo plugin công bố
     * trong `requires.plugins`.
     */
    protected function publishHooks(string $file): void
    {
        /** @var array<string, array<string, mixed>> $definitions */
        $definitions = require $file;
        foreach (array_keys($definitions) as $name) {
            if (! str_starts_with((string) $name, $this->pluginId().'.')) {
                throw new InvalidArgumentException("Hook [{$name}] của plugin [{$this->pluginId()}] phải bắt đầu bằng \"{$this->pluginId()}.\".");
            }
        }

        $this->app->make(HookRegistry::class)->declareMany($definitions);
    }

    /**
     * @param  string  $group  nhóm menu: sales, catalog, marketing, content, system, extensions (mặc định "Mở rộng")
     */
    protected function adminMenu(string $key, string $label, string $route, ?string $permission = null, int $order = 900, string $group = AdminNavigation::FALLBACK_GROUP): void
    {
        $this->app->make(AdminNavigation::class)->add($key, $label, $route, $permission, $order, $this->pluginId(), group: $group);
    }

    /**
     * Trang của plugin thành một tab dưới mục menu có sẵn (vd. "Chuyển kho" dưới `inventory`) thay vì một mục menu riêng
     * (khác `adminTab()`: tab trên trang chi tiết).
     * Tab ẩn khi thiếu quyền hoặc plugin tắt; xem {@see AdminNavigation::tab()} về `$routes`.
     *
     * @param  list<string>  $routes
     */
    protected function adminMenuTab(string $menuKey, string $key, string $label, string $route, ?string $permission = null, int $order = 900, array $routes = []): void
    {
        $this->app->make(AdminNavigation::class)->tab($menuKey, $key, $label, $route, $permission, $order, $this->pluginId(), $routes);
    }

    /**
     * @param  array<string, string>  $permissions  code => mô tả (khoá dịch)
     * @param  list<string>  $presets  vai trò mẫu có các quyền này (PermissionRegistry::PRESET_*), vd. quyền nội dung → `content`
     */
    protected function permissions(array $permissions, array $presets = []): void
    {
        $registry = $this->app->make(PermissionRegistry::class);

        foreach ($permissions as $code => $description) {
            $registry->register($code, $description, $presets);
        }
    }

    /**
     * Route Admin của plugin: /{đường dẫn Admin}/plugins/{slug}/…, tên route admin.plugins.{slug}.…
     */
    protected function adminRoutes(string $file): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        $slug = str_replace('.', '-', $this->pluginId());

        Route::middleware(['web', 'vani.admin', 'auth:staff', 'vani.staff-context', 'vani.plugin-active:'.$this->pluginId()])
            ->prefix(AdminPath::prefix()."/plugins/{$slug}")
            ->name("admin.plugins.{$slug}.")
            ->group($file);

        $this->refreshRouteLookups();
    }

    /**
     * Storefront API của plugin (ADR-065): /api/storefront/v1/{tính năng}/… theo manifest
     * `storefront.feature`, chưa khai thì /api/storefront/v1/x/{slug}/…; tên route luôn là api.storefront.x.{slug}.…
     * Cùng middleware với Storefront API của Core (ngữ cảnh storefront, rate limit); plugin tắt → 404.
     * Khách đăng nhập (Bearer hoặc phiên web cùng nguồn) được nhận diện ở mọi route như Storefront API của Core
     * (`vani.customer:optional`, G28, 0.5.160): giỏ của khách đăng nhập (`carts/{cart}` không token) truy cập được.
     * Bearer sai/hết hạn → 401. Cần bắt buộc đăng nhập: thêm middleware `vani.customer` trong file route.
     * GET chạy trong phạm vi chỉ đọc của Core (0.5.206): giỏ, khuyến mãi đang bật, voucher tra một lần mỗi request (vd. ví mã
     * tính thử từng mã); POST/PUT/DELETE đọc mới như cũ.
     */
    protected function storefrontRoutes(string $file): void
    {
        $this->app->make(StorefrontFeatureRegistry::class)->mark($this->pluginId());
        if ($this->app->routesAreCached()) {
            return;
        }

        $slug = $this->pluginSlug();

        $middleware = $this->app->make(StorefrontRouteMiddleware::class);
        Route::middleware([...$middleware->api, 'vani.plugin-active:'.$this->pluginId(), 'vani.customer:optional', ...$middleware->readOnly])
            ->prefix('api/storefront/v1/'.$this->app->make(StorefrontFeatureNames::class)->path($this->pluginId()))
            ->name("api.storefront.x.{$slug}.")
            ->group($file);

        $this->refreshRouteLookups();
    }

    /**
     * Trang native storefront của plugin: /p/{slug}/…, tên route storefront.p.{slug}.…; render trong layout theme
     * (`@extends('theme::layouts.app')`). View đăng ký bằng storefrontViews().
     *
     * `$prefix` (0.3.14): URL đẹp cho nội dung (vd. `tin-tuc` → /tin-tuc/…); không được trùng route Core hay plugin
     * khác (ném lỗi lúc boot). Gọi nhiều lần với prefix khác nhau được; tên route vẫn là storefront.p.{slug}.…
     *
     * Theo ngôn ngữ (0.3.59, ADR-038): mảng `['vi' => 'tin-tuc', 'en' => 'news']` đăng ký thêm /en/news/… (tên
     * storefront.en.p.{slug}.…). Chỉ khai báo chuỗi → trang chỉ có bản ngôn ngữ mặc định; `LocalizedUrls::route()` trả URL đó.
     *
     * @param  string|array<string, string>|null  $prefix
     * @param  bool  $cacheable  trang công khai (chỉ GET, không phụ thuộc khách) → chạy không phiên, CDN cache được
     *                           (`vani.page-cache`, 0.3.34); link có chữ ký (xem trước) tự động không cache
     */
    protected function storefrontPages(string $file, string|array|null $prefix = null, bool $cacheable = false): void
    {
        $this->app->make(StorefrontFeatureRegistry::class)->mark($this->pluginId());
        $default = StoreLocale::default();
        $prefixes = is_array($prefix) ? array_intersect_key($prefix, array_flip(InstalledLocales::codes())) : [$default => $prefix];
        if (! array_key_exists($default, $prefixes)) {
            throw new InvalidArgumentException("storefrontPages: thiếu tiền tố cho ngôn ngữ mặc định [{$default}].");
        }
        foreach ($prefixes as $locale => $localePrefix) {
            if ($localePrefix !== null) {
                $this->app->make(StorefrontPrefixes::class)->claim($localePrefix, $this->pluginId(), $locale);
            }
        }

        if ($this->app->routesAreCached()) {
            return;
        }

        $slug = $this->pluginSlug();
        $middleware = $this->app->make(StorefrontRouteMiddleware::class);

        foreach ($prefixes as $locale => $localePrefix) {
            $path = $localePrefix ?? "p/{$slug}";
            Route::middleware([...$middleware->localized($middleware->page, $locale), 'vani.plugin-active:'.$this->pluginId(), ...($cacheable ? $middleware->cacheable : [])])
                ->withoutMiddleware($cacheable ? $middleware->sessionless : [])
                ->prefix($locale === $default ? $path : "{$locale}/{$path}")
                ->name($locale === $default ? "storefront.p.{$slug}." : "storefront.{$locale}.p.{$slug}.")
                ->group($file);
        }

        $this->refreshRouteLookups();
    }

    /**
     * Trang của plugin dưới trang tài khoản khách (0.3.76): `/tai-khoan/{segment}/…`, `/en/account/{segment}/…`; bắt buộc
     * đăng nhập (chưa đăng nhập → trang đăng nhập rồi quay lại). Tên route `storefront.p.{slug}.account.…`
     * (`storefront.<locale>.p.{slug}.account.…`). Gắn vào menu tài khoản bằng accountPage().
     *
     * @param  string|array<string, string>  $segment  đoạn đường dẫn theo ngôn ngữ; chuỗi = chỉ ngôn ngữ mặc định
     */
    protected function accountRoutes(string $file, string|array $segment): void
    {
        $default = StoreLocale::default();
        $segments = is_array($segment) ? array_intersect_key($segment, array_flip(InstalledLocales::codes())) : [$default => $segment];
        if (! array_key_exists($default, $segments)) {
            throw new InvalidArgumentException("accountRoutes: thiếu đường dẫn cho ngôn ngữ mặc định [{$default}].");
        }
        foreach ($segments as $locale => $localeSegment) {
            $this->app->make(StorefrontPrefixes::class)->claimAccount($localeSegment, $this->pluginId(), $locale);
        }

        if ($this->app->routesAreCached()) {
            return;
        }

        $slug = $this->pluginSlug();
        $middleware = $this->app->make(StorefrontRouteMiddleware::class);
        foreach ($segments as $locale => $localeSegment) {
            $paths = (array) config("vanishop.locale.paths.{$locale}", []);
            $account = (string) ($paths['account'] ?? config("vanishop.locale.paths.{$default}.account"));
            Route::middleware([...$middleware->localized($middleware->account, $locale), 'vani.plugin-active:'.$this->pluginId()])
                ->prefix(($locale === $default ? '' : "{$locale}/")."{$account}/{$localeSegment}")
                ->name($locale === $default ? "storefront.p.{$slug}.account." : "storefront.{$locale}.p.{$slug}.account.")
                ->group($file);
        }

        $this->refreshRouteLookups();
    }

    /**
     * View storefront của plugin (namespace riêng); theme override được tại custom/theme/<theme>/plugins/{slug}/.
     */
    protected function storefrontViews(string $path, string $namespace): void
    {
        $this->loadViewsFrom($path, $namespace);
        $this->app->make(PluginViews::class)->add($namespace, $this->pluginSlug(), $path);
    }

    /**
     * Mục trong menu tài khoản khách native (`/tai-khoan`), trỏ tới route trang của plugin (storefrontPages()).
     * Trang cần đăng nhập: thêm middleware `vani.customer-session:required` trong file route.
     * `$label` là khoá dịch của plugin (`vani-<plugin>::nhóm.khoá`, ADR-049) — theme hiện theo ngôn ngữ trang.
     */
    protected function accountPage(string $key, string $label, string $route, int $order = 500): void
    {
        $this->app->make(AccountPages::class)->add($this->pluginId(), $key, $label, $route, $order);
    }

    /**
     * Khai báo một toast storefront. JS của plugin hiện toast bằng sự kiện, theme lo giao diện, ngôn ngữ và trình đọc màn hình:
     * `document.dispatchEvent(new CustomEvent('vani:toast', { detail: { id: '<plugin id>:<key>', params: { name: '…' } } }))`.
     * `$message` là khoá dịch của plugin (`vani-<plugin>::nhóm.khoá`); `:name` trong câu lấy từ `params`, hiện dạng chữ thuần.
     * `$type`: success | error | warning | info. `$duration` mili giây: null = theme tự tính, 0 = chỉ đóng bằng nút.
     * Trả lời form chuyển trang: flash `status` là đủ, không cần khai báo.
     */
    protected function storefrontToast(string $key, string $message, string $type = 'success', ?int $duration = null): void
    {
        $this->app->make(StorefrontToasts::class)->add($this->pluginId(), $key, $message, $type, $duration);
    }

    /**
     * Khai nguồn ngoài mà JS của plugin dùng ở storefront để CSP cho phép (security §5.1): `$script` = origin nạp script,
     * `$connect` = origin nhận dữ liệu (fetch, sendBeacon). Origin HTTPS, vd. `https://*.example.com`. Chỉ có hiệu
     * lực khi plugin đang bật và không áp cho Admin. Ảnh, video và iframe HTTPS đã được phép sẵn. Script inline và `eval`
     * không khai được.
     *
     * @param  list<string>  $script
     * @param  list<string>  $connect
     */
    protected function contentSources(array $script, array $connect = []): void
    {
        $this->app->make(ContentSources::class)->add($this->pluginId(), $script, $connect);
    }

    private function pluginSlug(): string
    {
        return str_replace('.', '-', $this->pluginId());
    }

    /**
     * Webhook từ dịch vụ ngoài: /api/integrations/{slug}/…
     */
    protected function webhookRoutes(string $file): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        $slug = str_replace('.', '-', $this->pluginId());

        Route::middleware('api')->prefix("api/integrations/{$slug}")->name("integrations.{$slug}.")->group($file);

        $this->refreshRouteLookups();
    }

    /**
     * Route đăng ký sau khi app đã boot không nằm trong bảng tra cứu tên, khiến `Route::has()`/`route()`
     * không thấy (menu Admin biến mất). Nạp lại bảng tra cứu sau khi đăng ký route của plugin.
     */
    private function refreshRouteLookups(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        $this->app['router']->getRoutes()->refreshNameLookups();
    }

    protected function migrations(string $path): void
    {
        $this->callAfterResolving(PluginMigrator::class, fn (PluginMigrator $migrator) => $migrator->pluginPath($path));
    }

    protected function translations(string $path, string $namespace): void
    {
        $this->loadTranslationsFrom($path, $namespace);
    }

    /**
     * Trang Inertia của plugin: Inertia::render('<Namespace>::<Trang>').
     */
    protected function adminPages(string $namespace, string $path): void
    {
        $this->callAfterResolving('inertia.view-finder', function (FileViewFinder $finder) use ($namespace, $path): void {
            $finder->addNamespace($namespace, $path);
        });
    }
}
