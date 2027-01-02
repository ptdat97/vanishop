<?php

return [
    'invalid' => 'The order details are not valid.',
    'voucher_rejected' => 'Discount code :codes can no longer be used for this order. Remove it and place the order again.',
    'totals_changed' => 'The order total has changed (price, promotion or shipping). Please review and confirm.',
    'cart_changed' => 'Your cart has changed since you opened checkout (in another tab, or the order was just placed). Please review and confirm.',
    'cart_not_ready' => 'Some items in the cart are out of stock or unavailable. Please update the cart.',
    'name_required' => 'Please enter the recipient name.',
    'phone_required' => 'Please enter a phone number.',
    'phone_invalid' => 'The phone number is not valid. Please check it.',
    'country_unavailable' => 'We do not ship to this country yet.',
    'country_currency_mismatch' => 'Your cart is priced in :currency and cannot be shipped to this country. Please change "Ship to" to this country so the cart can be repriced.',
    'address_invalid' => 'Invalid address. Please select the :region and :city again.',
    'address_missing' => [
        'region_code' => 'Please select a :region.',
        'city_code' => 'Please select a :city.',
        'street_line' => 'Please enter the street address.',
        'city' => 'Please enter the city.',
        'region' => 'Please enter the state/province/region.',
        'postal_code' => 'Please enter the postal code.',
    ],
    'shipping_unavailable' => 'The shipping method is not available.',
    'payment_unavailable' => 'The payment method is not available.',
    'no_payment_method' => 'The store has no available payment method.',
    'idempotency_key_required' => 'Missing Idempotency-Key header.',
    'sign_in_required' => 'Please sign in to place your order.',
];
