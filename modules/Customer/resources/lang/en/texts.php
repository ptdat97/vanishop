<?php

// Chuỗi hiển thị từ server (ADR-049): nhãn định nghĩa, thông báo, lỗi — đọc bằng __('<namespace>::texts.<mục>.<khoá>').

return [
    'account_lifecycle' => [
        'customer_cannot_merged_itself' => 'A customer cannot be merged with itself.',
        'only_two_active_customers_merged' => 'Only two active customers can be merged.',
    ],
    'admin_search' => [
        'customers' => 'Customers',
    ],
    'customer_controller' => [
        'target_customer_not_found' => 'Target customer not found.',
    ],
    'customer_service_provider' => [
        'anonymise_customers_deletion_requests' => 'Anonymise customers on deletion requests',
        'customers' => 'Customers',
        'export_customer_personal_data' => 'Export a customer’s personal data to a file',
        'manage_customer_groups_assign_groups' => 'Manage customer groups and assign groups/tags to customers',
        'merge_duplicate_customers' => 'Merge duplicate customers',
        'otp_delivery_channel' => 'OTP delivery channel',
        'view_customers_owner_level' => 'View customers (Owner level)',
    ],
    'insights' => [
        'average_order' => 'Average order value',
        'last_order' => 'Latest: :date',
        'monthly_spend' => 'Spend by month (last :months months)',
        'orders' => 'Orders',
        'since' => 'Since :date',
        'total_spent' => 'Total spent',
    ],
    'order_customer_notes_panel' => [
        'add_customer_service_note' => 'Add customer service note',
        'customer_profile' => 'Customer profile',
        'customer_service_notes' => 'Customer service notes',
        'no_notes_yet' => 'No notes yet',
        'note_customer_pick_up_after' => 'Note (e.g. customer will pick up after 6pm)',
    ],
    'personal_data' => [
        'group' => 'Group',
        'item' => 'Item',
        'content' => 'Content',
        'profile' => 'Profile',
        'exported_at' => 'Exported at',
        'full_name' => 'Full name',
        'phone' => 'Phone number',
        'email' => 'Email',
        'birth_date' => 'Date of birth',
        'gender' => 'Gender',
        'genders' => ['female' => 'Female', 'male' => 'Male', 'other' => 'Other'],
        'registered_at' => 'Account registered on',
        'created_at' => 'Profile created on',
        'addresses' => 'Address book',
        'address' => 'Address',
        'consents' => 'Consents',
        'consent_terms' => 'Store terms and policies',
        'consent_on' => 'Consented',
        'consent_off' => 'Not consented',
        'policy_version' => 'version :number',
        'consent_history' => 'Consent history',
        'consent_actions' => ['granted' => 'Consented', 'revoked' => 'Consent withdrawn'],
        'linked_accounts' => 'Linked accounts',
        'orders' => 'Orders',
        'order_address' => ':number: recipient',
        'order_note' => ':number: note',
        'order_line' => ':number: item',
    ],
    'phone_login' => [
        'label' => 'Sign in with a code sent to the phone number',
        'help' => 'Customers enter their phone number, receive a code and sign in without a password; a number without an account gets one after the correct code is entered. Needs a plugin that can send codes to phone numbers; without one the option stays hidden from customers.',
    ],
    'registration_verification' => [
        'label' => 'Verification when customers sign up',
        'none' => 'None — create the account once all details are filled in',
        'email' => 'Email — send a verification link',
        'otp' => 'OTP — send a code to the phone number (needs a plugin that messages phone numbers)',
        'help' => 'Customers enter name, email, phone and password. If the email or phone matches a customer who already ordered, verification is always required before the order history is claimed. Choosing OTP without a plugin that can reach phones falls back to the email link.',
    ],
    'operations' => [
        'replay' => ['label' => 'Finish moving merged profiles', 'description' => 'Moves points, vouchers and code usage left on merged customer profiles to the kept profile, and clears what remains for anonymised customers.'],
    ],
    'tabs' => [
        'customers_customers' => 'Customers',
        'customers_groups' => 'Customer groups',
    ],
];
