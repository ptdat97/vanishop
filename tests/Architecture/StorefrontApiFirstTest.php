<?php

/*
| R37 / ADR-044 — Storefront API-first: Storefront API v1 là hợp đồng, Blade là một cách dùng.
|
| 1. Mọi thao tác ghi của storefront Blade có endpoint `/api/storefront/v1` tương ứng (bảng STOREFRONT_API_PAIRS). Route ghi
|    mới của Blade thiếu cặp → đỏ: thêm endpoint API trước, rồi khai báo cặp ở đây.
| 2. Các cặp đã gom hợp đồng đầu vào dùng CÙNG một FormRequest ở cả hai phía (luật validate viết một lần).
| 3. JS/view của theme và plugin lấy dữ liệu từ Storefront API, không từ endpoint JSON riêng (trừ `/_vani/phien`).
| 4. Plugin có trang storefront phải có Storefront API cho cùng dữ liệu (trừ PLUGIN_PAGES_WITHOUT_API).
| 5. API của plugin được mô tả trong openapi.json của plugin và test của plugin đối chiếu với nó.
*/

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Route;
use Modules\Extension\Testing\StorefrontApiContract;
use Modules\Shared\Support\StoreLocale;
use Modules\Storefront\Contracts\StorefrontEnricher;

require_once __DIR__.'/../plugins.php';

/**
 * Route ghi của Blade → endpoint Storefront API làm cùng việc.
 *
 * @var array<string, list<string>>
 */
const STOREFRONT_API_PAIRS = [
    'storefront.cart.add' => ['api.storefront.v1.carts.lines.store'],
    'storefront.cart.update' => ['api.storefront.v1.carts.lines.update'],
    'storefront.cart.remove' => ['api.storefront.v1.carts.lines.destroy'],
    'storefront.cart.select' => ['api.storefront.v1.carts.selection'],
    'storefront.cart.voucher' => ['api.storefront.v1.carts.vouchers'],
    'storefront.checkout.store' => ['api.storefront.v1.checkout.quote', 'api.storefront.v1.checkout.orders.store'],
    'storefront.order.received' => ['api.storefront.v1.orders.received'],
    'storefront.order.pay' => ['api.storefront.v1.orders.payment.retry'],
    'storefront.order.cod' => ['api.storefront.v1.orders.payment.cod'],
    'storefront.order.returns.store' => ['api.storefront.v1.orders.returns.store'],
    'storefront.order.returns.shipped' => ['api.storefront.v1.orders.returns.shipped'],
    'storefront.order.returns.photos' => ['api.storefront.v1.orders.returns.photos'],
    'storefront.order.returns.cancel' => ['api.storefront.v1.orders.returns.cancel'],
    'storefront.account.authenticate' => ['api.storefront.v1.auth.login'],
    'storefront.account.login.phone.code' => ['api.storefront.v1.auth.phone.code'],
    'storefront.account.login.phone.verify' => ['api.storefront.v1.auth.phone.login'],
    'storefront.account.phone.code' => ['api.storefront.v1.me.phone.code'],
    'storefront.account.phone.verify' => ['api.storefront.v1.me.phone.verify'],
    'storefront.account.register.store' => ['api.storefront.v1.auth.register'],
    'storefront.account.register.otp.verify' => ['api.storefront.v1.auth.register.verify-otp'],
    'storefront.account.password.email' => ['api.storefront.v1.auth.password.forgot'],
    'storefront.account.password.update-forgotten' => ['api.storefront.v1.auth.password.reset'],
    'storefront.account.logout' => ['api.storefront.v1.auth.logout'],
    'storefront.account.order.cancel' => ['api.storefront.v1.me.orders.cancel'],
    'storefront.account.profile.update' => ['api.storefront.v1.me.update'],
    'storefront.account.marketing.update' => ['api.storefront.v1.me.consents.update'],
    'storefront.account.unsubscribe.confirm' => ['api.storefront.v1.me.consents.update'],
    'storefront.account.email.resend' => ['api.storefront.v1.me.email.verification'],
    'storefront.account.password.update' => ['api.storefront.v1.me.password'],
    'storefront.account.addresses.store' => ['api.storefront.v1.me.addresses.store'],
    'storefront.account.addresses.update' => ['api.storefront.v1.me.addresses.update'],
    'storefront.account.addresses.default' => ['api.storefront.v1.me.addresses.update'],
    'storefront.account.addresses.destroy' => ['api.storefront.v1.me.addresses.destroy'],
    'storefront.account.delete.confirm' => ['api.storefront.v1.me.destroy'],
    'storefront.account.delete.code' => ['api.storefront.v1.me.deletion.code'],
    'storefront.track.search' => ['api.storefront.v1.orders.track'],
];

/**
 * Route ghi của Blade chưa có endpoint API — mỗi mục có lý do và đợt xử lý; danh sách chỉ được ngắn lại.
 *
 * @var array<string, string>
 */
const STOREFRONT_API_PENDING = [
];

/**
 * Các cặp phải dùng chung một FormRequest — luật đầu vào viết một lần (đợt A1; AF1 gom nốt các cặp còn validate tay).
 *
 * @var list<string>
 */
const STOREFRONT_SHARED_INPUT = [
    'storefront.cart.add', 'storefront.cart.update', 'storefront.cart.select', 'storefront.cart.voucher',
    'storefront.checkout.store', 'storefront.order.returns.store',
    'storefront.account.profile.update', 'storefront.account.password.update', 'storefront.account.marketing.update',
    'storefront.account.register.store', 'storefront.account.register.otp.verify', 'storefront.account.password.update-forgotten',
    'storefront.account.addresses.store', 'storefront.account.addresses.update',
    'storefront.order.received', 'storefront.order.returns.shipped', 'storefront.order.returns.photos',
    'storefront.account.login.phone.code', 'storefront.account.login.phone.verify', 'storefront.account.phone.verify',
    'storefront.account.authenticate', 'storefront.account.password.email', 'storefront.account.order.cancel',
    'storefront.account.delete.confirm', 'storefront.track.search', 'storefront.order.pay',
];

/**
 * Cặp không có đầu vào cần validate (định danh nằm trên URL/phiên) hoặc có lý do riêng — mỗi mục ghi lý do.
 *
 * @var array<string, string>
 */
