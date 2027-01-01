<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Testing\TestResponse;
use Modules\Catalog\Persistence\Models\Attribute;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\LinkType;
use Modules\Catalog\Persistence\Models\ProductCollection;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Application\AuthService;
use Modules\Customer\Application\CustomerSegmentService;
use Modules\Customer\Contracts\AuthProvider;
use Modules\Customer\Contracts\CustomerAccounts;
use Modules\Customer\Persistence\Models\CustomerGroup;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as Cu;
use Modules\Customer\Tests\Feature\Fixtures\FakeAuthProvider;
use Modules\Customer\Tests\Feature\Fixtures\FakeOtpSender;
use Modules\Extension\Contracts\Extensions;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Ordering\Contracts\CustomerOrders;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Payment\Application\GatewayRegistry;
use Modules\Payment\Tests\Feature\Fixtures\FakeOnlineGateway;
use Modules\Pricing\Persistence\Models\PriceList;
use Modules\Returns\Persistence\Models\ReturnRequest;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\StoreClock;
use Tests\Support\JsonSchemaSubset;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../../Customer/Tests/Feature/CustomerTestHelpers.php';

/*
| Hợp đồng /api/storefront/v1 (ADR-044): OpenAPI docs/api/openapi/storefront-v1.json khớp
| route thật, và phản hồi thật (thành công + lỗi) khớp schema mà OpenAPI tham chiếu. Thêm/đổi endpoint hoặc đổi hình
| dạng phản hồi mà không cập nhật OpenAPI/schema → đỏ. Route `x/<plugin>` do plugin tự mô tả.
*/

/** Tập từ khoá mà Tests\Support\JsonSchemaSubset kiểm được — schema dùng từ khoá khác sẽ không được kiểm thật. */
const SUPPORTED_SCHEMA_KEYWORDS = ['$schema', '$id', 'title', 'description', 'type', 'required', 'properties', 'additionalProperties', 'items', 'enum', 'const', 'pattern', 'minimum', 'maxLength', 'format', '$ref', 'anyOf', 'oneOf', 'not'];

function storefrontOpenApi(): array
{
    return json_decode((string) file_get_contents(base_path('docs/api/openapi/storefront-v1.json')), true, flags: JSON_THROW_ON_ERROR);
}

/** Schema phản hồi (file JSON) OpenAPI khai báo cho path + method + status; null khi status không có nội dung. */
function storefrontResponseSchema(string $path, string $method, int $status): ?string
{
    $spec = storefrontOpenApi();
    $response = $spec['paths'][$path][strtolower($method)]['responses'][(string) $status] ?? null;
    expect($response)->not->toBeNull("OpenAPI thiếu {$method} {$path} → {$status}");
    if (isset($response['$ref'])) {
        $response = $spec['components']['responses'][basename($response['$ref'])];
    }
    $ref = $response['content']['application/json']['schema']['$ref'] ?? null;

    return $ref === null ? null : base_path('docs/api/openapi/'.$ref);
}

/**
 * Thao tác đã được kiểm bằng response thật trong lần chạy này (để test cuối đếm thao tác bị bỏ sót).
 *
 * @return array<string, true>
 */
function storefrontContractSeen(?string $operation = null): array
{
    static $seen = [];
    if ($operation !== null) {
        $seen[$operation] = true;
    }

    return $seen;
}

/**
 * Khoá đầu vào (cấp ngoài cùng) mà route Storefront API thật sự validate trong lần chạy này — ghi qua resolver của
 * Validator, nên bắt cả FormRequest lẫn `$request->validate()` trong controller.
 *
 * @param  array<string, mixed>|null  $rules
 * @return array<string, list<string>>
 */
function storefrontValidatedInputs(?string $operation = null, ?array $rules = null): array
{
    static $seen = [];
    if ($operation !== null && $rules !== null) {
        $list = fn (mixed $rule): array => is_array($rule) ? $rule : explode('|', (string) $rule);
        // Khoá bị cấm với API (vd. `items` của CartLineRequest chỉ dành cho form Blade) — bỏ cả khoá con của nó.
        $prohibited = array_keys(array_filter($rules, fn (mixed $rule): bool => in_array('prohibited', $list($rule), true)));
        foreach ($rules as $key => $rule) {
            $top = explode('.', (string) $key)[0];
            if (in_array($top, $prohibited, true) || $top === '*') {
                continue;
            }
            $seen[$operation][$top] = true;
            if (in_array('confirmed', $list($rule), true)) {
                $seen[$operation]["{$top}_confirmation"] = true;
            }
        }
    }

    return array_map(fn (array $keys): array => array_keys($keys), $seen);
}

/** Đầu vào chỉ form Blade gửi (cùng FormRequest với API — AF1), API nhận qua kênh khác. */
const STOREFRONT_CONTRACT_BLADE_ONLY_INPUTS = [
    'POST /orders/{order}/returns' => ['idempotency_key' => 'API gửi header Idempotency-Key'],
];

/**
 * Tên đầu vào OpenAPI khai báo cho một thao tác: query của GET/DELETE, thuộc tính cấp ngoài của requestBody với
 * thao tác ghi (mọi content type).
 *
 * @return list<string>
 */
function storefrontDocumentedInputs(string $path, string $method): array
{
    $spec = storefrontOpenApi();
    $operation = $spec['paths'][$path][strtolower($method)];
    if (in_array($method, ['GET', 'DELETE'], true)) {
        return collect($operation['parameters'] ?? [])->filter(fn (array $p): bool => ($p['in'] ?? null) === 'query')
            ->map(fn (array $p): string => str_replace('[]', '', $p['name']))->values()->all();
    }
    $body = $operation['requestBody'] ?? null;
    if (isset($body['$ref'])) {
        $body = $spec['components']['requestBodies'][basename($body['$ref'])];
    }
    $resolve = function (array $schema) use (&$resolve, $spec): array {
        if (isset($schema['$ref'])) {
            return $resolve($spec['components']['schemas'][basename($schema['$ref'])]);
        }
        $properties = array_keys($schema['properties'] ?? []);
        foreach ($schema['allOf'] ?? [] as $part) {
            $properties = [...$properties, ...$resolve($part)];
        }

        return $properties;
    };

    return collect($body['content'] ?? [])->flatMap(fn (array $content): array => $resolve($content['schema'] ?? []))->unique()->values()->all();
}

