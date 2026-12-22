<?php

// Chuỗi hiển thị từ server (ADR-049): nhãn định nghĩa, thông báo, lỗi — đọc bằng __('<namespace>::texts.<mục>.<khoá>').

return [
    'tracking_pixels_service_provider' => [
        'consent_bar_text_locale' => 'Consent bar text (:locale)',
        'consent_cookie_name' => 'Consent cookie name',
        'consent_cookie_name_help' => 'Used when "Another consent tool\'s cookie" is chosen. For example: CookieConsent.',
        'consent_cookie_value' => 'Value that means consent',
        'consent_cookie_value_help' => 'One item inside the cookie value, case-sensitive. For example: marketing:true. If the name or value is empty, the customer is treated as not having consented.',
        'cookie_another_consent_tool' => 'Another consent tool\'s cookie',
        'cookie_consent' => 'Cookie consent',
        'debug_mode' => 'Debug mode',
        'do_not_ask_always_run' => 'Do not ask (always run)',
        'example_123456789012345_empty_meta_off' => 'For example 123456789012345. Empty = Meta off.',
        'example_gtm_xxxxxxx_empty_gtm' => 'For example GTM-XXXXXXX. Empty = GTM off.',
        'example_xxxxxxxxxx_empty_ga4_off' => 'For example G-XXXXXXXXXX. Empty = GA4 off.',
        'logs_send_errors_uses_ga4' => 'Logs send errors, uses GA4\'s debug endpoint and prints events to the browser console.',
        'meta_test_event_code' => 'Meta Test Event code',
        'only_when_testing_events_manager' => 'Only when testing in Events Manager.',
        'send_purchase_events_from_server' => 'Send purchase events from the server to Meta (Conversions API)',
        'send_purchase_events_from_server_2' => 'Send purchase events from the server to GA4 (Measurement Protocol)',
        'show_plugin_s_consent_bar' => 'Show the plugin\'s consent bar',
        'we_use_cookies_measure_advertising' => 'We use cookies to measure advertising and improve your shopping experience.',
        'without_consent_ad_scripts_not' => 'Without consent, ad scripts are not loaded and server events are not sent.',
    ],
];
