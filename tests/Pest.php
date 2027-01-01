<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature test của app, module Core và plugin chạy trên Laravel TestCase với DB được làm mới.
| Unit test của module (Domain thuần) không boot framework.
| Đường dẫn tuyệt đối: repo plugin nạp lại file này từ thư mục test của nó (custom/plugin/tests/Pest.php).
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in(__DIR__.'/Feature', __DIR__.'/../modules/*/Tests/Feature', __DIR__.'/../custom/plugin-base/*/Tests/Feature');

pest()->extend(TestCase::class)->in(__DIR__.'/Architecture', __DIR__.'/Concurrency');

// Hành vi chỉ có trên MySQL (FULLTEXT ngram, read model): nhóm `mysql`, không chạy mặc định, dùng DatabaseTruncation
// (FULLTEXT không thấy dòng chưa commit) — `DB_CONNECTION=mysql DB_DATABASE=vanishop_testing php artisan test --group=mysql`.
pest()->extend(TestCase::class)->group('mysql')->in(__DIR__.'/Mysql');

// Job qua Redis và tiến trình Horizon thật: nhóm `horizon`, không chạy mặc định, cần MySQL và Redis.
pest()->extend(TestCase::class)->group('horizon')->in(__DIR__.'/Horizon');

/**
 * Test dựa vào tìm chữ trên sản phẩm vừa tạo chỉ chạy trên SQLite: trên MySQL tìm kiếm dùng FULLTEXT, mà InnoDB không
 * đưa dòng chưa commit (transaction của RefreshDatabase) vào chỉ mục. Đường FULLTEXT được kiểm ở tests/Mysql.
 */
function skipOnMysqlSearch(): void
{
    if (DB::getDriverName() === 'mysql') {
        test()->markTestSkipped('Tìm FULLTEXT trên MySQL không thấy dữ liệu chưa commit — xem tests/Mysql.');
    }
}

// Đo thao tác Admin trên dữ liệu cỡ thật (nhóm `performance`, không chạy mặc định): xem tests/Performance.
pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in(__DIR__.'/Performance');

// Test trình duyệt thật (pestphp/pest-plugin-browser + Playwright): nhóm `browser`, không chạy mặc định — `vendor/bin/pest --group=browser`.
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->group('browser')
    ->beforeEach(fn () => $this->withVite()) // TestCase tắt Vite cho test HTTP; trình duyệt cần JS đã build (npm run build).
    ->in(__DIR__.'/Browser');
