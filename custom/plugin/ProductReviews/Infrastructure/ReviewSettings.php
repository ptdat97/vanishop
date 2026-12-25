<?php

declare(strict_types=1);

namespace Plugin\ProductReviews\Infrastructure;

use Modules\Shared\Contracts\Settings;
use Plugin\ProductReviews\ProductReviewsServiceProvider;

/** Cài đặt của plugin (đặc tả §5), đọc với giới hạn hợp lệ. */
final class ReviewSettings
{
    public const string MANUAL = 'manual';

    public const string AUTO = 'auto';

    public function __construct(private readonly Settings $settings) {}

    public function manual(): bool
    {
        return $this->get('moderation', self::MANUAL) !== self::AUTO;
    }

    public function inviteAfterDays(): int
    {
        return max(0, (int) $this->get('invite_after_days', 3));
    }

    public function reviewWindowDays(): int
    {
        return max(1, (int) $this->get('review_window_days', 90));
    }

    public function editDays(): int
    {
        return max(0, (int) $this->get('edit_days', 30));
    }

    public function maxPhotos(): int
    {
        return max(0, min(10, (int) $this->get('max_photos', 5)));
    }

    public function asksFit(): bool
    {
        return (bool) $this->get('ask_fit', true);
    }

    /** Có từ hoặc cụm từ trong danh sách chặn, không phân biệt hoa thường. */
    public function blocks(string $text): bool
    {
        foreach (preg_split('/\R/u', (string) $this->get('blocked_words', '')) ?: [] as $word) {
            if (trim($word) !== '' && mb_stripos($text, trim($word)) !== false) {
                return true;
            }
        }

        return false;
    }

    private function get(string $key, mixed $default): mixed
    {
        return $this->settings->get(ProductReviewsServiceProvider::ID, $key, $default);
    }
}
