<?php

// Server-side strings for the plugin settings and health check.

return [
    'zalo_zns_service_provider' => [
        'advanced_endpoint' => 'Advanced setting. Only official Zalo HTTPS endpoints are allowed.',
        'api_base' => 'ZNS API base URL',
        'app_id' => 'Zalo application ID',
        'app_id_help' => 'Enter the application ID linked to the Official Account.',
        'app_secret' => 'Zalo application secret',
        'app_secret_help' => 'Stored encrypted. Required to authenticate with Zalo.',
        'application_default_cache_store' => 'Application default',
        'cache_store_help' => 'Choose a durable store such as database or Redis. The application default is used initially.',
        'development' => 'Development (OA testers only)',
        'mode' => 'Sending mode',
        'mode_help' => 'Development mode limits delivery to OA testers. Production is selected by default.',
        'oauth_base' => 'OAuth base URL',
        'otp_param' => 'OTP template parameter name',
        'otp_template_id' => 'Approved OTP template ID',
        'production' => 'Production',
        'refresh_token' => 'Initial refresh token',
        'refresh_token_help' => 'Stored encrypted. Zalo rotates this token; the latest token is cached. Configure the initial token here.',
        'token_cache_store' => 'Token cache store',
    ],
    'zalo_zns_health_check' => [
        'app_credentials_missing' => 'Zalo App ID or App Secret is missing. Configure it in Admin → Plugins → vani.zalo-zns.',
        'development_mode' => 'ZNS is in development mode; messages are limited to OA testers.',
        'refresh_token_missing' => 'The initial Zalo refresh token is missing. Authorize the OA and configure it in Admin → Plugins → vani.zalo-zns.',
    ],
];