const STOREFRONT_NO_INPUT = [
    'storefront.cart.remove' => 'dòng giỏ nằm trên URL',
    'storefront.order.returns.cancel' => 'yêu cầu đổi trả nằm trên URL',
    'storefront.order.cod' => 'đơn nằm trên URL',
    'storefront.account.logout' => 'chỉ cần phiên/token',
    'storefront.account.email.resend' => 'chỉ cần phiên/token',
    'storefront.account.phone.code' => 'chỉ cần phiên/token',
    'storefront.account.delete.code' => 'chỉ cần phiên/token (gửi mã tới liên hệ trên hồ sơ)',
    'storefront.account.unsubscribe.confirm' => 'khách và kênh nằm trên URL có chữ ký (link trong email); API dùng `PUT /me/consents` (ConsentRequest)',
    'storefront.account.addresses.default' => 'Blade chỉ đặt mặc định (id trên URL); API đặt mặc định qua `PUT /me/addresses/{id}` (AddressRequest)',
    'storefront.account.addresses.destroy' => 'địa chỉ nằm trên URL',
];

/** Thân method của action (để tìm validate viết tay). */
function routeActionSource(Route $route): ?string
{
    $action = $route->getAction('uses');
    if (! is_string($action)) {
        return null;
    }
    [$class, $method] = str_contains($action, '@') ? explode('@', $action) : [$action, '__invoke'];
    $reflection = new ReflectionMethod($class, $method);
    $lines = file((string) $reflection->getFileName());

    return implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
}

/**
 * @return array<string, Route> route ghi của storefront Blade (ngôn ngữ mặc định), theo tên
 */
function bladeWriteRoutes(): array
{
    $routes = [];
    foreach (app('router')->getRoutes()->getRoutes() as $route) {
        $name = (string) $route->getName();
        $locale = '/^storefront\.('.implode('|', array_map('preg_quote', StoreLocale::supported())).')\./';
        if (str_starts_with($name, 'storefront.') && preg_match($locale, $name) !== 1 && array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) !== []) {
            $routes[$name] = $route;
        }
    }

    return $routes;
}

/** FormRequest mà action của route nhận (null khi không có). */
function routeFormRequest(Route $route): ?string
{
    $action = $route->getAction('uses');
    if (! is_string($action)) {
        return null;
    }
    [$class, $method] = str_contains($action, '@') ? explode('@', $action) : [$action, '__invoke'];
    foreach ((new ReflectionMethod($class, $method))->getParameters() as $parameter) {
        $type = $parameter->getType();
        if ($type instanceof ReflectionNamedType && ! $type->isBuiltin() && is_subclass_of($type->getName(), FormRequest::class)) {
            return $type->getName();
        }
    }

    return null;
}

it('R37: mọi thao tác ghi của storefront Blade có endpoint Storefront API tương ứng', function () {
    $missing = array_values(array_diff(array_keys(bladeWriteRoutes()), array_keys(STOREFRONT_API_PAIRS), array_keys(STOREFRONT_API_PENDING)));

    expect($missing)->toBe([], 'Thêm endpoint /api/storefront/v1 cho route này rồi khai báo trong STOREFRONT_API_PAIRS (ADR-044)');
});

it('R37: bảng cặp Blade ↔ API trỏ tới route có thật; danh sách chờ không giữ route đã có cặp', function () {
    $routes = app('router')->getRoutes();
    $broken = [];
    foreach (STOREFRONT_API_PAIRS as $blade => $apis) {
        // Route của plugin chỉ đăng ký khi plugin bật.
        if (str_starts_with($blade, 'storefront.p.') && $routes->getByName($blade) === null) {
            continue;
        }
        if ($routes->getByName($blade) === null) {
            $broken[] = "{$blade} (Blade)";
        }
        foreach ($apis as $api) {
            if ($routes->getByName($api) === null) {
                $broken[] = "{$api} (API)";
            }
        }
    }
    // Route của plugin chỉ có khi plugin bật, nên chỉ kiểm: mục chờ đã có cặp thì phải rời danh sách chờ.
    $stale = array_values(array_filter(array_keys(STOREFRONT_API_PENDING), fn (string $name): bool => isset(STOREFRONT_API_PAIRS[$name])));

    expect($broken)->toBe([])->and($stale)->toBe([]);
});

it('R37: cặp đã gom dùng CÙNG một FormRequest ở Blade và API (luật đầu vào viết một lần)', function () {
    $routes = app('router')->getRoutes();
    $diverged = [];
    foreach (STOREFRONT_SHARED_INPUT as $blade) {
        if ($routes->getByName($blade) === null) {
            continue; // route của plugin chưa bật
        }
        $expected = routeFormRequest($routes->getByName($blade));
        foreach (STOREFRONT_API_PAIRS[$blade] as $api) {
            $route = $routes->getByName($api);
            // Endpoint DELETE mang định danh trên URL, không có thân request (vd. bỏ một mục yêu thích).
            if ($route === null || in_array('DELETE', $route->methods(), true)) {
                continue;
            }
            $actual = routeFormRequest($route);
            if ($expected === null || $actual !== $expected) {
                $diverged[] = "{$blade}: ".($expected ?? 'không có FormRequest')." ≠ {$api}: ".($actual ?? 'không có FormRequest');
            }
        }
    }

    expect($diverged)->toBe([]);
});

it('AF1: mọi cặp Blade ↔ API được xếp loại: dùng chung FormRequest hoặc không có đầu vào (có lý do)', function () {
    $classified = [...STOREFRONT_SHARED_INPUT, ...array_keys(STOREFRONT_NO_INPUT)];

    expect(array_values(array_diff(array_keys(STOREFRONT_API_PAIRS), $classified)))->toBe([], 'Cặp mới: dùng chung FormRequest (STOREFRONT_SHARED_INPUT) hoặc ghi lý do ở STOREFRONT_NO_INPUT')
        ->and(array_values(array_intersect(STOREFRONT_SHARED_INPUT, array_keys(STOREFRONT_NO_INPUT))))->toBe([])
        ->and(array_values(array_diff($classified, array_keys(STOREFRONT_API_PAIRS))))->toBe([]);
});

