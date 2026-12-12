<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\MediaDirectory;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Extension\Contracts\Extensions;
use Modules\Shared\Contracts\RichText;
use Modules\Storefront\Application\Builder\SystemFirst;
use Modules\Storefront\Contracts\PrefetchesProductCards;
use Modules\Storefront\Contracts\StorefrontBlock;
use Modules\Storefront\Contracts\StorefrontBlockConfig;
use Throwable;

/**
 * Lõi block dùng chung của storefront: registry khối, schema biên tập, validation và renderer.
 * Nơi lưu cấu hình thuộc về người dùng lõi này: Builder Engine (surface) hoặc trang theo thực thể (bộ sưu tập).
 */
final class PageBlocks
{
    public const int MAX_BLOCKS = 30;

    public function __construct(
        private readonly Extensions $extensions,
        private readonly MediaDirectory $media,
        private readonly ProductViews $cards,
    ) {}

    /**
     * @return array<string, StorefrontBlock>
     */
    public function types(): array
    {
        return SystemFirst::order(
            $this->extensions->implementations(StorefrontBlock::TAG, StorefrontBlock::class, fn (StorefrontBlock $block): string => $block->type()),
            $this->extensions,
        );
    }

    /**
     * Loại block cho trình biên tập: hệ thống trước, plugin sau; `plugin` = id plugin khai báo (null = hệ thống).
     *
     * @return list<array{type: string, label: string, plugin: string|null, fields: list<array<string, mixed>>}>
     */
    public function editorTypes(): array
    {
        $result = [];
        foreach ($this->types() as $type) {
            $result[] = [
                'type' => $type->type(),
                'label' => $type->label(),
                'plugin' => $this->extensions->ownerOf($type),
                'fields' => array_values(array_map(fn (FieldDefinition $field): array => $field->toArray(), array_filter($type->fields(), fn (FieldDefinition $field): bool => $field->editable))),
            ];
        }

        return $result;
    }

