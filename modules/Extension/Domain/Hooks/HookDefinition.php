<?php

declare(strict_types=1);

namespace Modules\Extension\Domain\Hooks;

final readonly class HookDefinition
{
    /**
     * @param  array<string, string>  $args
     */
    public function __construct(
        public string $name,
        public HookType $type,
        public bool $public,
        public string $since,
        public array $args = [],
        public string $description = '',
        /** `stable` = public API theo compatibility policy; `experimental` = có thể đổi ở bản minor (ghi CHANGELOG). */
        public string $stability = 'stable',
        /** `fail` = lỗi listener làm hỏng flow (giao dịch rollback); `skip` = bỏ listener lỗi, ghi log (luồng đọc/hiển thị). */
        public string $onError = 'fail',
        /** Thông điệp khi hook đã ngừng khuyến nghị (`deprecated` trong hooks.php, K3/P5): plugin nghe hook → log `vani.deprecation`. */
        public ?string $deprecated = null,
        /**
         * Hook có thể chạy TRONG transaction DB (khoá `transaction: true`, rút từ "modifier" của Lunar 2.x): listener chỉ ghi DB
         * của mình, không I/O mạng (gọi HTTP bị ExternalCalls chặn), lỗi → rollback. HookManager (strict) báo lỗi khi hook
         * không khai báo mà lại chạy trong transaction — khai báo luôn khớp thực tế.
         */
        public bool $transaction = false,
    ) {}

    /**
     * @param  array{type: string, visibility?: string, since?: string, args?: array<string, string>, description?: string, stability?: string, on_error?: string, deprecated?: string, transaction?: bool}  $definition
     */
    public static function fromArray(string $name, array $definition): self
    {
        return new self(
            name: $name,
            type: HookType::from($definition['type']),
            public: ($definition['visibility'] ?? 'public') === 'public',
            since: $definition['since'] ?? '0.1',
            args: $definition['args'] ?? [],
            description: $definition['description'] ?? '',
            stability: $definition['stability'] ?? 'stable',
            onError: $definition['on_error'] ?? 'fail',
            deprecated: isset($definition['deprecated']) ? (string) $definition['deprecated'] : null,
            transaction: (bool) ($definition['transaction'] ?? false),
        );
    }
}