it('AF1: action của cặp Blade ↔ API không validate tay — luật đầu vào ở FormRequest dùng chung', function () {
    $routes = app('router')->getRoutes();
    $inline = [];
    foreach (STOREFRONT_API_PAIRS as $blade => $apis) {
        if (array_key_exists($blade, STOREFRONT_NO_INPUT) && str_contains(STOREFRONT_NO_INPUT[$blade], 'đóng băng')) {
            continue;
        }
        foreach ([$blade, ...$apis] as $name) {
            $route = $routes->getByName($name);
            $source = $route === null ? null : routeActionSource($route);
            if ($source !== null && preg_match('/->validate(WithBag)?\(/', $source) === 1) {
                $inline[] = "{$name} ({$route->getActionName()})";
            }
        }
    }

    expect(array_values(array_unique($inline)))->toBe([]);
});

/**
 * L45 — cùng tầng xử lý: lớp chỉ lo "vận chuyển" dữ liệu theo kênh (đọc/ghi phiên, định dạng response) — không tính khi so.
 *
 * @var list<string>
 */
const STOREFRONT_CHANNEL_ADAPTERS = [
    'Modules\Storefront\Application\NativeCart',
    'Modules\Storefront\Application\CartPresenter',
    'Modules\Storefront\Application\CheckoutPresenter',
    'Modules\Storefront\Application\PaymentPresenter',
    'Modules\Storefront\Application\OrderPresenter',
];

/**
 * Private method của controller Blade chỉ lo việc của kênh web — không đi vào khi dò service: nhận diện khách từ phiên
 * (phía API làm ở middleware `AuthenticateCustomer`), dựng phản hồi cho JS.
 *
 * @var array<string, string>
 */
const STOREFRONT_CHANNEL_HELPERS = [
    'Modules\Storefront\Http\Controllers\Web\AccountController::customer' => 'nhận diện khách từ phiên',
    'Modules\Storefront\Http\Controllers\Web\AccountController::required' => 'nhận diện khách từ phiên',
    'Modules\Storefront\Http\Controllers\Web\AccountSettingsController::required' => 'nhận diện khách từ phiên',
    'Modules\Storefront\Http\Controllers\Web\CartController::payload' => 'phản hồi JSON cho JS (mini-cart HTML, mã giảm giá đang giữ để hiển thị)',
];

/**
 * Cặp Blade ↔ API mà service tầng Application/Contracts hai phía dùng KHÁC nhau — mỗi mục ghi lý do. Danh sách chỉ được
 * ngắn lại; khác biệt mới mà không ghi lý do → đỏ.
 *
 * @var array<string, string>
 */
const STOREFRONT_SERVICE_DIFFERENCES = [
    'storefront.checkout.store' => 'form checkout Blade có ô mã giảm giá ghi vào giỏ (CartVoucher) — app gọi PUT /carts/{id}/vouchers riêng; đặt hàng/báo giá cùng Checkout',
    'storefront.account.authenticate' => 'gộp giỏ vãng lai vào khách: Blade theo giỏ trong phiên (CustomerSignIn → NativeCart), API theo cart_id + token (Carts::attachToCustomer); đăng nhập cùng CustomerSessions',
    'storefront.account.register.store' => 'tự chấp nhận đăng ký (0.5.114) đăng nhập ngay: gộp giỏ như đăng nhập — Blade CustomerSignIn, API Carts::attachToCustomer; đăng ký cùng CustomerSessions',
    'storefront.cart.update' => 'giỏ mini Blade cần dòng và số lượng trước khi đổi để báo thay đổi (CartLineUpdater, không dựng giỏ trước khi sửa) — API chỉ trả giỏ (Carts::updateLine); cùng CartService',
    'storefront.cart.remove' => 'giỏ mini Blade cần dòng vừa xoá để báo thay đổi (CartLineRemover) — API chỉ trả giỏ (Carts::removeLine); cùng CartService',
    'storefront.account.login.phone.verify' => 'như đăng nhập: gộp giỏ — Blade CustomerSignIn, API Carts::attachToCustomer; xác thực cùng CustomerSessions',
    'storefront.account.register.otp.verify' => 'như đăng nhập: gộp giỏ — Blade CustomerSignIn, API Carts::attachToCustomer; xác minh cùng CustomerSessions',
];

/**
 * Service tầng Application/Contracts mà action của route dùng: tham số của action + property constructor được dùng trong
 * thân action và trong private method nó gọi (đệ quy trong cùng class). Bỏ FormRequest/DTO và lớp vận chuyển theo kênh.
 *
 * @return list<string>
 */
function routeServices(Route $route): array
{
    $action = $route->getAction('uses');
    if (! is_string($action)) {
        return [];
    }
    [$class, $method] = str_contains($action, '@') ? explode('@', $action) : [$action, '__invoke'];
    // Route khai báo `\Modules\…`: bỏ `\` đầu để so được với tên lớp từ Reflection (không thì không đi vào private method).
    $class = ltrim($class, '\\');
    $reflection = new ReflectionClass($class);
    $types = [];
    foreach ($reflection->getConstructor()?->getParameters() ?? [] as $parameter) {
        $type = $parameter->getType();
        if ($type instanceof ReflectionNamedType && ! $type->isBuiltin()) {
            $types['$this->'.$parameter->getName()] = $type->getName();
        }
    }
    $lines = file((string) $reflection->getFileName());
    $body = fn (string $name): string => (fn (ReflectionMethod $m): string => implode('', array_slice($lines, $m->getStartLine() - 1, $m->getEndLine() - $m->getStartLine() + 1)))(new ReflectionMethod($class, $name));

    $found = [];
    foreach ((new ReflectionMethod($class, $method))->getParameters() as $parameter) {
        $type = $parameter->getType();
        if ($type instanceof ReflectionNamedType && ! $type->isBuiltin()) {
            $found[] = $type->getName();
        }
    }
    $queue = [$method];
    $seen = [];
    while ($queue !== []) {
        $name = array_shift($queue);
        if (isset($seen[$name]) || ($name !== $method && array_key_exists("{$class}::{$name}", STOREFRONT_CHANNEL_HELPERS))) {
            continue;
        }
        $seen[$name] = true;
        $source = $body($name);
        foreach ($types as $property => $type) {
            if (preg_match('/'.preg_quote($property, '/').'\b/', $source) === 1) {
                $found[] = $type;
            }
        }
        preg_match_all('/\$this->([a-zA-Z_]+)\(/', $source, $calls);
        foreach ($calls[1] as $called) {
            if ($reflection->hasMethod($called) && $reflection->getMethod($called)->getDeclaringClass()->getName() === $class) {
                $queue[] = $called;
            }
        }
    }

    return array_values(array_unique(array_filter($found, fn (string $type): bool => preg_match('/^Modules\\\\[A-Za-z]+\\\\(Contracts|Application)\\\\/', $type) === 1
        && preg_match('/\\\\Contracts\\\\(Requests|Data)\\\\/', $type) !== 1
        && is_subclass_of($type, FormRequest::class) === false
        && ! in_array($type, STOREFRONT_CHANNEL_ADAPTERS, true))));
}