    /**
     * @param  list<array{type: string, config: array<string, mixed>}>  $blocks
     * @param  list<array{type: string, fields: list<array<string, mixed>>}>  $editorTypes
     * @return list<array{type: string, config: array<string, mixed>}>
     */
    public function editorBlocks(array $blocks, array $editorTypes): array
    {
        $fieldsByType = array_column($editorTypes, 'fields', 'type');
        $types = $this->types();
        foreach ($blocks as &$block) {
            $type = $types[$block['type']] ?? null;
            if ($type instanceof StorefrontBlockConfig) {
                $block['config'] = $this->extensions->call($type, fn (): array => $type->normalizeConfig($block['config']), $block['config'], 'storefront.block');
            }
            $block['config'] = $this->editorFields($block['config'], $fieldsByType[$block['type']] ?? []);
        }
        unset($block);

        return $blocks;
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  list<array<string, mixed>>  $fields
     * @return array<string, mixed>
     */
    private function editorFields(array $config, array $fields): array
    {
        foreach ($fields as $field) {
            $key = $field['key'];
            $value = $config[$key] ?? null;
            if (($field['legacy_markdown'] ?? false) && is_string($value)) {
                $config[$key] = RichText::renderMarkdown($value);
            } elseif ($field['type'] === 'repeater' && is_array($value)) {
                foreach ($value as $index => $row) {
                    if (is_array($row)) {
                        $config[$key][$index] = $this->editorFields($row, $field['fields']);
                    }
                }
            }
        }

        return $config;
    }

    /** @return array<string, list<mixed>> */
    public function inputRules(): array
    {
        return ['blocks' => ['present', 'array', 'max:'.self::MAX_BLOCKS], 'blocks.*' => ['array'], 'blocks.*.type' => ['required', 'string', 'max:64'], 'blocks.*.config' => ['nullable', 'array']];
    }

    /**
     * Validate theo schema của từng khối.
     *
     * @param  array<array{type?: mixed, config?: mixed}>  $blocks
     * @return array{blocks: list<array{type: string, config: array<string, mixed>}>, media_ids: list<int>}
     */
    public function validate(array $blocks): array
    {
        $blocks = array_values($blocks);
        if (count($blocks) > self::MAX_BLOCKS) {
            throw ValidationException::withMessages(['blocks' => __('storefront::texts.page_blocks.most').self::MAX_BLOCKS.__('storefront::texts.page_blocks.blocks')]);
        }
        $types = $this->types();
        $clean = [];
        $mediaFields = [];
        foreach ($blocks as $index => $block) {
            $type = $types[(string) ($block['type'] ?? '')] ?? throw ValidationException::withMessages(["blocks.{$index}.type" => __('storefront::texts.page_blocks.block_type_does_not_exist')]);
            $fields = $type->fields();
            $config = (array) ($block['config'] ?? []);
            $validator = Validator::make($config, $this->fieldRules($fields));
            if ($validator->fails()) {
                throw ValidationException::withMessages(collect($validator->errors()->messages())->mapWithKeys(fn (mixed $messages, mixed $key): array => ["blocks.{$index}.config.{$key}" => $messages])->all());
            }
            // Luật riêng của khối ngoài fields() (StorefrontBlockConfig) — vd. số chữ hiển thị của nội dung định dạng.
            if ($type instanceof StorefrontBlockConfig) {
                $errors = $type->validateConfig($config);
                if ($errors !== []) {
                    throw ValidationException::withMessages(collect($errors)->mapWithKeys(fn (string $message, string $key): array => ["blocks.{$index}.config.{$key}" => $message])->all());
                }
                $config = $type->normalizeConfig($config);
            }
            $clean[] = ['type' => $type->type(), 'config' => $this->cleanFields($config, $fields, "blocks.{$index}.config", $mediaFields)];
        }

        $mediaIds = array_values(array_unique(array_column($mediaFields, 'id')));
        $files = $mediaIds === [] ? [] : $this->media->find($mediaIds);
        $errors = [];
        foreach ($mediaFields as $path => $field) {
            $file = $files[$field['id']] ?? null;
            if ($file === null || ! str_starts_with($file->mimeType, $field['kind'].'/')) {
                $errors[$path] = __('storefront::texts.page_blocks.choose_'.$field['kind']);
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return ['blocks' => $clean, 'media_ids' => $mediaIds];
    }

    /**
     * @param  list<FieldDefinition>  $fields
     * @return array<string, list<mixed>>
     */
    private function fieldRules(array $fields, string $prefix = ''): array
    {
        $rules = [];
        foreach ($fields as $field) {
            $key = $prefix.$field->key;
            $rules[$key] = $field->rules();
            if ($field->type === 'repeater') {
                $rules[$key.'.*'] = ['array'];
                $rules += $this->fieldRules($field->fields, $key.'.*.');
            }
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  list<FieldDefinition>  $fields
     * @param  array<string, array{id: int, kind: string}>  $mediaFields
     * @return array<string, mixed>
     */
    private function cleanFields(array $config, array $fields, string $path, array &$mediaFields): array
    {
        $clean = [];
        foreach ($fields as $field) {
            if (! array_key_exists($field->key, $config)) {
                continue;
            }
            $value = $config[$field->key];
            $key = "{$path}.{$field->key}";
            if ($field->type === 'repeater' && is_array($value)) {
                foreach ($value as $index => $row) {
                    $value[$index] = $this->cleanFields($row, $field->fields, "{$key}.{$index}", $mediaFields);
                }
            }
            if (in_array($field->type, ['media', 'video'], true) && $value !== null) {
                $mediaFields[$key] = ['id' => (int) $value, 'kind' => $field->type === 'video' ? 'video' : 'image'];
            }
            if ($field->type === 'rich_text' && is_string($value)) {
                $value = $field->legacyMarkdown ? RichText::storeMarkdown($value) : RichText::sanitize($value);
                foreach (RichText::mediaIds($value) as $mediaId) {
                    $mediaFields["{$key}.{$mediaId}"] = ['id' => $mediaId, 'kind' => 'image'];
                }
            }
            $clean[$field->key] = $value;
        }

        return $clean;
    }

    /**
     * Dữ liệu các khối đã cấu hình — một nguồn cho mọi kênh (ADR-044 đợt A2): Storefront API `GET /pages/home` trả dữ liệu
     * này, Blade render nó bằng view của khối. Khối lỗi (loại không còn, resolve lỗi) bị bỏ, ghi log.
     *
     * @param  list<array{type: string, config: array<string, mixed>}>  $blocks
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    public function resolve(array $blocks): array
    {
        return $blocks === [] ? [] : $this->resolveWith($this->types(), $blocks);
    }

    /**
     * @param  array<string, StorefrontBlock>  $types
     * @param  list<array{type: string, config: array<string, mixed>}>  $blocks
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    private function resolveWith(array $types, array $blocks): array
    {
        $locale = App::getLocale();
        $prepared = [];
        foreach ($blocks as $block) {
            $type = $types[$block['type']] ?? null;
            if ($type === null) {
                continue;
            }
            $prepared[] = [$type, $block['config']];
        }

        // Khối có thẻ sản phẩm khai báo trước: dựng thẻ một lần cho cả trang (§6b L66).
        return $this->cards->prefetching($locale, function () use ($prepared, $locale): array {
            $productIds = [];
            foreach ($prepared as [$type, $config]) {
                if ($type instanceof PrefetchesProductCards) {
                    try {
                        $declared = $this->extensions->call($type, fn (): array => $type->productIds($config, $locale), [], 'storefront.block');
                        $productIds = [...$productIds, ...array_map('intval', $declared)];
                    } catch (Throwable $exception) {
                        report($exception);
                    }
                }
            }

            return $productIds;
        }, function () use ($prepared, $locale): array {
            $resolved = [];
            foreach ($prepared as [$type, $config]) {
                try {
                    $data = $this->extensions->call($type, fn (): array => $type->resolve($config, $locale), null, 'storefront.block');
                    if ($data !== null) {
                        $resolved[] = ['type' => $type->type(), 'data' => $data];
                    }
                } catch (Throwable $exception) {
                    report($exception);
                    Log::warning('Dựng khối storefront lỗi, bỏ qua.', ['type' => $type->type()]);
                }
            }

            return $resolved;
        });
    }

    /**
     * Render các khối đã cấu hình cho Blade: cùng dữ liệu với {@see self::resolve()}; khối render lỗi bị bỏ, ghi log.
     * `$context` là biến thêm cho view của khối (vd. ngữ cảnh trang khi khối làm phần đầu trang).
     *
     * @param  list<array{type: string, config: array<string, mixed>}>  $blocks
     * @param  array<string, mixed>  $context
     * @return list<array{type: string, data: array<string, mixed>, html: HtmlString}>
     */
    public function render(array $blocks, array $context = []): array
    {
        if ($blocks === []) {
            return [];
        }
        $types = $this->types();
        $rendered = [];
        foreach ($this->resolveWith($types, $blocks) as $block) {
            try {
                $html = new HtmlString(view($types[$block['type']]->view(), $block['data'] + $context)->render());
                $rendered[] = [...$block, 'html' => $html];
            } catch (Throwable $exception) {
                report($exception);
                Log::warning('Render khối storefront lỗi, bỏ qua.', ['type' => $block['type']]);
            }
        }

        return $rendered;
    }
}