/** Thao tác không gọi thành công được trong test, kèm lý do (vẫn được kiểm ở response lỗi). */
/** @var array<string, string> */
const STOREFRONT_CONTRACT_UNREACHABLE = [];

function assertStorefrontContract(TestResponse $response, string $path, string $method): TestResponse
{
    storefrontContractSeen(strtoupper($method).' '.$path);
    $schema = storefrontResponseSchema($path, $method, $response->status());
    if ($schema === null) {
        $mediaType = explode(';', (string) $response->headers->get('Content-Type'), 2)[0];
        $declared = storefrontOpenApi()['paths'][$path][strtolower($method)]['responses'][(string) $response->status()]['content'][$mediaType]['schema']['type'] ?? null;
        if ($declared === 'string') {
            expect($response->getContent())->toBeString()->not->toBeEmpty();

            return $response;
        }
        expect($response->getContent())->toBe('', "{$method} {$path} {$response->status()}: OpenAPI khai báo không có nội dung");

        return $response;
    }
    // closed: response thật không có trường ngoài schema (G17), trừ node khai `additionalProperties`.
    $errors = JsonSchemaSubset::validate($response->json(), $schema, closed: true);
    expect($errors)->toBe([], "{$method} {$path} {$response->status()}: ".implode('; ', $errors));

    return $response;
}

beforeEach(function () {
    C::autoConfirmCod();
    ['brand' => $this->brand, 's' => $this->s, 'm' => $this->m] = C::store();
    $category = T::seed(fn () => Category::factory()->create(['slug' => 'dam-vay']));
    $category->syncTranslations(['vi' => ['name' => 'Đầm váy']]);
    $this->api = Cu::API;

    Validator::resolver(function (mixed $translator, array $data, array $rules, array $messages, array $attributes) {
        $route = request()->route();
        if ($route instanceof Route && str_starts_with((string) $route->getName(), 'api.storefront.v1.')) {
            storefrontValidatedInputs(request()->method().' '.preg_replace('#^api/storefront/v1#', '', $route->uri()), $rules);
        }

        return new Illuminate\Validation\Validator($translator, $data, $rules, $messages, $attributes);
    });
});

it('mọi route /api/storefront/v1 của Core có trong OpenAPI (đúng method) và ngược lại', function () {
    $routes = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn (Route $route): bool => str_starts_with((string) $route->getName(), 'api.storefront.v1.'))
        ->flatMap(fn (Route $route) => collect($route->methods())->reject(fn (string $method): bool => $method === 'HEAD')
            ->map(fn (string $method): string => $method.' '.preg_replace(['#^api/storefront/v1#', '#\{(\w+)\?\}#'], ['', '{$1}'], $route->uri())))
        ->sort()->values()->all();
    $documented = collect(storefrontOpenApi()['paths'])->flatMap(fn (array $operations, string $path) => collect(array_keys($operations))
        ->map(fn (string $method): string => strtoupper($method).' '.$path))->sort()->values()->all();

    expect($documented)->toBe($routes);
});

it('mọi schema OpenAPI tham chiếu tồn tại và chỉ dùng từ khoá test kiểm được', function () {
    $refs = [];
    $spec = storefrontOpenApi();
    array_walk_recursive($spec, function (mixed $value, string|int $key) use (&$refs): void {
        if ($key === '$ref' && str_starts_with((string) $value, '../')) {
            $refs[] = (string) $value;
        }
    });
    $files = [...array_unique($refs), ...array_map(fn (string $file): string => '../schemas/storefront/'.substr($file, strlen(base_path('docs/api/schemas/storefront/'))), glob(base_path('docs/api/schemas/storefront/{,responses/,blocks/}*.json'), GLOB_BRACE))];

    foreach (array_unique($files) as $ref) {
        $file = base_path('docs/api/openapi/'.$ref);
        expect(is_file($file))->toBeTrue("Thiếu schema {$ref}");
        $unsupported = [];
        $walk = function (array $schema, string $at) use (&$walk, &$unsupported, $ref): void {
            foreach (array_diff(array_keys($schema), SUPPORTED_SCHEMA_KEYWORDS) as $keyword) {
                $unsupported[] = "{$ref} {$at}: {$keyword}";
            }
            foreach ($schema['properties'] ?? [] as $name => $property) {
                $walk($property, "{$at}.{$name}");
            }
            if (is_array($schema['items'] ?? null)) {
                $walk($schema['items'], "{$at}[]");
            }
            foreach ([...($schema['anyOf'] ?? []), ...($schema['oneOf'] ?? [])] as $index => $branch) {
                $walk($branch, "{$at}|{$index}");
            }
            if (is_array($schema['not'] ?? null)) {
                $walk($schema['not'], "{$at}!");
            }
        };
        $walk(json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR), '$');
        expect($unsupported)->toBe([]);
    }
    expect($refs)->not->toBeEmpty();
});

/** Node schema được phép không mô tả phần tử, kèm lý do. */
const STOREFRONT_SCHEMA_OPEN_NODES = [
    'store.v1.json $.theme.settings' => 'khoá do theme.json của theme đang hoạt động khai báo (gap G10 của vanishop-nextjs)',
];

