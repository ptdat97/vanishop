<?php

declare(strict_types=1);

namespace Modules\Extension\Testing;

use Illuminate\Routing\Route;
use Illuminate\Testing\TestResponse;
use Modules\Extension\Application\Storefront\StorefrontFeatureNames;
use PHPUnit\Framework\Assert;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Tests\Support\JsonSchemaSubset;

/**
 * Hợp đồng Storefront API của plugin (ADR-044, plugin-system §10b, stabilization S0.4): plugin có `storefrontRoutes()`
 * mô tả các route `/api/storefront/v1/<tính năng>/…` trong `openapi.json` ở thư mục plugin (OpenAPI 3.1, schema theo tập
 * từ khoá của `Tests\Support\JsonSchemaSubset`, `$ref` tương đối với file đó). Lỗi luôn theo `error.v1` của Core.
 *
 * Response kiểm ở chế độ đóng (0.5.159): object có `properties` mà không khai `additionalProperties` thì trường ngoài
 * `properties` là lỗi.
 *
 * Trong test của plugin:
 *   StorefrontApiContract::assertRoutesDocumented($pluginDir);          // route ↔ openapi.json
 *   StorefrontApiContract::assertResponse($response, $pluginDir, '/items', 'GET');   // response thật ↔ schema
 */
final class StorefrontApiContract
{
    public const string ERROR_SCHEMA = 'docs/api/schemas/integration/error.v1.json';

    /**
     * @return array<string, mixed>
     */
    public static function openApi(string $pluginDir): array
    {
        $file = rtrim($pluginDir, '/').'/openapi.json';
        Assert::assertFileExists($file, 'Plugin có storefrontRoutes() phải mô tả API trong openapi.json (plugin-system §10b)');

        return json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Mọi route `api.storefront.x.<slug>.*` đang đăng ký có trong openapi.json (đúng method) và ngược lại. `post` multipart
     * có `_method` cố định là cách gửi ảnh của thao tác `patch`/`put` cùng path (PHP chỉ đọc multipart của POST), không phải
     * route riêng.
     */
    public static function assertRoutesDocumented(string $pluginDir): void
    {
        $slug = self::slug($pluginDir);
        $prefix = 'api/storefront/v1/'.app(StorefrontFeatureNames::class)->path(self::pluginId($pluginDir));
        $routes = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn (Route $route): bool => str_starts_with((string) $route->getName(), "api.storefront.x.{$slug}."))
            ->flatMap(fn (Route $route) => collect($route->methods())->reject(fn (string $method): bool => $method === 'HEAD')
                ->map(fn (string $method): string => $method.' '.(substr($route->uri(), strlen($prefix)) ?: '/')))
            ->sort()->values()->all();
        $documented = collect((array) self::openApi($pluginDir)['paths'])->flatMap(fn (array $operations, string $path) => collect(array_keys($operations))
            ->reject(fn (string $method): bool => $method === 'post' && self::overridesMethodOf($operations))
            ->map(fn (string $method): string => strtoupper($method).' '.$path))->sort()->values()->all();

        Assert::assertNotEmpty($routes, "Không thấy route api.storefront.x.{$slug}.* — plugin đã được bật và đăng ký chưa?");
        Assert::assertSame($routes, $documented, "Route Storefront API của plugin {$slug} lệch openapi.json");
        Assert::assertSame([], self::undeclaredPathParameters(self::openApi($pluginDir)), "openapi.json của plugin {$slug}: tham số path phải khai báo (in: path, required: true)");
        Assert::assertSame([], self::undeclaredErrorBodies(self::openApi($pluginDir), $pluginDir), "openapi.json của plugin {$slug}: mã lỗi phải khai thân `\$ref` tới ".self::ERROR_SCHEMA.' của Core');
        Assert::assertSame([], self::undeclaredRateLimits(self::openApi($pluginDir)), "openapi.json của plugin {$slug}: route Storefront API luôn qua rate limit — khai 429");
    }

    /**
     * `post` chỉ là cách gửi multipart của `patch`/`put` cùng path: `_method` bắt buộc và cố định bằng method đó.
     *
     * @param  array<string, mixed>  $operations
     */
    private static function overridesMethodOf(array $operations): bool
    {
        $schema = $operations['post']['requestBody']['content']['multipart/form-data']['schema'] ?? [];
        $method = $schema['properties']['_method']['const'] ?? null;

        return in_array($method, ['PATCH', 'PUT'], true) && in_array('_method', $schema['required'] ?? [], true) && isset($operations[strtolower($method)]);
    }