it('L45: mỗi cặp Blade ↔ API gọi cùng service tầng Application/Contracts (khác nhau phải ghi lý do)', function () {
    $routes = app('router')->getRoutes();
    $diverged = [];
    $explained = [];
    foreach (STOREFRONT_API_PAIRS as $blade => $apis) {
        $bladeRoute = $routes->getByName($blade);
        if ($bladeRoute === null) {
            continue; // route của plugin chưa bật
        }
        $bladeServices = routeServices($bladeRoute);
        $apiServices = array_values(array_unique(array_merge(...array_map(fn (string $api): array => ($route = $routes->getByName($api)) === null ? [] : routeServices($route), $apis))));
        $onlyBlade = array_values(array_diff($bladeServices, $apiServices));
        $onlyApi = array_values(array_diff($apiServices, $bladeServices));
        if ($onlyBlade === [] && $onlyApi === []) {
            continue;
        }
        if (array_key_exists($blade, STOREFRONT_SERVICE_DIFFERENCES)) {
            $explained[] = $blade;

            continue;
        }
        $short = fn (array $classes): string => implode(', ', array_map(fn (string $c): string => preg_replace('/^Modules\\\\/', '', $c), $classes)) ?: '—';
        $diverged[] = "{$blade}: chỉ Blade dùng [{$short($onlyBlade)}], chỉ API dùng [{$short($onlyApi)}]";
    }
    $stale = array_values(array_diff(array_keys(STOREFRONT_SERVICE_DIFFERENCES), $explained, array_filter(array_keys(STOREFRONT_SERVICE_DIFFERENCES), fn (string $name): bool => $routes->getByName($name) === null)));

    expect($diverged)->toBe([], 'Blade và API phải gọi cùng service (ADR-044) — sửa phía lệch, hoặc ghi lý do ở STOREFRONT_SERVICE_DIFFERENCES')
        ->and($stale)->toBe([], 'Cặp đã khớp: bỏ khỏi STOREFRONT_SERVICE_DIFFERENCES');
});

/**
 * AF2 — phía đọc: trang Blade GET → endpoint Storefront API GET cho cùng dữ liệu (app/headless dựng được cùng màn hình).
 *
 * @var array<string, list<string>>
 */
const STOREFRONT_API_READ_PAIRS = [
    'storefront.home' => ['api.storefront.v1.pages.home', 'api.storefront.v1.store.show', 'api.storefront.v1.menus.show'],
    'storefront.categories' => ['api.storefront.v1.categories.index'],
    'storefront.collections' => ['api.storefront.v1.collections.index', 'api.storefront.v1.products.index'],
    'storefront.collection' => ['api.storefront.v1.collections.show', 'api.storefront.v1.products.index'],
    'storefront.category' => ['api.storefront.v1.categories.show', 'api.storefront.v1.products.index'],
    'storefront.brands' => ['api.storefront.v1.brands.index', 'api.storefront.v1.products.index'],
    'storefront.brand' => ['api.storefront.v1.brands.show', 'api.storefront.v1.products.index'],
    'storefront.search' => ['api.storefront.v1.products.index', 'api.storefront.v1.search.suggestions'],
    'storefront.product' => ['api.storefront.v1.products.show'],
    'storefront.cart' => ['api.storefront.v1.carts.show', 'api.storefront.v1.me.cart'],
    'storefront.checkout' => ['api.storefront.v1.carts.show', 'api.storefront.v1.me.addresses.index', 'api.storefront.v1.address.regions'],
    'storefront.order' => ['api.storefront.v1.orders.show', 'api.storefront.v1.payments.show'],
    'storefront.track' => ['api.storefront.v1.orders.track'],
    'storefront.account' => ['api.storefront.v1.me.show', 'api.storefront.v1.me.orders.index'],
    'storefront.account.orders' => ['api.storefront.v1.me.orders.index'],
    'storefront.account.order' => ['api.storefront.v1.me.orders.show'],
    'storefront.account.profile' => ['api.storefront.v1.me.show', 'api.storefront.v1.me.consents.index'],
    'storefront.account.addresses' => ['api.storefront.v1.me.addresses.index'],
    'storefront.account.addresses.create' => ['api.storefront.v1.address.regions', 'api.storefront.v1.address.cities'],
    'storefront.account.addresses.edit' => ['api.storefront.v1.me.addresses.index', 'api.storefront.v1.address.cities'],
    'storefront.account.export' => ['api.storefront.v1.me.export'],
    'storefront.account.delete' => ['api.storefront.v1.me.deletion'],
];

/**
 * Trang GET chỉ có trên web — mỗi mục có lý do (ADR-044 §3: phần trình bày web, form thuần, link trong email).
 *
 * @var array<string, string>
 */
const STOREFRONT_WEB_ONLY_PAGES = [
    'storefront.session' => '"đường ống" của Blade khi trang cache CDN (CSRF, flash, lỗi form) — không phải dữ liệu cửa hàng',
    'storefront.robots' => 'trình bày web (SEO)',
    'storefront.sitemap' => 'trình bày web (SEO)',
    'storefront.sitemap.page' => 'trình bày web (SEO)',
    'storefront.account.login' => 'form thuần; app gọi POST /auth/login (và GET /auth/social cho nút đăng nhập mạng xã hội)',
    'storefront.account.login.phone' => 'form thuần (nhập số, nhập mã); app gọi POST /auth/phone/code và POST /auth/phone/login, biết đang bật qua `phone_login` của GET /store',
    'storefront.account.register' => 'form thuần; app gọi POST /auth/register',
    'storefront.account.register.otp' => 'form nhập mã thuần (SĐT trong phiên); app gọi POST /auth/register/verify-otp',
    'storefront.account.password.forgot' => 'form thuần; app gọi POST /auth/password/forgot',
    'storefront.account.password.reset' => 'link trong email mở form; app gọi POST /auth/password/reset',
    'storefront.account.register.verify' => 'link trong email; app gọi POST /auth/register/verify',
    'storefront.account.email.verify' => 'link trong email; app gọi POST /auth/email/verify',
    'storefront.account.unsubscribe' => 'link huỷ nhận tin trong email marketing (có chữ ký, không cần đăng nhập) chỉ hỏi lại; app tắt đồng ý qua PUT /me/consents',
    'storefront.payment.return' => 'điểm cổng thanh toán trả khách về (HandlesReturn): chỉ chuyển hướng tới trang đơn kèm thông báo, không hiện dữ liệu, không ghi nhận thanh toán; app hỏi GET /payments/{payment}; storefront ngoài dùng GET /payments/{gateway}/return (G1)',
];

