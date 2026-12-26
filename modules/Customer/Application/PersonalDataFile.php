<?php

declare(strict_types=1);

namespace Modules\Customer\Application;

use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\AddressLines;
use Modules\Shared\Support\MoneyFormatter;
use Modules\Shared\Support\Phones;
use Modules\Shared\Support\SimpleXlsx;
use Modules\Shared\Support\StoreClock;
use RuntimeException;

/**
 * Bản người đọc được của {@see AccountLifecycle::export()}: bảng ba cột (nhóm, mục, nội dung) để khách hoặc nhân viên tải về.
 */
final class PersonalDataFile
{
    public function __construct(private readonly AccountLifecycle $lifecycle, private readonly MoneyFormatter $money) {}

    /** Ghi file .xlsx tạm và trả đường dẫn; người gọi xoá sau khi gửi. */
    public function write(int $customerId): string
    {
        $rows = $this->rows($customerId);
        $path = tempnam(sys_get_temp_dir(), 'vani-customer-') ?: throw new RuntimeException('Không tạo được file tạm.');
        SimpleXlsx::write($path, $rows, 'Du lieu ca nhan');

        return $path;
    }

    /**
     * @return list<list<string|null>> dòng đầu là tiêu đề
     */
    public function rows(int $customerId): array
    {
        $data = $this->lifecycle->export($customerId);
        $rows = [[$this->text('group'), $this->text('item'), $this->text('content')]];
        $add = function (string $group, string $item, ?string $content) use (&$rows): void {
            if ($content !== null && $content !== '') {
                $rows[] = [$this->text($group), $item, $content];
            }
        };

        $profile = $data['profile'];
        $add('profile', $this->text('exported_at'), StoreClock::format($data['exported_at']));
        $add('profile', $this->text('full_name'), $profile['full_name']);
        $add('profile', $this->text('phone'), Phones::display($profile['phone']));
        $add('profile', $this->text('email'), $profile['email']);
        $add('profile', $this->text('birth_date'), $profile['birth_date']);
        $add('profile', $this->text('gender'), $profile['gender'] === null ? null : $this->text('genders.'.$profile['gender']));
        $add('profile', $this->text('registered_at'), StoreClock::format($profile['registered_at']));
        $add('profile', $this->text('created_at'), StoreClock::format($profile['created_at']));

        foreach ($data['addresses'] as $address) {
            $add('addresses', (string) ($address['label'] ?: $this->text('address')), $this->address($address));
        }
        foreach ($data['consents'] as $consent) {
            $add('consents', $this->consentName($consent), $this->text($consent['granted'] ? 'consent_on' : 'consent_off'));
        }
        foreach ($data['consent_history'] as $event) {
            $add('consent_history', $this->consentName($event), $this->text('consent_actions.'.$event['action']).($event['policy_version'] === null ? '' : ' · '.$this->text('policy_version', ['number' => $event['policy_version']])).' · '.StoreClock::format($event['created_at']));
        }
        foreach ($data['linked_accounts'] as $account) {
            $add('linked_accounts', $account['provider'], StoreClock::format($account['linked_at']));
        }
        foreach ($data['orders'] as $order) {
            $add('orders', $order['number'], implode(' · ', [
                (string) StoreClock::format($order['placed_at']), $order['status'], $this->money->format(Money::of((int) $order['total'], $order['currency'])),
            ]));
            $add('orders', $this->text('order_address', ['number' => $order['number']]), $this->address([...(array) $order['shipping_address'], ...$order['contact']]).($order['contact']['email'] ? ' · '.$order['contact']['email'] : ''));
            $add('orders', $this->text('order_note', ['number' => $order['number']]), $order['note']);
            foreach ($order['lines'] as $line) {
                $add('orders', $this->text('order_line', ['number' => $order['number']]), trim($line['name'].' '.$line['variant_label'])." × {$line['quantity']}");
            }
        }
        foreach ($data['sections'] as $section) {
            foreach ($section['entries'] as $entry) {
                $rows[] = [$section['label'], $entry['item'], implode(' · ', array_filter([$entry['content'], (string) StoreClock::format($entry['at'])], fn (string $part): bool => $part !== ''))];
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $address
     */
    private function address(array $address): string
    {
        return implode(' · ', array_filter([
            (string) ($address['full_name'] ?? ''), (string) Phones::display($address['phone'] ?? null), AddressLines::inline($address),
        ], fn (string $part): bool => $part !== ''));
    }

    /**
     * @param  array<string, mixed>  $consent
     */
    private function consentName(array $consent): string
    {
        return $consent['purpose'] === ConsentService::TERMS_PURPOSE ? $this->text('consent_terms') : "{$consent['purpose']} ({$consent['channel']})";
    }

    /**
     * @param  array<string, string>  $replace
     */
    private function text(string $key, array $replace = []): string
    {
        return (string) __("customer::texts.personal_data.{$key}", $replace);
    }
}
