<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure\Blocks;

trait MobileImageConfig
{
    public function validateConfig(array $config): array
    {
        $errors = [];
        $field = self::IMAGE_FIELD;
        $repeater = self::IMAGE_ROWS;
        $rows = $repeater === null ? [$config] : ($config[$repeater] ?? []);
        foreach ($rows as $index => $row) {
            if (! empty($row[$field.'_mobile']) && empty($row[$field])) {
                $path = $repeater === null ? $field : $repeater.'.'.$index.'.'.$field;
                $errors[$path] = __('vani-storefront-extras::texts.repeater.main_image_required');
            }
        }

        return $errors;
    }

    public function normalizeConfig(array $config): array
    {
        return $config;
    }
}
