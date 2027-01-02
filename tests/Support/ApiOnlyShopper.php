<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Testing\TestResponse;
use Modules\Extension\Testing\StorefrontApiSource;
use PHPUnit\Framework\Assert;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Khách chỉ dùng Storefront API (ADR-065 §5): mỗi định danh gửi đi — tham số trên đường dẫn, `*_id`, `token`, `code`, `*_method` —
 * phải từng xuất hiện trong một response trước đó, hoặc là thứ khách tự có (`knows()`: mã trong email, số điện thoại…). Test luồng viết
 * bằng lớp này đỏ khi client ngoài không đi tiếp được, kể cả khi use-case phía trong vẫn chạy đúng.
 */
final class ApiOnlyShopper
{
    private const string API = '/api/storefront/v1';

    /** @var array<string, true> */
    private array $known = [];

    /** @var array<string, string> */
    private array $headers = [];

    public function __construct(private readonly TestCase $test) {}

    /** Giá trị khách có ngoài API, kèm lý do để người đọc test thấy. */
    public function knows(string|int $value, string $reason): self
    {
        Assert::assertNotSame('', $reason);
        $this->known[(string) $value] = true;

        return $this;
    }

    /** Gửi kèm header ở mọi request sau; token phải đến từ response. */
    public function withToken(string $header, string $token): self
    {
        $this->assertKnown($token, $header);
        $this->headers[$header] = $header === 'Authorization' ? "Bearer {$token}" : $token;

        return $this;
    }

    public function withoutToken(string $header): self
    {
        unset($this->headers[$header]);

        return $this;
    }

    /**
     * @param  array<string, string|int>  $path  tham số trên đường dẫn
     * @param  array<string, mixed>  $query
     * @return TestResponse<Response>
     */
    public function get(string $template, array $path = [], array $query = []): TestResponse
    {
        $this->assertIdentifiers($query, $template);

        return $this->send('GET', $template, $path, [], $query);
    }

    /**
     * @param  array<string, string|int>  $path
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $headers
     * @return TestResponse<Response>
     */
    public function send(string $method, string $template, array $path = [], array $body = [], array $query = [], array $headers = []): TestResponse
    {
        $this->assertIdentifiers($body, "{$method} {$template}");
        $uri = preg_replace_callback('/\{(\w+)\}/', function (array $match) use ($path, $template): string {
            $value = (string) ($path[$match[1]] ?? throw new \InvalidArgumentException("Thiếu {$match[1]} cho {$template}."));
            $this->assertKnown($value, "{$template} → {$match[1]}");

            return rawurlencode($value);
        }, $template);
        $response = $this->test->json($method, self::API.$uri.($query === [] ? '' : '?'.http_build_query($query)), $body, [...$this->headers, ...$headers]);
        $this->learn($response->getContent() === '' ? null : $response->json());

        return $response;
    }

    /**
     * @param  array<array-key, mixed>  $input
     */
    private function assertIdentifiers(array $input, string $at): void
    {
        foreach ($input as $name => $value) {
            if (is_array($value) && ! StorefrontApiSource::isIdentifier((string) $name)) {
                $this->assertIdentifiers($value, "{$at} → {$name}");

                continue;
            }
            if (StorefrontApiSource::isIdentifier((string) $name)) {
                // Danh sách id trong query viết cách nhau bằng dấu phẩy.
                $values = is_string($value) && str_ends_with((string) $name, 'ids') ? explode(',', $value) : (array) $value;
                foreach (array_filter($values, is_scalar(...)) as $item) {
                    $this->assertKnown((string) $item, "{$at} → {$name}");
                }
            }
        }
    }

    private function assertKnown(string $value, string $at): void
    {
        Assert::assertArrayHasKey($value, $this->known, "{$at}: client không lấy được `{$value}` từ response nào trước đó.");
    }

    private function learn(mixed $data): void
    {
        foreach (is_array($data) ? $data : [] as $value) {
            is_array($value) ? $this->learn($value) : (is_scalar($value) && $this->known[(string) $value] = true);
        }
    }
}
