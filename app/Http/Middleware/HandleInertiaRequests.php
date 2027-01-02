<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Middleware;
use Modules\Catalog\Contracts\MediaUrls;
use Modules\Checkout\Contracts\TaxCalculator;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\Contracts\RichTextEditor;
use Modules\Identity\Application\SavedFilters;
use Modules\Identity\Contracts\AdminNavigation;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Domain\Money\Currency;
use Modules\Shared\Http\BulkResult;
use Modules\Shared\Support\AdminTranslations;
use Modules\Shared\Support\MoneyFormatter;
use Modules\Shared\Support\StoreClock;
use Modules\Shared\Support\StoreLocale;
use Symfony\Component\HttpFoundation\Response;

/**
 * Inertia cho Admin (chỉ gắn vào route Admin; storefront dùng Blade).
 */
final class HandleInertiaRequests extends Middleware
{
    /** Khoá session của thông báo (theo tone của toast). */
    public const array TOAST_TONES = ['success', 'warning', 'error', 'info'];

    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'admin';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $staff = $request->user('staff');
        // Menu tính một lần cho cả `navigation` lẫn `navigationGroups` (mục có `when` có thể đọc DB).
        $navigation = null;
        $visibleNavigation = function () use (&$navigation, $staff): array {
            return $navigation ??= $staff instanceof StaffUser ? app(AdminNavigation::class)->visibleItems() : [];
        };

        return [
            ...parent::share($request),
            // locales: ngôn ngữ bản dịch của cửa hàng (mặc định đứng đầu, bắt buộc có bản dịch).
            'app' => [
                'name' => config('app.name'),
                'logo' => $this->adminLogo(),
                'locale' => app()->getLocale(),
                'locales' => StoreLocale::options(),
                'defaultLocale' => StoreLocale::default(),
                // Định dạng tiền của cửa hàng cho MoneyText — cùng quy tắc với MoneyFormatter ở server.
                'money' => app(MoneyFormatter::class)->rules((string) config('vanishop.currency'), app()->getLocale()),
                // Phần khác nhau giữa các tiền tệ, cho dòng dữ liệu có tiền tệ riêng (đơn, khoản thanh toán — ADR-061); mọi mã ISO
                // vì đơn cũ có thể ở tiền tệ của thị trường đã xoá. Thiếu trong bảng: 2 chữ số lẻ, ký hiệu là mã.
                'currencies' => ['exponents' => Currency::unusualExponents(), 'symbols' => (array) config('vanishop.locale.money.symbols')],
                // Thuế suất ô giá bán cộng vào số nhân viên gõ (PriceInput); 0 = nhập giá đã gồm thuế.
                'priceEntryTaxBp' => $staff instanceof StaffUser ? app(TaxCalculator::class)->priceEntryRateBp() : 0,
                // Múi giờ + mẫu ngày giờ (PHP date()) của cửa hàng cho useDateTime — cùng quy tắc với StoreClock::format().
                'clock' => ['timezone' => StoreClock::timezone(), 'formats' => (array) config('vanishop.locale.formats')],
                // Dropdown ngôn ngữ ở thanh trên / trang đăng nhập (ADR-049): nhân viên lưu vào hồ sơ, khách lưu vào phiên.
                'localeUrl' => route('admin.locale.update'),
            ],
            // Chuỗi giao diện Vue (nhóm `*::admin`, ADR-049): client nhớ tới khi đổi ngôn ngữ hoặc lên version mới (khoá đổi).
            'adminI18n' => Inertia::once(fn (): array => app(AdminTranslations::class)->forLocale(app()->getLocale()))
                ->as('admin-i18n.'.app()->getLocale().'.'.config('vanishop.version')),
            'auth' => [
                'staff' => $staff instanceof StaffUser ? ['id' => $staff->id, 'name' => $staff->name, 'email' => $staff->email] : null,
            ],
            'richTextEditor' => fn (): ?string => $staff instanceof StaffUser ? $this->richTextEditor() : null,
            'navigation' => $visibleNavigation,
            // Nhóm accordion của sidebar (chỉ nhóm có mục hiển thị).
            'navigationGroups' => fn (): array => $staff instanceof StaffUser ? app(AdminNavigation::class)->visibleGroups($visibleNavigation()) : [],
            // Trang con của mục menu đang mở: layout vẽ thanh tab (≥ 2 tab) và sáng mục `menu` trên sidebar.
            'navigationTabs' => fn (): array => $staff instanceof StaffUser ? app(AdminNavigation::class)->tabsFor($request->route()?->getName()) : ['menu' => null, 'tabs' => []],
            'savedFilters' => fn (): ?array => $staff instanceof StaffUser ? $this->savedFilters($request, $staff) : null,
            // media: Thư viện ảnh cho modal chọn ảnh (MediaPicker); null khi nhân viên không có quyền media.view.
            'urls' => fn (): array => $staff instanceof StaffUser ? [
                'logout' => route('admin.logout'),
                'profile' => route('admin.profile.edit'),
                'search' => route('admin.search'),
                'media' => Gate::forUser($staff)->allows('media.view') ? route('admin.media.index') : null,
            ] : [],
        ];
    }

    private function adminLogo(): ?string
    {
        $imageId = (int) app(Settings::class)->get('core', 'admin.logo', 0);

        return $imageId > 0 ? app(MediaUrls::class)->url($imageId, 400) : null;
    }

    /**
     * Bộ lọc nhân viên đã lưu cho danh sách đang mở (`SavedFilters.vue`); trang có tham số trên đường dẫn (chi tiết, sửa) → null.
     *
     * @return array{url: string, screen: string, items: list<array{id: int, name: string, query: string}>}|null
     */
    private function savedFilters(Request $request, StaffUser $staff): ?array
    {
        $screen = $request->route()?->getName();
        if ($screen === null || $request->route()->parameterNames() !== []) {
            return null;
        }

        return ['url' => route('admin.saved-filters.store'), 'screen' => $screen, 'items' => app(SavedFilters::class)->forScreen($staff->id, $screen)];
    }

    private function richTextEditor(): ?string
    {
        $editors = app(Extensions::class)->implementations(RichTextEditor::TAG, RichTextEditor::class, fn (RichTextEditor $editor): string => $editor->component());

        return array_key_first($editors);
    }

    /**
     * Thông báo cho Toaster: `->with('success'|'warning'|'error'|'info', …)` trong session → flash data của Inertia `toasts`
     * (`page.flash`, sự kiện `flash` phát ở **mọi** phản hồi mang flash — mỗi thao tác một toast; không lưu vào lịch sử trình
     * duyệt nên quay lại trang không hiện lại thông báo cũ).
     */
    public function handle(Request $request, Closure $next): Response
    {
        $toasts = [];
        $bulkResult = $request->hasSession() ? $request->session()->get(BulkResult::FLASH) : null;
        if (is_array($bulkResult)) {
            Inertia::flash('bulkResult', $bulkResult);
        }
        foreach (self::TOAST_TONES as $tone) {
            $message = $request->hasSession() ? $request->session()->get($tone) : null;
            // Hộp kết quả hàng loạt đã có câu tóm tắt: không hiện thêm thông báo thành công.
            if (is_array($bulkResult) && $tone === 'success') {
                continue;
            }
            if (is_string($message) && $message !== '') {
                $toasts[] = ['type' => $tone, 'message' => $message];
            }
        }
        if ($toasts !== []) {
            Inertia::flash('toasts', $toasts);
        }

        return parent::handle($request, $next);
    }
}
