<?php

declare(strict_types=1);

namespace Modules\Customer\Testing;

use Closure;
use Modules\Customer\Contracts\RegistrationConsent;
use Modules\Shared\Support\StoreLocale;

/**
 * Contract test cho RegistrationConsent: mã ổn định; chưa khai tài liệu thì không yêu cầu; có thì đủ tên, link và phiên bản mở lại
 * được; phiên bản lạ thì null.
 *
 *   RegistrationConsentContract::define('vani.sample', fn () => app(SampleConsent::class), require: fn () => $taoTaiLieuVaPhienBan());
 */
final class RegistrationConsentContract
{
    /**
     * @param  Closure(): RegistrationConsent  $consent
     * @param  Closure(): mixed  $require  tạo tài liệu bắt buộc và công bố một phiên bản
     */
    public static function define(string $label, Closure $consent, Closure $require): void
    {
        describe("RegistrationConsent contract: {$label}", function () use ($consent, $require): void {
            it('có mã ổn định; chưa có tài liệu thì không yêu cầu', fn () => expect($consent()->code())->toMatch('/^[a-z0-9][a-z0-9_.-]*$/')
                ->and($consent()->requirement(StoreLocale::default()))->toBeNull());

            it('có tài liệu: tên, link và phiên bản mở lại được ở mọi ngôn ngữ', function () use ($consent, $require): void {
                $require();
                foreach (StoreLocale::supported() as $locale) {
                    $requirement = $consent()->requirement($locale);
                    expect($requirement?->documents)->not->toBeEmpty()
                        ->and(strlen((string) $requirement->version))->toBeGreaterThan(0)->toBeLessThanOrEqual(40)
                        ->and($consent()->versionUrl((string) $requirement->version))->toBeString();
                    foreach ($requirement->documents as $document) {
                        expect($document['label'])->not->toBe('')->and(filter_var($document['url'], FILTER_VALIDATE_URL))->not->toBeFalse();
                    }
                }
                expect($consent()->versionUrl('khong-co-phien-ban-nay'))->toBeNull();
            });
        });
    }
}
