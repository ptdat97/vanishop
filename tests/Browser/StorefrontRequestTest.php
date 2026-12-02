<?php

use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| window.vani.request — mọi request của theme và plugin đi qua đây: GET có query, nhận HTML (`as: 'text'`), lỗi kiểm tra dữ
| liệu có `status` + `errors`, huỷ bằng `signal`, gắn ngôn ngữ trang (X-Vani-Locale).
*/

it('window.vani.request: query GET, nhận HTML, lỗi theo trường, huỷ request', function () {
    config(['vanishop.storefront.page_cache.mode' => 'app']);
    ['s' => $s] = C::store();

    $result = visit("/san-pham/{$s->product->slug}")
        ->assertNoJavaScriptErrors()
        ->script(<<<'JS'
            async () => {
                const seen = [];
                const fetch = window.fetch;
                window.fetch = (url, options) => {
                    seen.push({ url: String(url), locale: options?.headers?.['X-Vani-Locale'] ?? null });
                    return fetch(url, options);
                };
                const suggest = await vani.request('GET', vani.urls.search_suggestions, { q: 'Đầm' });
                const html = await vani.request('GET', location.pathname, null, { as: 'text' });
                let invalid = null;
                try {
                    await vani.request('POST', vani.urls.cart_add, { quantity: 1 });
                } catch (error) {
                    invalid = { status: error.status, fields: Object.keys(error.errors) };
                }
                const controller = new AbortController();
                controller.abort();
                const aborted = await vani.request('GET', location.pathname, null, { as: 'text', signal: controller.signal }).then(() => null, (error) => error.name);
                window.fetch = fetch;

                return {
                    suggestQuery: new URL(seen[0].url).searchParams.get('q'),
                    locale: seen[0].locale,
                    products: (suggest.data?.products ?? []).map((product) => product.name),
                    html: html.includes('data-variant-form'),
                    invalid,
                    aborted,
                };
            }
            JS);

    expect($result)->toMatchArray([
        'suggestQuery' => 'Đầm',
        'locale' => 'vi',
        'products' => ['Đầm lụa'],
        'html' => true,
        'invalid' => ['status' => 422, 'fields' => ['variant_id']],
        'aborted' => 'AbortError',
    ]);
});
