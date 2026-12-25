<?php

// Server-side strings of the Zalo plugin.

return [
    'connect_failed' => 'Could not connect to Zalo. Check the App ID, the secret key and the callback URL registered with Zalo, then try again.',
    'connected' => 'Zalo is connected. Templates are being synced.',
    'disconnected' => 'Zalo is disconnected.',
    'health' => [
        'credentials_missing' => 'The Zalo App ID or secret key is missing. Enter it in the plugin settings.',
        'development_mode' => 'Test mode is on: messages only reach administrators of the app or OA.',
        'last_error' => 'Zalo reported an error: :error. Check the OA or reconnect in System → Zalo.',
        'not_connected' => 'The Official Account is not connected or its authorisation has expired. Connect it in System → Zalo.',
        'otp_template' => 'Verification codes are on, but the code template is not approved by Zalo or not synced yet.',
        'webhook_secret_missing' => 'The webhook secret is missing, so delivery to the customer\'s phone is not tracked.',
    ],
    'menu' => 'Zalo',
    'operations' => [
        'sync' => [
            'description' => 'Fetches approved templates and the sending quota from Zalo, and keeps the connection valid.',
            'label' => 'Sync Zalo',
        ],
    ],
    'permission_manage' => 'Connect Zalo and view messages sent through Zalo',
    'settings' => [
        'app_id' => 'App ID',
        'app_id_help' => 'The application ID in Zalo for Developers, linked to the Official Account.',
        'app_secret' => 'Application secret key',
        'app_secret_help' => 'Stored encrypted. After saving, go to System → Zalo to connect.',
        'development' => 'Test (administrators only)',
        'mode' => 'Sending mode',
        'mode_help' => 'Test mode only sends to administrators of the app or OA.',
        'otp_enabled' => 'Send customer verification codes through Zalo',
        'otp_enabled_help' => 'Used for registration checks and account deletion. Turning this off does not affect order messages.',
        'otp_template_id' => 'Verification code template ID',
        'otp_template_id_help' => 'An OTP template approved by Zalo. It should state how long the code is valid and warn against sharing it.',
        'production' => 'Live',
        'webhook_secret' => 'OA webhook secret key',
        'webhook_secret_help' => 'Stored encrypted. Found in the Webhook section of the Zalo application; used to check signatures.',
    ],
    'syncing' => 'Syncing with Zalo. Reload the page in a few minutes.',
];
