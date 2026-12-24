<?php

use Modules\Extension\Contracts\Extensions;
use Modules\Ordering\Contracts\Data\PlacedOrder;
use Modules\Payment\Application\GatewayRegistry;
use Modules\Payment\Contracts\Data\GatewayCapabilities;
use Modules\Payment\Contracts\Data\PaymentContext;
use Modules\Payment\Contracts\Data\PaymentData;
use Modules\Payment\Contracts\Data\PaymentInitiation;
use Modules\Payment\Contracts\PaymentGateway;
use Modules\Payment\Contracts\PaymentRejected;
use Modules\Payment\Contracts\Payments;
use Modules\Payment\Persistence\Models\Payment;
use Modules\Shared\Domain\Money\Money;

/*
| ADR-061 §7, bất biến 4: cổng không hỗ trợ tiền tệ của đơn thì không hiện và bị từ chối khi đặt.
*/
final class FakeDollarGateway implements PaymentGateway
{
    public function code(): string
    {
        return 'fake_dollar';
    }

    public function label(): string
    {
        return 'Cổng USD';
    }

    public function capabilities(): GatewayCapabilities
    {
        return new GatewayCapabilities(currencies: ['USD']);
    }

    public function isAvailable(PaymentContext $context): bool
    {
        return true;
    }

    public function initiate(PaymentData $payment): PaymentInitiation
    {
        return PaymentInitiation::none();
    }
}

final class FakeUndeclaredGateway implements PaymentGateway
{
    public function code(): string
    {
        return 'fake_undeclared';
    }

    public function label(): string
    {
        return 'Cổng chưa khai báo';
    }

    public function capabilities(): GatewayCapabilities
    {
        return new GatewayCapabilities;
    }

    public function isAvailable(PaymentContext $context): bool
    {
        return true;
    }

    public function initiate(PaymentData $payment): PaymentInitiation
    {
        return PaymentInitiation::none();
    }
}

beforeEach(function () {
    app(Extensions::class)->tag([FakeDollarGateway::class, FakeUndeclaredGateway::class], GatewayRegistry::TAG);
    $this->codes = fn (Money $amount): array => array_column(app(Payments::class)->availableMethods(new PaymentContext($amount)), 'code');
});

it('chỉ hiện cổng nhận tiền tệ của đơn; cổng chưa khai báo chỉ nhận tiền tệ cửa hàng', function () {
    expect(($this->codes)(Money::of(5_000, 'USD')))->toBe(['fake_dollar'])
        ->and(($this->codes)(Money::vnd(330_000)))->toContain('cod', 'fake_undeclared')->not->toContain('fake_dollar');
});

it('từ chối tạo khoản thu bằng cổng không nhận tiền tệ của đơn, không ghi khoản nào', function () {
    $order = fn (string $currency): PlacedOrder => new PlacedOrder(1, 'PUB', 'VN-1', 'pending', 'unpaid', 5_000, $currency);

    expect(fn () => app(Payments::class)->createForOrder($order('USD'), 'cod'))->toThrow(PaymentRejected::class)
        ->and(fn () => app(Payments::class)->createForOrder($order('VND'), 'fake_dollar'))->toThrow(PaymentRejected::class)
        ->and(Payment::query()->count())->toBe(0);
});