/** @return array<string, list<string>> cặp của Core và cặp plugin tự khai */
function storefrontApiReadPairs(): array
{
    return array_merge(STOREFRONT_API_READ_PAIRS, ...array_values(pluginDeclarations('api_read_pairs')));
}

/** @return array<string, string> */
function storefrontWebOnlyPages(): array
{
    return array_merge(STOREFRONT_WEB_ONLY_PAGES, ...array_values(pluginDeclarations('web_only_pages')));
}

it('AF2: mọi trang Blade GET có endpoint Storefront API GET cho cùng dữ liệu, hoặc ghi lý do chỉ có trên web', function () {
    $missing = [];
    foreach (app('router')->getRoutes()->getRoutes() as $route) {
        $name = (string) $route->getName();
        $locale = '/^storefront\.('.implode('|', array_map('preg_quote', StoreLocale::supported())).')\./';
        if (! str_starts_with($name, 'storefront.') || preg_match($locale, $name) === 1 || ! in_array('GET', $route->methods(), true)) {
            continue;
        }
        if (! array_key_exists($name, storefrontApiReadPairs()) && ! array_key_exists($name, storefrontWebOnlyPages())) {
            $missing[] = $name;
        }
    }

    expect($missing)->toBe([], 'Trang Blade mới: thêm endpoint API GET trước rồi khai báo ở STOREFRONT_API_READ_PAIRS (hoặc lý do ở STOREFRONT_WEB_ONLY_PAGES); trang của plugin khai ở Tests/architecture.php của plugin');
});

it('AF2: bảng trang Blade ↔ API đọc trỏ tới route GET có thật', function () {
    $routes = app('router')->getRoutes();
    $broken = [];
    foreach (storefrontApiReadPairs() as $blade => $apis) {
        $plugin = str_starts_with($blade, 'storefront.p.');
        if ($routes->getByName($blade) === null) {
            if (! $plugin) {
                $broken[] = "{$blade}: không có route Blade";
            }

            continue;
        }
        foreach ($apis as $api) {
            $route = $routes->getByName($api);
            if ($route === null || ! in_array('GET', $route->methods(), true)) {
                $broken[] = "{$blade} → {$api}: không có route GET";
            }
        }
    }

    expect($broken)->toBe([])
        ->and(array_values(array_intersect(array_keys(storefrontApiReadPairs()), array_keys(storefrontWebOnlyPages()))))->toBe([]);
});

/*
 * AF3 — một nguồn cho dữ liệu màn hình (0.5.168): mỗi khoá trang Blade GET của Core nhận (`view('theme::…', [...])`) lấy
 * từ một nguồn dùng chung với Storefront API — class mà controller API cũng dùng (presenter/service), hoặc màn hình ghép
 * từ API có ghi ở api.md — hoặc ghi rõ "view-only: <lý do>" (trạng thái form, phân trang, phần trình bày dựng lại từ cùng
 * dữ liệu). Thêm khoá mới mà không khai nguồn → đỏ: tính trong presenter dùng chung rồi trả qua API trước.
 */

/** Màn hình ghép từ nhiều endpoint API (không có endpoint riêng): class → tiêu đề mục trong api.md. */
const STOREFRONT_SCREEN_COMPOSITIONS = [
    'CatalogScreens' => 'Màn hình ghép (0.5.167)',
];

/**
 * Trang Blade GET → khoá dữ liệu view (`'khoá'`, `...biểu thức` trải mảng, `=biểu thức` cả mảng) → nguồn: tên ngắn của
 * class dùng chung với API, hoặc "view-only: lý do".
 *
 * @var array<string, array<string, string>>
 */