    /**
     * Thao tác không khai `429` (0.5.162, G23): mọi route `storefrontRoutes()` đi qua `throttle:storefront-api`.
     *
     * @param  array<string, mixed>  $spec
     * @return list<string>
     */
    public static function undeclaredRateLimits(array $spec): array
    {
        $problems = [];
        foreach ($spec['paths'] ?? [] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                if ($method !== 'parameters' && ! isset($operation['responses']['429'])) {
                    $problems[] = strtoupper((string) $method)." {$path}";
                }
            }
        }

        return $problems;
    }

    /**
     * Mã 4xx/5xx không khai thân lỗi trỏ tới `error.v1` của Core (0.5.161, G31): client sinh từ OpenAPI cần kiểu lỗi, lớp
     * kiểm hợp đồng phía client cần schema để đối chiếu. Trả `METHOD path status`.
     *
     * @param  array<string, mixed>  $spec
     * @return list<string>
     */
    public static function undeclaredErrorBodies(array $spec, string $pluginDir): array
    {
        $errorSchema = realpath(base_path(self::ERROR_SCHEMA));
        $problems = [];
        foreach ($spec['paths'] ?? [] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                if ($method === 'parameters') {
                    continue;
                }
                foreach ($operation['responses'] ?? [] as $status => $response) {
                    $ref = $response['content']['application/json']['schema']['$ref'] ?? null;
                    if ((int) $status >= 400 && ($ref === null || realpath(rtrim($pluginDir, '/').'/'.$ref) !== $errorSchema)) {
                        $problems[] = strtoupper((string) $method)." {$path} {$status}";
                    }
                }
            }
        }

        return $problems;
    }

    /**
     * Thao tác có `{tham số}` trong path mà không khai báo đúng trong `parameters` (client sinh từ OpenAPI không gọi được).
     *
     * @param  array<string, mixed>  $spec
     * @return list<string>
     */
    public static function undeclaredPathParameters(array $spec): array
    {
        $problems = [];
        foreach ($spec['paths'] ?? [] as $path => $operations) {
            preg_match_all('/\{(\w+)\}/', (string) $path, $matches);
            $expected = collect($matches[1])->sort()->values()->all();
            foreach ($operations as $method => $operation) {
                $declared = collect([...($operations['parameters'] ?? []), ...($operation['parameters'] ?? [])])
                    ->filter(fn (mixed $p): bool => is_array($p) && ($p['in'] ?? null) === 'path' && ($p['required'] ?? false) === true)
                    ->pluck('name')->sort()->values()->all();
                if ($method !== 'parameters' && $declared !== $expected) {
                    $problems[] = strtoupper((string) $method)." {$path}";
                }
            }
        }

        return $problems;
    }

    /**
     * Response thật khớp hợp đồng: 2xx theo schema mà openapi.json khai cho path + method + status; 4xx/5xx theo
     * `error.v1` của Core (và status đó phải được khai trong openapi.json).
     *
     * @param  TestResponse<SymfonyResponse>  $response
     * @return TestResponse<SymfonyResponse>
     */
    public static function assertResponse(TestResponse $response, string $pluginDir, string $path, string $method): TestResponse
    {
        $spec = self::openApi($pluginDir);
        $status = $response->status();
        $declared = $spec['paths'][$path][strtolower($method)]['responses'][(string) $status] ?? null;
        Assert::assertNotNull($declared, "openapi.json thiếu {$method} {$path} → {$status}");

        $ref = $declared['content']['application/json']['schema']['$ref'] ?? null;
        $schema = $status >= 400 ? base_path(self::ERROR_SCHEMA) : ($ref === null ? null : rtrim($pluginDir, '/').'/'.$ref);
        if ($schema === null) {
            Assert::assertSame('', (string) $response->getContent(), "{$method} {$path} {$status}: openapi.json khai không có nội dung");

            return $response;
        }
        // Chế độ đóng (G26, 0.5.159): trường response mà schema không mô tả là lỗi, như StorefrontApiContractTest của Core.
        $errors = JsonSchemaSubset::validate($response->json(), $schema, closed: true);
        Assert::assertSame([], $errors, "{$method} {$path} {$status}: ".implode('; ', $errors));

        return $response;
    }

    private static function slug(string $pluginDir): string
    {
        return str_replace('.', '-', self::pluginId($pluginDir));
    }

    private static function pluginId(string $pluginDir): string
    {
        $manifest = json_decode((string) file_get_contents(rtrim($pluginDir, '/').'/vanishop.json'), true, flags: JSON_THROW_ON_ERROR);

        return (string) $manifest['id'];
    }
}
