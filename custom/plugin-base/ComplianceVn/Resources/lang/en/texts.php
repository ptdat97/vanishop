<?php

return [
    'settings' => [
        'company_name' => 'Website owner name (:language)',
        'company_name_help' => 'Business, household business or individual name as registered. Must be public (Article 4, Decree 248/2026/ND-CP).',
        'company_address' => 'Head office address (:language)',
        'company_address_help' => 'Individuals: enter your residential address.',
        'legal_representative' => 'Legal representative',
        'legal_representative_help' => 'Only needed for companies and organisations.',
        'registration_number' => 'Business registration number or tax code',
        'registration_number_help' => 'Companies: certificate number, with issue date and place. Household businesses and individuals: tax code only.',
        'registration_date' => 'Issue date',
        'registration_date_help' => 'Day/month/year, for example 09/03/2025.',
        'registration_place' => 'Place of issue (:language)',
        'registration_place_help' => 'Authority that issued the business registration certificate.',
        'moit_url' => 'Ministry of Industry and Trade confirmation link',
        'moit_url_help' => 'Link to the website’s entry on online.gov.vn, received once the notification is confirmed. Leave empty if you do not have it yet.',
        'moit_badge' => 'Ministry of Industry and Trade badge',
        'moit_badge_help' => 'Badge image from the store’s account on online.gov.vn. Shown only with the confirmation link; leave empty to show a text label.',
    ],
    'checks' => [
        'owner' => 'The footer is missing website owner details: :fields. Enter them in this plugin’s settings.',
        'company_name' => 'name',
        'company_address' => 'head office address',
        'registration_number' => 'registration number or tax code',
        'terms' => 'Customers opening an account are not asked to agree to your terms. In Content → Pages, mark the pages they must agree to, then publish them in the Policies tab.',
    ],
];
