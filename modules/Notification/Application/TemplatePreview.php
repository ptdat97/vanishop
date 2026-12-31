<?php

declare(strict_types=1);

namespace Modules\Notification\Application;

use Illuminate\Support\Facades\App;
use Modules\Notification\Contracts\MailLayout;
use Modules\Notification\Contracts\NotificationCatalog;
use Modules\Notification\Domain\TemplateRenderer;

/**
 * Xem trước mẫu tin đang soạn: điền dữ liệu mẫu ({@see SampleVariables}, không dùng đơn hay khách thật), không lưu và không gửi.
 */
final class TemplatePreview
{
    public function __construct(
        private readonly NotificationCatalog $catalog,
        private readonly SampleVariables $samples,
        private readonly MailLayout $layout,
    ) {}

    /**
     * @param  array<string, mixed>|null  $meta
     * @return array{subject: string, text: string, html: string|null, meta: array<string, mixed>|null, unknown: list<string>} `unknown`: biến không thuộc loại tin, khi gửi sẽ trống nếu không có plugin điền
     */
    public function render(string $type, string $channel, string $locale, ?string $subject, ?string $body, ?array $meta): array
    {
        $names = $this->catalog->types()[$type]->variables ?? [];
        $current = App::getLocale();
        App::setLocale($locale);

        try {
            $sample = $this->samples->for($type, $names);
            $text = trim((string) TemplateRenderer::render($body, $sample['variables']));
            $title = (string) TemplateRenderer::render($subject, $sample['variables']);

            return [
                'subject' => $title,
                'text' => $text,
                'html' => $channel === 'mail' && $text !== '' ? $this->layout->html($title, $text, $sample['images']) : null,
                'meta' => $meta === null ? null : TemplateRenderer::renderArray($meta, $sample['variables']),
                'unknown' => array_values(array_diff(
                    TemplateRenderer::variablesIn($subject."\n".$body."\n".json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
                    // Core điền cho mọi tin quảng cáo gửi qua email.
                    [...$names, 'unsubscribe_url'],
                )),
            ];
        } finally {
            App::setLocale($current);
        }
    }
}
