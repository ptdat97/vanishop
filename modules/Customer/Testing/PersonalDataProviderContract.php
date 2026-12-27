<?php

declare(strict_types=1);

namespace Modules\Customer\Testing;

use Closure;
use Modules\Customer\Contracts\Data\PersonalDataEntry;
use Modules\Customer\Contracts\PersonalDataProvider;

/**
 * Contract test cho PersonalDataProvider: mã ổn định, chữ đã dịch, khách có dữ liệu thì có dòng, khách khác thì không lẫn.
 *
 *   PersonalDataProviderContract::define('shop.sample', fn () => app(SamplePersonalData::class), customer: fn (): int => $idCoDuLieu);
 */
final class PersonalDataProviderContract
{
    /**
     * @param  Closure(): PersonalDataProvider  $provider
     * @param  Closure(): int  $customer  tạo dữ liệu mẫu, trả id khách sở hữu
     */
    public static function define(string $label, Closure $provider, Closure $customer): void
    {
        describe("PersonalDataProvider contract: {$label}", function () use ($provider, $customer): void {
            it('mã ổn định, dòng dữ liệu là chữ đã dịch, không lẫn dữ liệu của khách khác', function () use ($provider, $customer): void {
                $customerId = $customer->call($this);
                $entries = $provider()->entries($customerId);

                $label = trim($provider()->label());

                expect($provider()->code())->toMatch('/^[a-z0-9][a-z0-9_.-]*$/')
                    ->and($label)->not->toBe('')
                    ->and($label)->not->toContain('::')
                    ->and($entries)->not->toBe([])
                    ->and($entries)->toContainOnlyInstancesOf(PersonalDataEntry::class)
                    ->and($provider()->entries($customerId + 1_000_000))->toBe([]);
                foreach ($entries as $entry) {
                    expect(trim($entry->item))->not->toBe('')->and($entry->item.$entry->content)->not->toContain('::');
                }
            });
        });
    }
}