const STOREFRONT_VIEW_DATA = [
    'storefront.home' => [
        'blocks' => 'PageBlocks',
        '...$screens->homeFallback' => 'CatalogScreens',
    ],
    'storefront.categories' => ['=$screens->categoriesIndex' => 'CatalogScreens'],
    'storefront.collections' => ['=$screens->collectionsIndex' => 'CatalogScreens'],
    'storefront.collection' => [
        'collection' => 'CollectionPages',
        'crumbs' => 'SeoPresenter',
        'meta' => 'SeoPresenter',
        '...$this->listing' => 'ProductViews',
    ],
    'storefront.category' => [
        'category' => 'CatalogPageResolver',
        'crumbs' => 'SeoPresenter',
        'meta' => 'SeoPresenter',
        '...$this->listing' => 'ProductViews',
    ],
    'storefront.brands' => ['=$screens->brandsIndex' => 'CatalogScreens'],
    'storefront.brand' => [
        'brand' => 'CatalogPageResolver',
        'crumbs' => 'SeoPresenter',
        'meta' => 'SeoPresenter',
        '...$this->listing' => 'ProductViews',
    ],
    'storefront.search' => [
        'query' => 'view-only: từ khoá khách gõ (`?q=`) in lại',
        '...$this->listing' => 'ProductViews',
    ],
    'storefront.product' => [
        'product' => 'CatalogPageResolver',
        'page' => 'view-only: ProductPage dựng phần trình bày (gallery, bộ chọn biến thể, CSS) từ cùng `product`; meta/crumbs từ SeoPresenter (= `seo` của API)',
        '=$screens->discontinued' => 'CatalogScreens',
    ],
    'storefront.cart' => [
        'cart' => 'CartPresenter',
        'voucher' => 'CartVoucher',
        'discountSummary' => 'CartVoucher',
    ],
    'storefront.checkout' => [
        'quote' => 'CheckoutPresenter',
        'form' => 'view-only: trạng thái form (giá trị gửi lại, lỗi, điền sẵn từ sổ địa chỉ = GET /me/addresses) — CheckoutForm',
        'vouchers' => 'CartVoucher',
        'voucherNotice' => 'view-only: nhắc mã bị từ chối lúc gửi form (flash) — API trả `rejected_vouchers` trong quote',
        'idempotencyKey' => 'view-only: khoá chống gửi trùng sinh cho form; client API tự sinh `Idempotency-Key`',
        'address' => 'AddressOptions',
    ],
    'storefront.order' => [
        'deliveryLines' => 'view-only: `shipping_address` của đơn (API trả từng trường) ghép thành dòng in',
        'order' => 'OrderPresenter',
        'returnForm' => 'ReturnFormPresenter',
        'payment' => 'OrderPresenter',
    ],
    'storefront.track' => ['order' => 'view-only: trang tra cứu trống (chưa có đơn); kết quả tra cứu là OrderPresenter như GET /orders/track'],
    'storefront.account' => [
        'customer' => 'CustomerSessions',
        'recentOrders' => 'OrderPresenter',
    ],
    'storefront.account.orders' => [
        'orders' => 'OrderPresenter',
        'page' => 'view-only: phân trang (API: `meta` của GET /me/orders)',
        'pages' => 'view-only: phân trang (API: `meta` của GET /me/orders)',
    ],
    'storefront.account.order' => [
        'deliveryLines' => 'view-only: `shipping_address` của đơn (API trả từng trường) ghép thành dòng in',
        'order' => 'OrderPresenter',
        'returnForm' => 'ReturnFormPresenter',
        'cancellationReasons' => 'OrderPresenter',
    ],
    'storefront.account.profile' => [
        'customer' => 'CustomerSessions',
        'marketingEmail' => 'CustomerAccounts',
        'canVerifyPhone' => 'CustomerAccounts',
        'phoneCodeSent' => 'view-only: trạng thái form (flash) sau khi gửi mã',
    ],
    'storefront.account.addresses' => ['addresses' => 'CustomerSessions'],
    'storefront.account.addresses.create' => [
        'address' => 'view-only: địa chỉ đang sửa (null khi thêm) — GET /me/addresses',
        'format' => 'AddressOptions',
    ],
    'storefront.account.addresses.edit' => [
        'address' => 'view-only: địa chỉ đang sửa — một phần tử của GET /me/addresses',
        'format' => 'AddressOptions',
    ],
    // Trả file tải về, không dựng trang.
    'storefront.account.export' => [],
    'storefront.account.delete' => [
        'customer' => 'CustomerSessions',
        'blockers' => 'CustomerAccounts',
        'codeSent' => 'view-only: đã gửi mã xác nhận (flash phiên); API: POST /me/delete/code trả 202',
    ],
];

/**
 * Dữ liệu truyền cho `view('theme::pages.…', …)` trong một đoạn mã: khoá chuỗi cấp 1 của mảng (`'key'`), mảng trải
 * (`...$screens->homeFallback`) hoặc cả đối số là một biểu thức (`=$screens->categoriesIndex`).
 *
 * @return list<string>
 */