it('schema response mô tả phần tử: mọi mảng có items, mọi object có properties hoặc additionalProperties', function () {
    $open = [];
    $walk = function (array $schema, string $file, string $at) use (&$walk, &$open): void {
        $types = (array) ($schema['type'] ?? []);
        if (! isset($schema['$ref'])) {
            if (in_array('array', $types, true) && ! array_key_exists('items', $schema)) {
                $open[] = "{$file} {$at}";
            }
            if (in_array('object', $types, true) && ! isset($schema['properties']) && ! array_key_exists('additionalProperties', $schema)) {
                $open[] = "{$file} {$at}";
            }
        }
        foreach ($schema['properties'] ?? [] as $name => $property) {
            $walk($property, $file, "{$at}.{$name}");
        }
        foreach (['items' => '[]', 'additionalProperties' => '{}'] as $keyword => $suffix) {
            if (is_array($schema[$keyword] ?? null)) {
                $walk($schema[$keyword], $file, $at.$suffix);
            }
        }
        foreach ([...($schema['anyOf'] ?? []), ...($schema['oneOf'] ?? [])] as $index => $branch) {
            $walk($branch, $file, "{$at}|{$index}");
        }
    };
    // Cả schema response và schema khối trang chủ (G15), không chỉ schema tài nguyên.
    foreach (glob(base_path('docs/api/schemas/storefront/{,responses/,blocks/}*.json'), GLOB_BRACE) as $file) {
        $walk(json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR), substr($file, strlen(base_path('docs/api/schemas/storefront/'))), '$');
    }

    expect(array_values(array_diff($open, array_keys(STOREFRONT_SCHEMA_OPEN_NODES))))->toBe([]);
});

it('mọi tham số path được khai báo (in: path, required) và mọi thao tác nhận header ngôn ngữ, kênh', function () {
    $problems = [];
    foreach (storefrontOpenApi()['paths'] as $path => $operations) {
        preg_match_all('/\{(\w+)\}/', $path, $matches);
        foreach ($operations as $method => $operation) {
            $parameters = $operation['parameters'] ?? [];
            $declared = collect($parameters)->filter(fn (array $p): bool => ($p['in'] ?? null) === 'path' && ($p['required'] ?? false) === true)->pluck('name')->sort()->values()->all();
            $expected = collect($matches[1])->sort()->values()->all();
            if ($declared !== $expected) {
                $problems[] = strtoupper($method)." {$path}: path ".implode(',', $declared).' ≠ '.implode(',', $expected);
            }
            $refs = collect($parameters)->pluck('$ref')->filter()->all();
            foreach (['#/components/parameters/Locale', '#/components/parameters/Source', '#/components/parameters/Market'] as $header) {
                if (! in_array($header, $refs, true)) {
                    $problems[] = strtoupper($method)." {$path}: thiếu {$header}";
                }
            }
        }
    }

    expect($problems)->toBe([]);
});

it('thao tác tạo tài nguyên khai báo header Idempotency-Key bắt buộc', function () {
    $spec = storefrontOpenApi();
    expect($spec['components']['parameters']['IdempotencyKey'])->toMatchArray(['name' => 'Idempotency-Key', 'in' => 'header', 'required' => true]);
    foreach (['/checkout/{cart}/orders', '/orders/{order}/returns'] as $path) {
        expect(collect($spec['paths'][$path]['post']['parameters'])->pluck('$ref')->all())->toContain('#/components/parameters/IdempotencyKey');
    }
});

