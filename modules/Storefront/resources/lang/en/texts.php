<?php

// Chuỗi hiển thị từ server (ADR-049): nhãn định nghĩa, thông báo, lỗi — đọc bằng __('<namespace>::texts.<mục>.<khoá>').

return [
    'block_layout' => [
        'grid' => 'Even grid',
        'label' => 'Layout',
        'mosaic' => 'One large tile and small tiles',
        'rail' => 'Horizontal rail',
    ],
    'brand_link_type' => [
        'brand' => 'Brand',
    ],
    'catalog_link_type' => [
        'name_hidden' => ':name (hidden)',
    ],
    'category_link_type' => [
        'category' => 'Category',
    ],
    'checkout_request_form' => [
        'value_must_string_number_boolean' => 'The value must be a string/number/boolean.',
    ],
    'collection_link_type' => [
        'collections' => 'Collections',
    ],
    'menu_repository' => [
        'end_time_must_after_start' => 'The end time must be after the start time.',
        'invalid_badge' => 'Invalid badge.',
        'invalid_display' => 'Invalid display style.',
        'invalid_link_link_type_no' => 'Invalid link, or the link type no longer exists.',
        'invalid_time' => 'Invalid time.',
        'items_per_menu' => ' items per menu.',
        'items_without_link_need_label' => 'Items without a link need a label (group heading).',
        'location_allows_most_max_depth' => 'This location allows at most :max_depth levels.',
        'most' => 'At most',
        'theme_has_no_such_menu' => 'The theme has no such menu location.',
        'too_many_banners' => 'At most :max banners per mega menu.',
        'version_does_not_exist' => 'This version does not exist.',
    ],
    'page_blocks' => [
        'choose_image' => 'Choose an image from the media library.',
        'choose_video' => 'Choose a video from the media library.',
        'block_type_does_not_exist' => 'The block type does not exist or its plugin is disabled.',
        'blocks' => ' blocks.',
        'most' => 'At most',
    ],
    'product_link_type' => [
        'products' => 'Products',
    ],
    'return_form_presenter' => [
        'unchanged' => ' (unchanged)',
    ],
    'route_link_type' => [
        'account' => 'Account',
        'all_products' => 'All products',
        'brand' => 'Brand',
        'cart' => 'Cart',
        'category' => 'Category',
        'collection' => 'Collection',
        'home_page' => 'Home page',
        'my_orders' => 'My orders',
        'store_page' => 'Store page',
        'track_order' => 'Track order',
    ],
    'external_storefront' => [
        'mode' => 'Storefront mode',
        'native' => 'Blade (default)',
        'headless' => 'External storefront (Headless)',
        'mode_help' => 'Choose Blade for the built-in storefront or Headless for an external storefront.',
        'url' => 'External storefront URL',
        'url_help' => 'Used in Headless mode. Enter the scheme, hostname and optional port.',
        'keys' => 'Storefront server keys',
        'keys_help' => 'Add a random 64-digit hexadecimal key. Configure the same key as a server secret in Next.js.',
    ],
    'storefront_service_provider' => [
        'cart_links' => 'Cart links',
        'create_cart_links' => 'Create cart links for customers',
        'content_design' => 'Content & design',
        'design_tokens_json' => 'Design tokens (JSON)',
        'edit_storefront_design_home_page' => 'Edit the storefront design (home page, menus, header & footer)',
        'everyone' => 'Everyone',
        'facebook_zalo_image_shown_when' => 'Facebook/Zalo image shown when sharing a link to a page without its own image (home page, categories without images…). Ideally a 1200 × 630 px landscape image.',
        'featured_search_keywords' => 'Featured search keywords',
        'link_sharing_image' => 'Link sharing image',
        'maintenance_message' => 'Maintenance message',
        'maintenance_page_text_leave_empty' => 'Maintenance page text. Leave empty: use the theme\'s default sentence.',
        'one_keyword_per_line_most' => 'One keyword per line (at most 10): suggested in the search box and on the search page before typing.',
        'override_theme_s_tokens_color' => 'Override the theme\'s tokens, e.g. {"color-primary": "#0f766e", "radius": "0.75rem"} → CSS variables --vani-*.',
        'products_per_page' => 'Products per page',
        'products_per_page_help' => 'Enter 12 to 60. Leave blank to use the default of 24. Applies to category, brand, collection and search pages, and to the Storefront API when per_page is omitted.',
        'show_prices' => 'Show prices',
        'shown_under_store_name_google' => 'Shown under the store name on Google and when sharing the home page link on Facebook/Zalo; pages without their own description use it too. Ideally 1–2 sentences, under 160 characters.',
        'signed_customers_only' => 'Signed-in customers only',
        'signed_customers_only_guests_see' => '"Signed-in customers only": guests see "Sign in to see prices" and cannot add to cart/order; the Storefront API returns null prices and JSON-LD has no price. Pages cached on the CDN keep the old version until the TTL expires — purge the CDN cache after changing.',
        'store_description_google_link_sharing' => 'Store description (Google, link sharing)',
        'store_maintenance' => 'Store maintenance',
        'store_s_active_theme_custom' => 'The store\'s active theme (custom/theme/*). A child theme overrides only some views; the rest come from its parent → vani-base.',
        'storefront_design' => 'Storefront design',
        'storefront_storefront_api_return_503' => 'On: the storefront and Storefront API return 503. Payment IPNs, shipping webhooks, the Integration API and /health keep running. Staff preview via Admin → Storefront design → "View page" (12-hour cookie). Pages cached on the CDN keep showing until the TTL expires — purge the CDN cache after changing.',
        'storefront_theme' => 'Storefront theme',
    ],
    'url_link_type' => [
        'custom_path' => 'Custom path',
    ],
    'mail' => [
        'open_link' => 'Open link',
    ],
    'tabs' => [
        'storefront_builder' => 'Home page',
        'storefront_menus' => 'Menus',
        'storefront_theme_settings' => 'Header & footer',
    ],
];