function themeViewDataKeys(string $source): array
{
    $tokens = array_values(array_filter(token_get_all('<?php '.$source), fn (mixed $t): bool => ! is_array($t) || ! in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG], true)));
    $text = fn (mixed $t): string => is_array($t) ? $t[1] : $t;
    $keys = [];
    $count = count($tokens);
    for ($i = 0; $i < $count - 3; $i++) {
        if ($text($tokens[$i]) !== 'view' || $text($tokens[$i + 1]) !== '(' || ! str_starts_with(trim($text($tokens[$i + 2]), '\'"'), 'theme::pages.')) {
            continue;
        }
        if ($text($tokens[$i + 3]) !== ',') {
            continue;
        }
        $j = $i + 4;
        if ($text($tokens[$j]) !== '[') {
            // Cả mảng dữ liệu là một biểu thức: ghi tới dấu '(' đầu tiên.
            $expr = '';
            while ($j < $count && ! in_array($text($tokens[$j]), ['(', ',', ')'], true)) {
                $expr .= $text($tokens[$j++]);
            }
            $keys[] = '='.$expr;

            continue;
        }
        $depth = 0;
        $start = true;
        for ($j++; $j < $count; $j++) {
            $t = $text($tokens[$j]);
            if (in_array($t, ['[', '(', '{'], true) || (is_array($tokens[$j]) && in_array($tokens[$j][0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                $depth++;
            } elseif (in_array($t, [']', ')', '}'], true)) {
                if ($depth === 0) {
                    break;
                }
                $depth--;
            } elseif ($depth === 0 && $t === ',') {
                $start = true;

                continue;
            }
            if ($start && $depth === 0) {
                if ($t === '...') {
                    $expr = '...';
                    $k = $j + 1;
                    while ($k < $count && ! in_array($text($tokens[$k]), ['(', ',', ']'], true)) {
                        $expr .= $text($tokens[$k++]);
                    }
                    $keys[] = $expr;
                } elseif (is_array($tokens[$j]) && $tokens[$j][0] === T_CONSTANT_ENCAPSED_STRING) {
                    $keys[] = trim($t, '\'"');
                }
                $start = false;
            }
        }
    }

    return array_values(array_unique($keys));
}

/**
 * Khoá dữ liệu view của action của route, kể cả trong method `$this->…()` cùng class mà action gọi (form dùng chung).
 *
 * @return list<string>
 */
function routeViewDataKeys(Route $route): array
{
    $action = (string) $route->getAction('uses');
    [$class, $method] = str_contains($action, '@') ? explode('@', $action) : [$action, '__invoke'];
    $source = function (string $method) use ($class): string {
        $reflection = new ReflectionMethod($class, $method);
        $lines = file((string) $reflection->getFileName());

        return implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
    };
    $code = $source($method);
    $keys = themeViewDataKeys($code);
    preg_match_all('/\$this->(\w+)\(/', $code, $calls);
    foreach (array_unique($calls[1]) as $called) {
        if (method_exists($class, $called) && str_contains($helper = $source($called), "view('theme::pages.")) {
            $keys = [...$keys, ...themeViewDataKeys($helper)];
        }
    }

    return array_values(array_unique($keys));
}

/**
 * Tên ngắn các class mà controller Storefront API (Core) dùng — nguồn dữ liệu chung với Blade.
 *
 * @return list<string>
 */
function storefrontApiSources(): array
{
    $names = [];
    foreach (app('router')->getRoutes()->getRoutes() as $route) {
        $action = $route->getAction('uses');
        if (! str_starts_with((string) $route->getName(), 'api.storefront.v1.') || ! is_string($action)) {
            continue;
        }
        $file = (string) (new ReflectionClass(explode('@', $action)[0]))->getFileName();
        preg_match_all('/^use [\w\\\\]+\\\\(\w+);$/m', (string) file_get_contents($file), $uses);
        $names = [...$names, ...$uses[1]];
    }

    return array_values(array_unique($names));
}

it('AF3: mọi khoá dữ liệu trang Blade GET của Core có nguồn dùng chung với Storefront API, hoặc ghi lý do view-only', function () {
    $routes = app('router')->getRoutes();
    $sources = storefrontApiSources();
    $apiMd = (string) file_get_contents(base_path('docs/06-api/api.md'));
    $problems = [];
    foreach (array_keys(storefrontApiReadPairs()) as $name) {
        if (! str_starts_with($name, 'storefront.p.') && ! array_key_exists($name, STOREFRONT_VIEW_DATA)) {
            $problems[] = "{$name}: chưa khai ở STOREFRONT_VIEW_DATA";
        }
    }
    foreach (STOREFRONT_VIEW_DATA as $name => $declared) {
        $route = $routes->getByName($name);
        if ($route === null) {
            $problems[] = "{$name}: không có route";

            continue;
        }
        $keys = routeViewDataKeys($route);
        foreach (array_diff($keys, array_keys($declared)) as $key) {
            $problems[] = "{$name} → {$key}: chưa khai nguồn";
        }
        foreach (array_diff(array_keys($declared), $keys) as $key) {
            $problems[] = "{$name} → {$key}: khai nhưng view không còn nhận";
        }
        foreach ($declared as $key => $source) {
            $valid = str_starts_with($source, 'view-only: ')
                || in_array($source, $sources, true)
                || (array_key_exists($source, STOREFRONT_SCREEN_COMPOSITIONS) && str_contains($apiMd, STOREFRONT_SCREEN_COMPOSITIONS[$source]));
            if (! $valid) {
                $problems[] = "{$name} → {$key}: nguồn `{$source}` không được controller Storefront API nào dùng (và không phải màn hình ghép ghi ở api.md)";
            }
        }
    }

    expect($problems)->toBe([], 'Dữ liệu trang Blade phải lấy từ presenter/service dùng chung với Storefront API (khai ở STOREFRONT_VIEW_DATA) — hoặc "view-only: lý do"');
});

it('AF3: bộ đọc khoá view nhận đúng mảng, mảng trải và biểu thức', function () {
    expect(themeViewDataKeys("return view('theme::pages.x', ['a' => \$x, 'b' => ['c' => 1], ...\$this->listing(\$r)]);"))->toBe(['a', 'b', '...$this->listing'])
        ->and(themeViewDataKeys("return response()->view('theme::pages.y', \$screens->discontinued(\$g), 410);"))->toBe(['=$screens->discontinued'])
        ->and(themeViewDataKeys("return view('admin::x', ['a' => 1]) . view('theme::partials.mini-cart', \$data);"))->toBe([]);
});

it('R37: JS và view của theme/plugin không gọi endpoint JSON riêng ngoài Storefront API', function () {
    // Ngoại lệ duy nhất: /_vani/phien — "đường ống" của Blade khi trang được cache CDN (CSRF của form, flash, lỗi form lần
    // gửi trước); không phải dữ liệu cửa hàng (ADR-044).
    $allowed = ['/_vani/phien', "'storefront.session'"];
    $pattern = '#/_vani/[a-z]+|storefront\.session\.[a-z]+|p/vani-[a-z-]+/(ids|merge)|(?<!x\.)vani-[a-z-]+\.(ids|merge)\b#';
    $offenders = [];
    $roots = [...glob(base_path('custom/theme/*'), GLOB_ONLYDIR), ...array_values(pluginPaths())];
    foreach ($roots as $root) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = (string) $file;
            if (! preg_match('/\.(js|blade\.php)$/', $path) || str_contains($path, '/Tests/')) {
                continue;
            }
            foreach (file($path) ?: [] as $number => $line) {
                if (preg_match_all($pattern, $line, $matches) > 0 && array_diff($matches[0], $allowed) !== []) {
                    $offenders[] = substr($path, strlen(base_path()) + 1).':'.($number + 1);
                }
            }
        }
    }

    expect($offenders)->toBe([], 'Gọi Storefront API (phiên cùng nguồn, ADR-044) thay cho endpoint JSON riêng');
});

/**
 * Plugin có trang Blade nhưng KHÔNG cần Storefront API (A5, ADR-044): trang chỉ là điểm quay về/trình bày, không mang
 * dữ liệu cửa hàng mà client khác cần.
 *
 * @var array<string, string>
 */
const PLUGIN_PAGES_WITHOUT_API = [
];

/**
 * @return array<string, string> plugin id → mã nguồn ServiceProvider
 */
function pluginProviders(): array
{
    $providers = [];
    foreach (pluginGlob('vanishop.json') as $manifest) {
        $id = json_decode((string) file_get_contents($manifest), true, flags: JSON_THROW_ON_ERROR)['id'];
        $providers[$id] = implode("\n", array_map('file_get_contents', glob(dirname($manifest).'/*ServiceProvider.php')));
    }

    return $providers;
}

it('R37: plugin có trang storefront (storefrontPages/accountRoutes) phải có Storefront API cho cùng dữ liệu (storefrontRoutes)', function () {
    $missing = [];
    $stale = [];
    foreach (pluginProviders() as $id => $source) {
        $hasPages = preg_match('/\$this->(storefrontPages|accountRoutes)\(/', $source) === 1;
        $hasApi = preg_match('/\$this->storefrontRoutes\(/', $source) === 1;
        if ($hasPages && ! $hasApi && ! array_key_exists($id, PLUGIN_PAGES_WITHOUT_API)) {
            $missing[] = $id;
        }
        if (array_key_exists($id, PLUGIN_PAGES_WITHOUT_API) && (! $hasPages || $hasApi)) {
            $stale[] = $id;
        }
    }

    expect($missing)->toBe([], 'Thêm storefrontRoutes() cho dữ liệu của trang (ADR-044), hoặc ghi lý do vào PLUGIN_PAGES_WITHOUT_API')
        ->and($stale)->toBe([], 'Bỏ plugin này khỏi PLUGIN_PAGES_WITHOUT_API');
});

