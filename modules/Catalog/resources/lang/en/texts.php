<?php

// Chuỗi hiển thị từ server (ADR-049): nhãn định nghĩa, thông báo, lỗi — đọc bằng __('<namespace>::texts.<mục>.<khoá>').

return [
    'admin_queries' => [
        'no_customs' => 'Incomplete customs data (not sold abroad)',
        'no_attributes' => 'No attributes yet (material, care…)',
        'no_origin' => 'No country of origin',
        'no_category' => 'No category',
        'no_description' => 'No description',
        'no_image' => 'No image',
        'no_sku' => 'No SKU',
        'sku_missing_weight' => 'SKU without weight (using the default)',
    ],
    'admin_search' => [
        'products' => 'Products',
    ],
    'catalog_service_provider' => [
        'default_weight_gram' => 'Default weight per item (grams)',
        'default_weight_gram_help' => 'Used when a SKU has no weight: shipping rates at checkout and carrier files. Enter real weights per SKU if shipping is charged by weight.',
        'edit_catalogue_products_brands_categories' => 'Edit the catalogue (products, brands, categories, attributes, colours, sizes)',
        'manage_media_library_upload_folders' => 'Manage the Media library (upload, folders, rename, delete unused images)',
        'media_library' => 'Media library',
        'placeholder_image' => 'Placeholder image',
        'products' => 'Products',
        'shown_products_without_images_product' => 'Shown for products without images (product cards, Storefront API) and for plugin content when an image is missing. Leave empty: the theme\'s empty frame.',
        'product_code_digits' => 'Digits in suggested code',
        'product_code_digits_help' => 'Length of the number part when a prefix is set, e.g. 4 → SP0001.',
        'product_code_prefix' => 'Product code prefix',
        'product_code_prefix_help' => 'Suggested code for new products = prefix + sequence, e.g. SP → SP0001, SP0002. Empty: increment the trailing number of the latest code (AO012 → AO013).',
        'view_choose_images_from_media' => 'View and choose images from the Media library',
    ],
    'image_size_controller' => [
        'image_cache_cleared_thumbnails_regenerated' => 'Image cache cleared; thumbnails are regenerated as people view them.',
        'image_sizes_saved_new_images' => 'Image sizes saved. New images are generated gradually as people view them.',
    ],
    'image_sizes' => [
        'crop_needs_height' => 'Enter a height to crop the image.',
        'custom_code_in_use' => 'A plugin already declares this size code.',
        'keep_original_ratio' => 'Keep the original ratio',
        'product_height_limit' => 'At the selected ratio, a width of :width px would produce a height above :max px.',
        'product_widthpx' => 'Product :widthpx',
        'requires_1' => 'Requires 1–',
        'text_11_square' => '1:1 (square)',
        'text_23_portrait_fashion' => '2:3 (portrait, fashion)',
        'widths' => ' widths.',
    ],
    'product_controller' => [
        'delete' => 'Delete (no orders yet)',
        'export_file' => 'Export file',
        'put_sale' => 'Put on sale',
        'stop_selling_hide_from_store' => 'Stop selling (hide from the store)',
    ],
    'stale_record' => [
        'data_was_updated_someone_else' => 'The data was updated by someone else. Please reload the page and edit again.',
    ],
    'tabs' => [
        'media_library' => 'Media library',
        'media_sizes' => 'Image sizes',
        'catalog_products' => 'Products',
        'catalog_categories' => 'Categories',
        'catalog_collections' => 'Collections',
        'catalog_brands' => 'Brands',
        'catalog_option_types' => 'Variant options',
        'catalog_attributes' => 'Attributes',
        'catalog_filters' => 'Filters',
        'catalog_search' => 'Synonyms',
        'catalog_link_types' => 'Link types',
    ],
    'operations' => [
        'rebuild_listing' => ['label' => 'Rebuild product listing', 'description' => 'Rebuilds listing, filter and price index data from source data. Use when listings look wrong.'],
        'refresh_collections' => ['label' => 'Refresh automatic collections', 'description' => 'Updates automatic collections with time-based conditions. Run now recalculates every collection.'],
        'search_index' => ['label' => 'Check product search', 'description' => 'Compares search results with product data and rebuilds the index if they differ. Run right after restoring data from a backup.'],
        'warm_media' => ['label' => 'Warm image thumbnails', 'description' => 'Generates every image size ahead so shoppers do not wait on first view. Runs in the background with no time limit. Several servers: run on each one.'],
    ],
];
