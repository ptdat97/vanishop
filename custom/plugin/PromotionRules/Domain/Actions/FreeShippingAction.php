<?php

declare(strict_types=1);

namespace Plugin\PromotionRules\Domain\Actions;

use Modules\Promotion\Contracts\Data\PromotionContext;
use Modules\Promotion\Contracts\DescribesPromotionActionConfig;
use Modules\Promotion\Contracts\MonetaryPromotionConfig;
use Modules\Promotion\Contracts\ShippingPromotionAction;
use Modules\Shared\Domain\Money\Money;

/**
 * Giảm phí giao (mã/khuyến mãi loại `shipping_discount`, Core 0.5.194). `shipping_methods`: chỉ các phương thức này;
 * `max_shipping_fee`: chỉ khi phí giao không vượt mức này; `max_discount` (0.5.6): giảm tối đa X — không đặt = miễn phí toàn bộ.
 */
final class FreeShippingAction implements DescribesPromotionActionConfig, MonetaryPromotionConfig, ShippingPromotionAction
{
    public function type(): string
    {
        return 'free_shipping';
    }

    public function label(): string
    {
        return __('vani-promotion-rules::texts.free_shipping.label');
    }

    public function configExample(): array
    {
        return ['shipping_methods' => ['standard'], 'max_shipping_fee' => 50_000, 'max_discount' => 20_000];
    }

    public function validateConfig(array $config): array
    {
        $errors = [];
        $methods = $config['shipping_methods'] ?? null;
        if ($methods !== null && (! is_array($methods) || ! array_is_list($methods) || $methods === []
            || array_any($methods, fn (mixed $method): bool => ! is_string($method) || trim($method) === ''))) {
            $errors[] = __('vani-promotion-rules::texts.free_shipping.shipping_methods');
        }

        $max = $config['max_shipping_fee'] ?? null;
        if ($max !== null && (! is_int($max) || $max <= 0)) {
            $errors[] = __('vani-promotion-rules::texts.free_shipping.max_shipping_fee');
        }

        $cap = $config['max_discount'] ?? null;
        if ($cap !== null && (! is_int($cap) || $cap <= 0)) {
            $errors[] = __('vani-promotion-rules::texts.free_shipping.max_discount');
        }

        return $errors;
    }

    public function usesMoney(array $config): bool
    {
        return isset($config['max_shipping_fee']) || isset($config['max_discount']);
    }

    public function apply(array $remaining, array $config, string $currencyCode): array
    {
        return [];
    }

    public function applyToShipping(PromotionContext $context, Money $remainingFee, array $config): Money
    {
        $shipping = $context->shipping;
        if ($shipping === null || $this->validateConfig($config) !== []
            || (isset($config['shipping_methods']) && ! in_array($shipping->method, $config['shipping_methods'], true))
            || $shipping->fee->amount > ($config['max_shipping_fee'] ?? PHP_INT_MAX)) {
            return Money::zero($remainingFee->currency);
        }

        return isset($config['max_discount']) ? Money::of(min((int) $config['max_discount'], $remainingFee->amount), $remainingFee->currency) : $remainingFee;
    }
}