it('R37: plugin có storefrontRoutes() mô tả API trong openapi.json và test của plugin đối chiếu route + response với nó', function () {
    $missing = [];
    foreach (pluginGlob('vanishop.json') as $manifest) {
        $dir = dirname($manifest);
        $source = implode("\n", array_map('file_get_contents', glob("{$dir}/*ServiceProvider.php")));
        if (preg_match('/\$this->storefrontRoutes\(/', $source) !== 1) {
            continue;
        }
        $tests = implode("\n", array_map('file_get_contents', glob("{$dir}/Tests/Feature/*.php") ?: []));
        foreach ([
            'openapi.json' => is_file("{$dir}/openapi.json"),
            'assertRoutesDocumented' => str_contains($tests, 'assertRoutesDocumented('),
            'assertResponse' => str_contains($tests, 'assertResponse('),
        ] as $requirement => $met) {
            if (! $met) {
                $missing[] = basename($dir).": {$requirement}";
            }
        }
    }

    expect($missing)->toBe([], 'Xem plugin-system §10b: openapi.json + Modules\Extension\Testing\StorefrontApiContract trong test của plugin');
});

it('R37: mã lỗi trong openapi.json của plugin khai thân theo error.v1 của Core (G31, 0.5.161), mọi thao tác khai 429 (G23, 0.5.162)', function () {
    $problems = [];
    foreach (pluginGlob('openapi.json') as $file) {
        $spec = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        foreach (StorefrontApiContract::undeclaredErrorBodies($spec, dirname($file)) as $problem) {
            $problems[] = basename(dirname($file)).": {$problem}";
        }
        foreach (StorefrontApiContract::undeclaredRateLimits($spec) as $problem) {
            $problems[] = basename(dirname($file)).": {$problem} thiếu 429";
        }
    }

    expect($problems)->toBe([], 'Khai `content.application/json.schema.$ref` tới '.StorefrontApiContract::ERROR_SCHEMA.' (đường dẫn tương đối từ thư mục plugin)');
});

it('R26: StorefrontDisplay của plugin chạy bộ contract test (ADR-065)', function () {
    $problems = [];
    foreach (pluginGlob('vanishop.json') as $manifest) {
        $dir = dirname($manifest);
        $tests = implode("\n", array_map('file_get_contents', glob("{$dir}/Tests/Feature/*.php") ?: []));
        foreach (glob("{$dir}/Infrastructure/*.php") ?: [] as $file) {
            $class = basename($file, '.php');
            if (str_contains((string) file_get_contents($file), 'implements StorefrontDisplay')
                && preg_match("/StorefrontDisplayContract::define\([^;]*{$class}::class/", $tests) !== 1) {
                $problems[] = basename($dir).": {$class} chưa chạy StorefrontDisplayContract";
            }
        }
    }

    expect($problems)->toBe([]);
});

it('R37: StorefrontEnricher của plugin công bố schema `extension.<resource>` trong openapi.json và chạy bộ contract test (G47)', function () {
    $problems = [];
    foreach (pluginGlob('vanishop.json') as $manifest) {
        $dir = dirname($manifest);
        $plugin = basename($dir);
        $resources = [];
        $tests = implode("\n", array_map('file_get_contents', glob("{$dir}/Tests/Feature/*.php") ?: []));
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $file) {
            $relative = substr((string) $file, strlen($dir) + 1);
            if (! str_ends_with($relative, 'Enricher.php') || str_starts_with($relative, 'Tests/')) {
                continue;
            }
            $class = "Plugin\\{$plugin}\\".str_replace('/', '\\', substr($relative, 0, -4));
            $reflection = new ReflectionClass($class);
            if (! $reflection->implementsInterface(StorefrontEnricher::class) || ! $reflection->isInstantiable()) {
                continue;
            }
            $resources[] = 'extension.'.$reflection->newInstanceWithoutConstructor()->resource();
            if (preg_match('/StorefrontEnricherContract::define\([^;]*'.$reflection->getShortName().'::class/', $tests) !== 1) {
                $problems[] = "{$plugin}: {$reflection->getShortName()} chưa chạy StorefrontEnricherContract";
            }
        }
        $spec = is_file("{$dir}/openapi.json") ? json_decode((string) file_get_contents("{$dir}/openapi.json"), true, flags: JSON_THROW_ON_ERROR) : [];
        $declared = array_values(array_filter(array_keys($spec['components']['schemas'] ?? []), fn (string $key): bool => str_starts_with($key, 'extension.')));
        foreach (array_diff($resources, $declared) as $key) {
            $problems[] = "{$plugin}: openapi.json thiếu {$key}";
        }
        foreach (array_diff($declared, $resources) as $key) {
            $problems[] = "{$plugin}: openapi.json khai {$key} nhưng không có enricher";
        }
    }

    expect($problems)->toBe([], 'Xem plugin-system §10b: components.schemas["extension.<resource>"] + StorefrontEnricherContract');
});

/*
| `throttle:<số>,<số>` không tiền tố đếm chung theo IP cho mọi route cùng dạng (khoá của Laravel không có tên route), nên lượt
| xem sản phẩm chặn được cả huỷ đơn (G50), tìm kiếm Admin chặn được đổi mật khẩu. Mọi route phải có tiền tố
| `throttle:10,1,<tên>` hoặc dùng limiter có tên.
*/
it('G50: route không dùng throttle số thiếu tiền tố, kể cả Admin', function () {
    $files = [base_path('routes/web.php'), ...glob(base_path('modules/*/Http/routes/*.php')), ...pluginGlob('Http/routes/*.php')];
    $bare = array_filter($files, fn (string $file): bool => preg_match('/throttle:\d+(,\d+)?[\'"]/', (string) file_get_contents($file)) === 1);

    expect($files)->not->toBeEmpty()->and(array_values(array_map(fn (string $file): string => str_replace(base_path().'/', '', $file), $bare)))->toBe([]);
});