it('khách vãng lai: vỏ trang, catalog, địa chỉ, giỏ, checkout, đơn, thanh toán khớp schema', function () {
    $get = fn (string $uri, string $path, array $headers = []): TestResponse => assertStorefrontContract($this->getJson($this->api.$uri, $headers)->assertSuccessful(), $path, 'GET');

    $get('/robots', '/robots')->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
    $get('/sitemap', '/sitemap')->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
    $get('/store', '/store');
    $get('/store/theme-settings/schema', '/store/theme-settings/schema');
    $get('/menus/header', '/menus/{location}');
    $get('/pages/home', '/pages/home');
    $get('/categories', '/categories');
    // SEO dựng sẵn (0.5.166) trên trang chi tiết: mục đầu breadcrumb là Trang chủ, mục cuối là trang hiện tại.
    expect($get('/categories/dam-vay', '/categories/{slug}')->json('data.seo.breadcrumb.0.label'))->toBe(__('storefront::labels.home'));
    T::seed(fn () => ProductCollection::query()->create(['slug' => 'mua-he', 'status' => 'active']));
    expect($get('/collections/mua-he', '/collections/{slug}')->json('data.seo.json_ld'))->toHaveCount(1);
    expect($get('/collections', '/collections')->json('data.*.slug'))->toBe(['mua-he']);
    $get('/brands', '/brands');
    expect($get("/brands/{$this->brand->slug}", '/brands/{slug}')->json('data.seo.title'))->toBe($this->brand->name);
    $slug = $get('/products', '/products')->json('data.0.slug');
    $product = $get("/products/{$slug}", '/products/{slug}')->json('data');
    $productId = $product['id'];
    expect($product['seo']['json_ld'])->toHaveCount(2)->and(end($product['seo']['breadcrumb']))->toBe(['label' => $product['name'], 'url' => null]);
    $get("/products?ids={$productId}", '/products');
    // Thuộc tính và sản phẩm liên kết (G44, G45): mảng rỗng không kiểm được gì nên dựng dữ liệu thật.
    $lined = T::seed(fn () => Attribute::factory()->create(['code' => 'lined', 'input_type' => 'boolean']));
    $linked = T::product($this->brand->id, ['slug' => 'co-lien-ket', 'attributes' => [$lined->id => false]]);
    $other = T::product($this->brand->id, ['slug' => 'goi-y']);
    $linkType = T::seed(fn () => LinkType::factory()->create(['code' => 'similar']));
    $this->actingAs(T::staff(), 'staff')->post("/admin/catalog/products/{$linked->id}/links", ['link_type_id' => $linkType->id, 'product_codes' => [$other->product_code]])->assertSessionHasNoErrors();
    $linkedDetail = $get('/products/co-lien-ket', '/products/{slug}')->json('data');
    expect($linkedDetail['links'][0]['products'][0]['slug'])->toBe('goi-y')
        ->and($linkedDetail['attributes'][0]['value'])->toBeFalse();
    $get('/search/suggestions?q=đầm', '/search/suggestions');
    $get('/address/VN/regions', '/address/{country}/regions');
    $get('/address/VN/regions/29/cities', '/address/{country}/regions/{region}/cities');
    assertStorefrontContract($this->post("{$this->api}/products/views", ['product_id' => $productId], ['Sec-Fetch-Site' => 'same-origin'])->assertNoContent(), '/products/views', 'POST');
    assertStorefrontContract($this->post("{$this->api}/search/terms", ['q' => 'đầm'], ['Sec-Fetch-Site' => 'same-origin'])->assertNoContent(), '/search/terms', 'POST');

    $created = assertStorefrontContract($this->postJson("{$this->api}/carts")->assertCreated(), '/carts', 'POST');
    $cart = $created->json('data.id');
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $lineId = assertStorefrontContract($this->postJson("{$this->api}/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertOk(), '/carts/{cart}/lines', 'POST')->json('data.lines.0.id');
    $mLine = collect($this->postJson("{$this->api}/carts/{$cart}/lines", ['variant_id' => $this->m->id, 'quantity' => 1], $headers)->assertOk()->json('data.lines'))->firstWhere('variant_id', $this->m->id)['id'];
    assertStorefrontContract($this->patchJson("{$this->api}/carts/{$cart}/lines/{$mLine}", ['quantity' => 2], $headers)->assertOk(), '/carts/{cart}/lines/{line}', 'PATCH');
    assertStorefrontContract($this->deleteJson("{$this->api}/carts/{$cart}/lines/{$mLine}", [], $headers)->assertOk(), '/carts/{cart}/lines/{line}', 'DELETE');
    assertStorefrontContract($this->putJson("{$this->api}/carts/{$cart}/market", ['country' => 'VN'], $headers)->assertOk(), '/carts/{cart}/market', 'PUT');
    assertStorefrontContract($this->putJson("{$this->api}/carts/{$cart}/selection", ['line_ids' => [$lineId]], $headers)->assertOk(), '/carts/{cart}/selection', 'PUT');
    assertStorefrontContract($this->putJson("{$this->api}/carts/{$cart}/vouchers", ['voucher_codes' => ['KHONG-CO']], $headers)->assertOk(), '/carts/{cart}/vouchers', 'PUT');
    assertStorefrontContract($this->getJson("{$this->api}/cart-link?items={$this->s->id}:1,999999:1&voucher=KHONG-CO")->assertOk(), '/cart-link', 'GET');
    assertStorefrontContract($this->postJson("{$this->api}/carts/{$cart}/link", ['items' => "{$this->s->id}:1,999999:1", 'voucher' => 'KHONG-CO'], $headers)->assertOk(), '/carts/{cart}/link', 'POST');
    // Mã sai không được lưu, không có giảm tự động → tóm tắt giảm giá null (khoá vẫn có ở lệnh xem giỏ, 0.5.166).
    expect($get("/carts/{$cart}", '/carts/{cart}', $headers)->json('data'))->toHaveKey('discount_summary', null);
    assertStorefrontContract($this->postJson("{$this->api}/checkout/{$cart}/quote", C::orderPayload(), $headers)->assertOk(), '/checkout/{cart}/quote', 'POST');

    $placed = assertStorefrontContract($this->postJson("{$this->api}/checkout/{$cart}/orders", C::orderPayload(['expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => 'sf-contract-0001'])->assertCreated(), '/checkout/{cart}/orders', 'POST');
    $order = $placed->json('data.id');
    $orderHeaders = ['X-Vani-Order-Token' => $placed->json('data.access_token')];
    $shownOrder = $get("/orders/{$order}", '/orders/{order}', $orderHeaders)->json('data');
    // Lý do huỷ (0.5.166): có khi huỷ được, cùng danh sách ô chọn trang đơn Blade.
    expect(array_column($shownOrder['cancellation_reasons'], 'label', 'code'))->toBe($shownOrder['can_cancel'] ? app(CustomerOrders::class)->cancellationReasons() : []);
    $get("/orders/track?number={$placed->json('data.number')}&phone=0912345678", '/orders/track');
    $get("/payments/{$placed->json('data.payment.id')}", '/payments/{payment}');
    // Return URL của cổng (G1): COD không đọc tham số trả về → 302 về trang chủ storefront, thân rỗng.
    assertStorefrontContract($this->get("{$this->api}/payments/cod/return")->assertRedirect(route('storefront.home', ['thanh-toan' => 'unknown'])), '/payments/{gateway}/return', 'GET');
    assertStorefrontContract($this->postJson("{$this->api}/orders/{$order}/cancel", ['reason' => 'Đổi ý'], $orderHeaders)->assertOk(), '/orders/{order}/cancel', 'POST');
});

it('thêm cả bộ bằng items[] (G39, 0.5.169) khớp schema request và response', function () {
    $created = $this->postJson("{$this->api}/carts")->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $body = ['items' => [['variant_id' => $this->s->id], ['variant_id' => $this->m->id, 'quantity' => 1]]];
    $cart = assertStorefrontContract($this->postJson("{$this->api}/carts/{$created->json('data.id')}/lines", $body, $headers)->assertOk(), '/carts/{cart}/lines', 'POST');
    expect($cart->json('data.lines'))->toHaveCount(2);
});

it('đăng ký tự chấp nhận (201) và qua mã OTP tới SĐT (0.5.114)', function () {
    $register = fn (string $email, string $phone): array => ['full_name' => 'Lan', 'email' => $email, 'phone' => $phone, 'password' => 'mat-khau-123', 'password_confirmation' => 'mat-khau-123', 'accept_terms' => true];
    app(Settings::class)->set('core', AuthService::VERIFICATION_SETTING, AuthService::VERIFY_NONE);
    assertStorefrontContract($this->postJson("{$this->api}/auth/register", $register('lan@example.com', '0987200001'))->assertCreated(), '/auth/register', 'POST');

    Cu::fakeOtp();
    app(Settings::class)->set('core', AuthService::VERIFICATION_SETTING, AuthService::VERIFY_OTP);
    assertStorefrontContract($this->postJson("{$this->api}/auth/register", $register('mai@example.com', '0987200002'))->assertStatus(202), '/auth/register', 'POST');
    assertStorefrontContract($this->postJson("{$this->api}/auth/register/verify-otp", ['phone' => '0987200002', 'code' => FakeOtpSender::$codes['+84987200002|register']])->assertOk(), '/auth/register/verify-otp', 'POST');
});

it('xác minh số điện thoại trong hồ sơ rồi đăng nhập bằng mã khớp schema', function () {
    Cu::fakeOtp();
    app(Settings::class)->set('core', AuthService::PHONE_LOGIN_SETTING, true);
    $auth = Cu::auth(Cu::login($this, '0987200003'));
    assertStorefrontContract($this->postJson("{$this->api}/me/phone/code", [], $auth)->assertStatus(202), '/me/phone/code', 'POST');
    assertStorefrontContract($this->postJson("{$this->api}/me/phone/verify", ['code' => FakeOtpSender::$codes['+84987200003|verify_phone']], $auth)->assertOk(), '/me/phone/verify', 'POST');

    $sent = assertStorefrontContract($this->postJson("{$this->api}/auth/phone/code", ['phone' => '0987200003'])->assertStatus(202), '/auth/phone/code', 'POST');
    assertStorefrontContract($this->postJson("{$this->api}/auth/phone/login", ['challenge_id' => $sent->json('data.challenge_id'), 'code' => FakeOtpSender::$codes['+84987200003|login']])->assertOk(), '/auth/phone/login', 'POST');
});

it('khách: đăng ký (link email), hồ sơ, mật khẩu, sổ địa chỉ, đồng ý nhận tin, đơn, giỏ, giá, xuất dữ liệu, quên mật khẩu, xoá tài khoản', function () {
    $register = ['full_name' => 'Lan', 'email' => 'lan@example.com', 'phone' => '0987100001', 'password' => 'mat-khau-123', 'password_confirmation' => 'mat-khau-123', 'accept_terms' => true];
    assertStorefrontContract($this->postJson("{$this->api}/auth/register", $register)->assertStatus(202), '/auth/register', 'POST');
    $verify = $this->postJson("{$this->api}/auth/register/verify", ['token' => Cu::mailedToken('lan@example.com')])->assertOk();
    assertStorefrontContract($verify, '/auth/register/verify', 'POST');
    $auth = Cu::auth($verify->json('meta.token'));
    Cu::guestOrder($this, $this->s->id, 'sf-contract-me-01', ['phone' => '0912345678', 'email' => 'lan@example.com']);
    $call = fn (string $method, string $uri, string $path, array $body = []): TestResponse => assertStorefrontContract($this->json($method, $this->api.$uri, $body, $auth)->assertSuccessful(), $path, $method);

    $call('GET', '/me', '/me');
    $call('PATCH', '/me', '/me', ['full_name' => 'Lan']);
    // L40: đổi email → email mới chưa xác minh, tự gửi link; gửi lại; bấm link → đã xác minh.
    expect($call('PATCH', '/me', '/me', ['full_name' => 'Lan', 'email' => 'lan.moi@example.com', 'phone' => '0987100002'])->json('data.email_verified'))->toBeFalse();
    assertStorefrontContract($this->postJson("{$this->api}/me/email/verification", [], $auth)->assertStatus(202), '/me/email/verification', 'POST');
    assertStorefrontContract($this->postJson("{$this->api}/auth/email/verify", ['email' => 'lan.moi@example.com', 'token' => Cu::mailedToken('lan.moi@example.com')])->assertOk(), '/auth/email/verify', 'POST')
        ->assertJsonPath('data.email_verified', true);
    $this->postJson("{$this->api}/me/email/verification", [], $auth)->assertStatus(409);
    $this->patchJson("{$this->api}/me", ['full_name' => 'Lan', 'email' => 'lan@example.com', 'phone' => '0987100003'], $auth)->assertOk();
    $call('PUT', '/me/password', '/me/password', ['current_password' => 'mat-khau-123', 'password' => 'mat-khau-moi-123', 'password_confirmation' => 'mat-khau-moi-123']);
    $address = $call('POST', '/me/addresses', '/me/addresses', [
        'full_name' => 'Lan', 'phone' => '0912345678', 'region_code' => '29', 'region' => 'Thành phố Hồ Chí Minh',
        'city_code' => '70101065', 'city' => 'Phường Bến Thành', 'street_line' => '12 Lê Lợi',
    ])->json('data.id');
    $call('PATCH', "/me/addresses/{$address}", '/me/addresses/{address}', ['label' => 'Nhà']);
    $call('GET', '/me/addresses', '/me/addresses');
    $call('DELETE', "/me/addresses/{$address}", '/me/addresses/{address}');
    $call('GET', '/me/consents', '/me/consents');
    $call('PUT', '/me/consents', '/me/consents', ['channel' => 'email', 'purpose' => 'marketing', 'granted' => true]);
    $order = $call('GET', '/me/orders', '/me/orders')->json('data.0.id');
    $call('GET', "/me/orders/{$order}", '/me/orders/{order}');
    $call('GET', '/me/returns', '/me/returns');
    $call('GET', '/me/cart', '/me/cart');
    $call('GET', "/me/prices?variant_ids[]={$this->s->id}", '/me/prices');
    $call('GET', '/me/export', '/me/export');
    // G27: đơn còn mở chặn xoá tài khoản → blockers có phần tử, kiểm theo schema đóng.
    expect($call('GET', '/me/delete', '/me/delete')->json('data.blockers'))->not->toBe([]);
    $call('POST', "/me/orders/{$order}/cancel", '/me/orders/{order}/cancel', ['reason_code' => 'changed_mind']);
    $call('GET', '/me/delete', '/me/delete');
    $call('POST', '/me/delete/code', '/me/delete/code');

    // G29: đăng nhập kèm giỏ vãng lai → meta.cart_id.
    $guest = $this->postJson("{$this->api}/carts")->assertCreated();
    $login = assertStorefrontContract($this->postJson("{$this->api}/auth/login", ['email' => 'lan@example.com', 'password' => 'mat-khau-moi-123', 'cart_id' => $guest->json('data.id')], ['X-Vani-Cart-Token' => $guest->json('meta.token')])->assertOk(), '/auth/login', 'POST');
    expect($login->json('meta.cart_id'))->toBeString();
    assertStorefrontContract($this->postJson("{$this->api}/auth/logout", [], Cu::auth($login->json('meta.token')))->assertNoContent(), '/auth/logout', 'POST');

    $call('POST', '/me/delete', '/me/delete', ['password' => 'mat-khau-moi-123']);

    assertStorefrontContract($this->getJson("{$this->api}/auth/social")->assertOk(), '/auth/social', 'GET');
});

it('đăng nhập mạng xã hội: danh sách nhà cung cấp → start → complete kèm giỏ khớp schema (G32)', function () {
    config(['vanishop.customer.auth_redirect_uris' => ['https://shop.example']]);
    app(Extensions::class)->contribute(AuthProvider::TAG, FakeAuthProvider::class, 'vani.cod');

    expect(assertStorefrontContract($this->getJson("{$this->api}/auth/social")->assertOk(), '/auth/social', 'GET')->json('data.0'))
        ->toBe(['code' => 'fake_id', 'label' => 'Fake ID']);
    $start = assertStorefrontContract($this->postJson("{$this->api}/auth/social/fake_id/start", ['redirect_uri' => 'https://shop.example/cb'])->assertOk(), '/auth/social/{provider}/start', 'POST');
    $guest = $this->postJson("{$this->api}/carts")->assertCreated();
    $complete = $this->postJson("{$this->api}/auth/social/fake_id/complete", ['state' => $start->json('data.state'), 'params' => ['code' => 'email'], 'accept_terms' => true, 'cart_id' => $guest->json('data.id')], ['X-Vani-Cart-Token' => $guest->json('meta.token')]);
    expect(assertStorefrontContract($complete->assertOk(), '/auth/social/{provider}/complete', 'POST')->json('meta.cart_id'))->toBeString();
});

it('giá thành viên: map prices theo variant và products theo sản phẩm có phần tử khớp schema (G33)', function () {
    $vip = T::seed(fn () => CustomerGroup::query()->create(['code' => 'vip', 'name' => 'VIP']));
    T::seed(fn () => PriceList::query()->create([
        'code' => 'vip', 'name' => 'Giá VIP', 'currency_code' => 'VND', 'type' => 'member', 'customer_group_id' => $vip->id, 'priority' => 20, 'status' => 'active',
    ])->prices()->create(['variant_id' => $this->s->id, 'amount' => 250_000]));
    app(Settings::class)->set('core', 'storefront.price_visibility', 'members');
    $token = Cu::login($this);
    app(CustomerSegmentService::class)->assign(Cu::account(), $vip->id, []);

    $productId = $this->s->product->id;
    $prices = assertStorefrontContract($this->getJson("{$this->api}/me/prices?variant_ids[]={$this->s->id}&product_ids[]={$productId}", Cu::auth($token))->assertOk(), '/me/prices', 'GET');
    expect($prices->json("data.prices.{$this->s->id}.amount"))->toBe(250_000)
        ->and($prices->json("data.products.{$productId}.min.formatted"))->toBeString();
});

it('huỷ nhận tin bằng token trong link email khớp schema (G34)', function () {
    config(['vanishop.customer.email_auth.unsubscribe_url' => 'https://shop.example/huy-nhan-tin/{token}']);
    $url = app(CustomerAccounts::class)->unsubscribeUrl(Cu::account()->id, 'email');
    $token = rawurldecode(substr($url, strlen('https://shop.example/huy-nhan-tin/')));

    assertStorefrontContract($this->postJson("{$this->api}/auth/unsubscribe", ['token' => $token])->assertOk(), '/auth/unsubscribe', 'POST');
    assertStorefrontContract($this->postJson("{$this->api}/auth/unsubscribe", ['token' => 'sai'])->assertStatus(422), '/auth/unsubscribe', 'POST');
});

it('quên mật khẩu → link email → đặt mật khẩu mới khớp schema', function () {
    $email = Cu::account()->email;
    assertStorefrontContract($this->postJson("{$this->api}/auth/password/forgot", ['email' => $email])->assertStatus(202), '/auth/password/forgot', 'POST');
    $reset = ['email' => $email, 'token' => Cu::mailedToken($email), 'password' => 'mat-khau-moi-9', 'password_confirmation' => 'mat-khau-moi-9'];
    assertStorefrontContract($this->postJson("{$this->api}/auth/password/reset", $reset)->assertNoContent(), '/auth/password/reset', 'POST');
});

it('sau khi giao: xác nhận đã nhận, đổi trả (gửi, huỷ, báo đã gửi về) khớp schema', function () {
    $created = $this->postJson("{$this->api}/carts")->assertCreated();
    $cart = $created->json('data.id');
    $cartHeaders = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $this->postJson("{$this->api}/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 2], $cartHeaders)->assertOk();
    $placed = $this->postJson("{$this->api}/checkout/{$cart}/orders", C::orderPayload(['expected_total' => 630_000]), [...$cartHeaders, 'Idempotency-Key' => 'sf-contract-ship'])->assertCreated();
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () {
        $shipment = Shipment::query()->latest('id')->first();
        app(FulfillmentService::class)->book($shipment->id, 'T'.$shipment->id);
        foreach ([ShipmentStatus::PickedUp, ShipmentStatus::Delivered] as $status) {
            app(FulfillmentService::class)->updateStatus($shipment->id, $status, "test:{$status->value}", 'staff');
        }
    });
    $order = Order::query()->withoutGlobalScopes()->latest('id')->first();
    $headers = ['X-Vani-Order-Token' => $placed->json('data.access_token')];
    $base = "{$this->api}/orders/{$order->public_id}";
    $returnRequest = 0;
    $request = function () use ($base, $headers, $order, &$returnRequest) {
        $returnRequest++;

        return $this->postJson(
            "{$base}/returns",
            ['lines' => [['order_line_id' => $order->lines()->value('id'), 'quantity' => 1]], 'reason_code' => 'wrong_size'],
            [...$headers, 'Idempotency-Key' => 'return-contract-'.str_pad((string) $returnRequest, 4, '0', STR_PAD_LEFT)],
        );
    };

    $shown = assertStorefrontContract($this->getJson($base, $headers)->assertOk(), '/orders/{order}', 'GET');
    expect($shown->json('data.placed_at'))->toEndWith(StoreClock::now()->format('P'))
        ->and($shown->json('data.returnable.deadline'))->toEndWith(StoreClock::now()->format('P'));

    // Form đổi/trả (G37): dòng còn trả được, lựa chọn đổi cùng mẫu, lý do đang bật.
    $form = assertStorefrontContract($this->getJson("{$base}/returns/form", $headers)->assertOk(), '/orders/{order}/returns/form', 'GET')->json('data');
    expect($form['lines'][0]['id'])->toBe($order->lines()->value('id'))
        ->and($form['lines'][0]['returnable'])->toBe(2)
        ->and(array_column($form['reasons'], 'code'))->toContain('wrong_size');
    // Quá hạn đổi trả: không còn form, thay vì để khách điền xong mới từ chối.
    $this->travel(30)->days();
    expect($this->getJson("{$base}/returns/form", $headers)->assertOk()->json('data'))->toBeNull();
    $this->travelBack();

    $first = assertStorefrontContract($request()->assertCreated(), '/orders/{order}/returns', 'POST')->json('data.returns.0.id');
    $cancelled = assertStorefrontContract($this->postJson("{$base}/returns/{$first}/cancel", [], $headers)->assertOk(), '/orders/{order}/returns/{return}/cancel', 'POST');
    expect(collect($cancelled->json('data.returns'))->firstWhere('id', $first)['status_label'])->toBe(__('storefront::messages.return_statuses.cancelled'));
    $request()->assertCreated();
    $return = ReturnRequest::query()->latest('id')->first();
    $this->actingAs(T::staff(['admin.access', 'returns.view', 'returns.manage']), 'staff')
        ->post("/admin/returns/returns/{$return->id}/transition", ['to' => 'approved', 'lock_version' => $return->lock_version])->assertSessionHasNoErrors();
    Storage::fake('local');
    $withPhoto = assertStorefrontContract(
        $this->post("{$base}/returns/{$return->public_id}/photos", ['photos' => [UploadedFile::fake()->image('loi.jpg', 400, 400)]], [...$headers, 'Accept' => 'application/json'])->assertOk(),
        '/orders/{order}/returns/{return}/photos', 'POST',
    );
    $withPhotoReturn = collect($withPhoto->json('data.returns'))->firstWhere('id', $return->public_id);
    expect($withPhotoReturn['attachments'])->toHaveCount(1)->and($withPhotoReturn['can_add_photos'])->toBeTrue();
    assertStorefrontContract($this->postJson("{$base}/returns/{$return->public_id}/shipped", ['tracking_number' => 'GHN123'], $headers)->assertOk(), '/orders/{order}/returns/{return}/shipped', 'POST');

    assertStorefrontContract($this->postJson("{$base}/received", [], $headers)->assertOk(), '/orders/{order}/received', 'POST');
});

it('thanh toán online lỗi: thanh toán lại khớp schema', function () {
    app(Extensions::class)->tag([FakeOnlineGateway::class], GatewayRegistry::TAG);
    $created = $this->postJson("{$this->api}/carts")->assertCreated();
    $cart = $created->json('data.id');
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $this->postJson("{$this->api}/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertOk();
    $placed = $this->postJson("{$this->api}/checkout/{$cart}/orders", C::orderPayload(['payment_method' => 'fake_online', 'expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => 'sf-contract-pay'])->assertCreated();
    $this->postJson('/api/payments/fake_online/callback', FakeOnlineGateway::callbackPayload($placed->json('data.payment.id'), 'TXN-FAIL', 'failed', 330_000))->assertOk();

    $retried = assertStorefrontContract($this->postJson("{$this->api}/orders/{$placed->json('data.id')}/payment/retry", [], ['X-Vani-Order-Token' => $placed->json('data.access_token')])->assertOk(), '/orders/{order}/payment/retry', 'POST');
    expect($retried->json('data.expires_at'))->toEndWith(StoreClock::now()->format('P'));
});

it('đổi chuyển khoản sang trả khi nhận hàng khớp schema', function () {
    T::seed(fn () => app(Settings::class)->set('vani.bank-transfer', 'account_number', '0123456789'));
    $created = $this->postJson("{$this->api}/carts")->assertCreated();
    $cart = $created->json('data.id');
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $this->postJson("{$this->api}/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertOk();
    $placed = $this->postJson("{$this->api}/checkout/{$cart}/orders", C::orderPayload(['payment_method' => 'manual_bank_transfer', 'expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => 'sf-contract-cod'])->assertCreated();

    assertStorefrontContract($this->postJson("{$this->api}/orders/{$placed->json('data.id')}/payment/cod", [], ['X-Vani-Order-Token' => $placed->json('data.access_token')])->assertOk(), '/orders/{order}/payment/cod', 'POST');
});

it('phản hồi lỗi khớp error.v1 với đúng mã: 401, 404, 409, 422, 400 idempotency', function () {
    $created = $this->postJson("{$this->api}/carts")->assertCreated();
    $cart = $created->json('data.id');
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];

    $cases = [
        [$this->getJson("{$this->api}/me"), '/me', 'GET', 401, 'customer.unauthenticated'],
        [$this->getJson("{$this->api}/products/khong-co"), '/products/{slug}', 'GET', 404, null],
        [$this->getJson("{$this->api}/collections/khong-co"), '/collections/{slug}', 'GET', 404, null],
        [$this->getJson("{$this->api}/pages/home", ['Authorization' => 'Bearer invalid']), '/pages/home', 'GET', 401, 'customer.unauthenticated'],
        [$this->postJson("{$this->api}/auth/social/khong-co/start", ['redirect_uri' => 'https://shop.example/x']), '/auth/social/{provider}/start', 'POST', 404, null],
        [$this->postJson("{$this->api}/auth/social/khong-co/complete"), '/auth/social/{provider}/complete', 'POST', 422, 'validation.failed'],
        [$this->postJson("{$this->api}/carts/{$cart}/lines", ['quantity' => 1], $headers), '/carts/{cart}/lines', 'POST', 422, 'validation.failed'],
    ];
    $this->postJson("{$this->api}/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertOk();
    $cases[] = [$this->postJson("{$this->api}/checkout/{$cart}/orders", C::orderPayload(['expected_total' => 330_000]), $headers), '/checkout/{cart}/orders', 'POST', 400, null];
    $this->postJson("{$this->api}/checkout/{$cart}/orders", C::orderPayload(['expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => 'sf-contract-err-1'])->assertCreated();
    $cases[] = [$this->postJson("{$this->api}/carts/{$cart}/lines", ['variant_id' => $this->m->id, 'quantity' => 1], $headers), '/carts/{cart}/lines', 'POST', 409, 'cart.closed'];

    foreach ($cases as [$response, $path, $method, $status, $code]) {
        $response->assertStatus($status);
        if ($code !== null) {
            $response->assertJsonPath('error.code', $code);
        }
        assertStorefrontContract($response, $path, $method);
    }
});

it('mọi thao tác trong OpenAPI đều có response thành công thật được kiểm (trừ ngoại lệ có lý do)', function () {
    $documented = collect(storefrontOpenApi()['paths'])->flatMap(fn (array $operations, string $path) => collect(array_keys($operations))
        ->map(fn (string $method): string => strtoupper($method).' '.$path))->all();
    $missing = array_values(array_diff($documented, array_keys(storefrontContractSeen()), array_keys(STOREFRONT_CONTRACT_UNREACHABLE)));

    expect($missing)->toBe([], 'Thêm lời gọi thật cho thao tác này vào một luồng ở trên');
})->depends(
    'it khách vãng lai: vỏ trang, catalog, địa chỉ, giỏ, checkout, đơn, thanh toán khớp schema',
    'it khách: đăng ký (link email), hồ sơ, mật khẩu, sổ địa chỉ, đồng ý nhận tin, đơn, giỏ, giá, xuất dữ liệu, quên mật khẩu, xoá tài khoản',
    'it quên mật khẩu → link email → đặt mật khẩu mới khớp schema',
    'it sau khi giao: xác nhận đã nhận, đổi trả (gửi, huỷ, báo đã gửi về) khớp schema',
    'it thanh toán online lỗi: thanh toán lại khớp schema',
    'it phản hồi lỗi khớp error.v1 với đúng mã: 401, 404, 409, 422, 400 idempotency',
);

it('đầu vào route thật sự validate khớp đầu vào OpenAPI khai báo (query với GET/DELETE, requestBody với thao tác ghi)', function () {
    $validated = storefrontValidatedInputs();
    expect($validated)->not->toBeEmpty();

    $problems = [];
    foreach ($validated as $operation => $keys) {
        [$method, $path] = explode(' ', $operation, 2);
        $keys = array_values(array_diff($keys, array_keys(STOREFRONT_CONTRACT_BLADE_ONLY_INPUTS[$operation] ?? [])));
        $documented = storefrontDocumentedInputs($path, $method);
        sort($keys);
        sort($documented);
        if ($keys !== $documented) {
            $problems[] = "{$operation}: validate [".implode(', ', $keys).'] ≠ OpenAPI ['.implode(', ', $documented).']';
        }
    }

    expect($problems)->toBe([]);
})->depends(
    'it khách vãng lai: vỏ trang, catalog, địa chỉ, giỏ, checkout, đơn, thanh toán khớp schema',
    'it khách: đăng ký (link email), hồ sơ, mật khẩu, sổ địa chỉ, đồng ý nhận tin, đơn, giỏ, giá, xuất dữ liệu, quên mật khẩu, xoá tài khoản',
    'it quên mật khẩu → link email → đặt mật khẩu mới khớp schema',
    'it sau khi giao: xác nhận đã nhận, đổi trả (gửi, huỷ, báo đã gửi về) khớp schema',
    'it thanh toán online lỗi: thanh toán lại khớp schema',
    'it phản hồi lỗi khớp error.v1 với đúng mã: 401, 404, 409, 422, 400 idempotency',
);
