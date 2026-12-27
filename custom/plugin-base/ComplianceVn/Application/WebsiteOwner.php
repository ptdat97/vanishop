<?php

declare(strict_types=1);

namespace Plugin\ComplianceVn\Application;

use Modules\Catalog\Contracts\MediaDirectory;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\StoreLocale;
use Plugin\ComplianceVn\ComplianceVnServiceProvider;

/**
 * Thông tin chủ quản website và link xác nhận của Bộ Công Thương.
 */
final class WebsiteOwner
{
    public const string BADGE = 'moit_badge';

    /** Chiều rộng ảnh biểu tượng: hiện tối đa 176px, gấp đôi cho màn hình mật độ cao. */
    private const int BADGE_WIDTH = 352;

    public function __construct(private readonly Settings $settings, private readonly MediaDirectory $media) {}

    /**
     * @return array{name: string|null, address: string|null, representative: string|null, registration: string|null, registered_on: string|null, registered_by: string|null, moit_url: string|null, moit_badge: string|null}|null
     */
    public function footer(string $locale): ?array
    {
        $url = $this->value('moit_url');
        $owner = [
            'name' => $this->text('company_name', $locale), 'address' => $this->text('company_address', $locale),
            'representative' => $this->value('legal_representative'), 'registration' => $this->value('registration_number'),
            'registered_on' => $this->value('registration_date'), 'registered_by' => $this->text('registration_place', $locale),
            'moit_url' => $url,
            // Biểu tượng xác nhận chỉ có nghĩa khi kèm link tới online.gov.vn.
            'moit_badge' => $url === null ? null : $this->badge(),
        ];

        return array_filter($owner) === [] ? null : $owner;
    }

    /** Ngôn ngữ chưa nhập dùng chữ của ngôn ngữ mặc định. */
    public function text(string $key, string $locale): ?string
    {
        return $this->value("{$key}.{$locale}") ?? $this->value($key.'.'.StoreLocale::default());
    }

    public function value(string $key): ?string
    {
        $value = trim((string) $this->settings->get(ComplianceVnServiceProvider::ID, $key));

        return $value === '' ? null : $value;
    }

    private function badge(): ?string
    {
        $id = (int) $this->value(self::BADGE);

        return $id === 0 ? null : ($this->media->find([$id])[$id] ?? null)?->urlFor(self::BADGE_WIDTH);
    }
}
