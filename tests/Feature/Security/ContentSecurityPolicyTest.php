<?php

use App\Http\ContentSecurityPolicy;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Vite;
use Illuminate\Testing\TestResponse;
use Modules\Extension\Contracts\ContentSources;

/*
| CSP chỉ báo cáo (P1-4, security §5.1): trang HTML có header, trình duyệt gửi vi phạm về /_vani/csp-report và được ghi log
| không kèm dữ liệu của khách.
*/

beforeEach(function () {
    Vite::useHotFile(storage_path('framework/testing/no-vite-hot'));
    $this->report = fn (array $report): TestResponse => $this->call('POST', ContentSecurityPolicy::REPORT_PATH, server: ['CONTENT_TYPE' => 'application/csp-report'], content: json_encode(['csp-report' => $report]));
});

it('trang HTML của storefront và Admin có CSP chỉ báo cáo, script chỉ từ cùng nguồn; JSON không có', function () {
    foreach (['/', '/admin/login'] as $path) {
        $response = $this->get($path)->assertOk()->assertHeaderMissing('Content-Security-Policy');
        expect($response->headers->get('Content-Security-Policy-Report-Only'))
            ->toContain("script-src 'self';")->toContain("object-src 'none'")->toContain('report-uri /_vani/csp-report');
    }
    $this->getJson('/api/storefront/v1/brands')->assertHeaderMissing('Content-Security-Policy-Report-Only');
});

it('ASSET_URL trỏ CDN: origin đó được nạp script, style, font', function () {
    config(['app.asset_url' => 'https://cdn.shop.vn/static']);

    expect($this->get('/')->headers->get('Content-Security-Policy-Report-Only'))->toContain("script-src 'self' https://cdn.shop.vn;")->toContain("style-src 'self' https://cdn.shop.vn 'unsafe-inline'")->toContain("font-src 'self' https://cdn.shop.vn data:");
});

it('contentSources() từ chối nguồn không phải origin HTTPS', function (string $source) {
    expect(fn () => app(ContentSources::class)->add('acme.x', [$source]))->toThrow(InvalidArgumentException::class);
})->with(["'unsafe-eval'", "'unsafe-inline'", '*', 'https:', 'https://*', 'https://*.com', 'http://cdn.example.com', 'https://cdn.example.com/x.js', 'https://a.com; script-src *', "https://a.com\n"]);

it('báo cáo: ghi log một lần cho mỗi vi phạm, chỉ tên route và origin — không lộ URL của khách', function () {
    Log::spy();
    $report = ['document-uri' => 'https://vanishop.test/tim-kiem?q=0987654321', 'effective-directive' => 'script-src-elem', 'blocked-uri' => 'https://evil.example/x.js?token=abc', 'source-file' => 'https://vanishop.test/build/app.js?v=1'];

    ($this->report)($report)->assertNoContent();
    ($this->report)($report)->assertNoContent();

    Log::shouldHaveReceived('warning')->once()->with('csp.violation', [
        'directive' => 'script-src-elem', 'blocked' => 'https://evil.example', 'route' => 'storefront.search', 'script' => '/build/app.js',
    ]);
});

it('báo cáo của tiện ích trình duyệt, sai dạng hoặc quá lớn: bỏ qua, vẫn trả 204', function (string $body) {
    Log::spy();

    $this->call('POST', ContentSecurityPolicy::REPORT_PATH, content: $body)->assertNoContent();

    Log::shouldNotHaveReceived('warning');
})->with([
    'tiện ích' => ['{"csp-report":{"effective-directive":"script-src","blocked-uri":"chrome-extension://abc/x.js"}}'],
    'không phải JSON' => ['<script>'],
    'JSON vô hướng' => ['5'],
    'sai kiểu trường' => ['{"csp-report":{"effective-directive":["x"],"blocked-uri":1}}'],
    'quá lớn' => ['{"csp-report":{"effective-directive":"script-src","blocked-uri":"'.str_repeat('a', 9000).'"}}'],
]);
