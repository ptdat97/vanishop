<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Modules\Shared\Support\RouteCache;

/*
| RouteCache::rebuildIfCached chạy `route:cache` trong tiến trình (cài/gỡ plugin, đổi đường dẫn Admin). Lệnh dựng một ứng
| dụng mới: Eloquent phải giữ kết nối và event dispatcher của ứng dụng đang chạy, nếu không ghi Eloquent rơi ra ngoài
| transaction đang mở (DemoSeeder chờ khoá của chính mình trên stack có route cache, 2026-12-03).
*/

beforeEach(function () {
    $this->routes = sys_get_temp_dir().'/vani-routes-'.uniqid().'.php';
    $_SERVER['APP_ROUTES_CACHE'] = $_ENV['APP_ROUTES_CACHE'] = $this->routes;
});

afterEach(function () {
    unset($_SERVER['APP_ROUTES_CACHE'], $_ENV['APP_ROUTES_CACHE']);
    File::delete($this->routes);
    File::deleteDirectory((string) config('vanishop.opcache_stamp_path'));
});

it('không có route cache → không dựng', function () {
    RouteCache::rebuildIfCached();

    expect(is_file($this->routes))->toBeFalse();
});

it('dựng lại route cache giữa transaction: Eloquent vẫn dùng kết nối và event dispatcher của ứng dụng đang chạy', function () {
    file_put_contents($this->routes, '<?php return [];');
    // routesAreCached() ghi nhớ kết quả lúc khởi động.
    app()->instance('routes.cached', true);
    $resolver = Model::getConnectionResolver();
    $dispatcher = Model::getEventDispatcher();
    $model = new class extends Model {};

    DB::transaction(function () use ($model): void {
        RouteCache::rebuildIfCached();

        expect($model->getConnection())->toBe(DB::connection())
            ->and($model->getConnection()->transactionLevel())->toBe(DB::transactionLevel());
    });

    expect(Model::getConnectionResolver())->toBe($resolver)
        ->and(Model::getEventDispatcher())->toBe($dispatcher)
        ->and(file_get_contents($this->routes))->not->toBe('<?php return [];');
});
