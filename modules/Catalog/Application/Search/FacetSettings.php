<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Search;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Domain\AttributeKind;
use Modules\Catalog\Domain\OptionDisplayType;
use Modules\Catalog\Persistence\Models\Attribute;
use Modules\Catalog\Persistence\Models\OptionType;
use Modules\Shared\Contracts\Settings;

/**
 * Bộ lọc của trang danh sách do Admin cấu hình (reference-parity §3.5-1, Admin → Catalog → Bộ lọc): bật/tắt, thứ tự,
 * kiểu hiển thị. Lưu ở `core`/`catalog.facets` = list<{key, enabled, display}>. Facet có sẵn: thương hiệu, giá (`price`,
 * kiểu `range`), từng loại tuỳ chọn biến thể đánh dấu "lọc được" (`opt:<mã>`, ADR-045 — loại ô màu lọc theo nhóm màu, hiển
 * thị ô màu hoặc danh sách), từng thuộc tính spec đánh dấu "dùng để lọc" (`attr:<mã>`). Facet mới tự thêm cuối danh sách,
 * đang bật.
 */
final class FacetSettings
{
    public const string SETTING = 'catalog.facets';

    public function __construct(private readonly Settings $settings) {}

    /**
     * Loại tuỳ chọn lọc được (kèm bản dịch), theo thứ tự hiển thị.
     *
     * @return Collection<int, OptionType>
     */
    public function optionTypes(): Collection
    {
        return OptionType::query()->with('translations')->where('is_filterable', true)->orderBy('position')->orderBy('code')->get();
    }

    /**
     * Thuộc tính thông số lọc được (kèm bản dịch), theo thứ tự hiển thị.
     *
     * @return Collection<int, Attribute>
     */
    public function attributes(): Collection
    {
        return Attribute::query()->with('translations')->where('kind', AttributeKind::Spec)->where('is_filterable', true)->orderBy('position')->orderBy('code')->get();
    }

    /**
     * @param  Collection<int, OptionType>|null  $optionTypes  {@see self::optionTypes()} đã đọc; null = tự đọc
     * @param  Collection<int, Attribute>|null  $attributes  {@see self::attributes()} đã đọc; null = tự đọc
     * @return array<string, array{key: string, type: 'brand'|'price'|'option'|'attribute', code: string|null, label: string, displays: list<string>}>
     */
    public function available(string $locale, ?Collection $optionTypes = null, ?Collection $attributes = null): array
    {
        $facets = [
            'brand' => ['key' => 'brand', 'type' => 'brand', 'code' => null, 'label' => __('catalog::labels.facet.brand', [], $locale), 'displays' => ['list']],
            'price' => ['key' => 'price', 'type' => 'price', 'code' => null, 'label' => __('catalog::labels.facet.price', [], $locale), 'displays' => ['range']],
        ];
        foreach ($optionTypes ?? $this->optionTypes() as $type) {
            $facets["opt:{$type->code}"] = [
                'key' => "opt:{$type->code}", 'type' => 'option', 'code' => $type->code, 'label' => (string) ($type->translate('name', $locale) ?? $type->code),
                // Ô màu: mặc định hiện ô màu theo nhóm màu.
                'displays' => $type->display_type === OptionDisplayType::Swatch ? ['swatch', 'list'] : ['list'],
            ];
        }
        foreach ($attributes ?? $this->attributes() as $attribute) {
            $facets["attr:{$attribute->code}"] = ['key' => "attr:{$attribute->code}", 'type' => 'attribute', 'code' => $attribute->code, 'label' => (string) ($attribute->translate('name', $locale) ?? $attribute->code), 'displays' => ['list']];
        }

        return $facets;
    }

    /**
     * Cấu hình đã lưu ghép với facet hiện có: theo thứ tự đã lưu, bỏ facet không còn, thêm facet mới ở cuối.
     *
     * @param  Collection<int, OptionType>|null  $optionTypes  {@see self::optionTypes()} đã đọc; null = tự đọc
     * @param  Collection<int, Attribute>|null  $attributes  {@see self::attributes()} đã đọc; null = tự đọc
     * @return list<array{key: string, type: string, code: string|null, label: string, displays: list<string>, enabled: bool, display: string}>
     */
    public function configured(string $locale, ?Collection $optionTypes = null, ?Collection $attributes = null): array
    {
        $available = $this->available($locale, $optionTypes, $attributes);
        $stored = $this->settings->get('core', self::SETTING);
        $result = [];
        foreach (is_array($stored) ? $stored : [] as $entry) {
            $key = is_array($entry) ? (string) ($entry['key'] ?? '') : '';
            if (! isset($available[$key]) || isset($result[$key])) {
                continue;
            }
            $display = (string) ($entry['display'] ?? $available[$key]['displays'][0]);
            $result[$key] = [...$available[$key], 'enabled' => (bool) ($entry['enabled'] ?? true), 'display' => in_array($display, $available[$key]['displays'], true) ? $display : $available[$key]['displays'][0]];
        }
        foreach ($available as $key => $facet) {
            $result[$key] ??= [...$facet, 'enabled' => true, 'display' => $facet['displays'][0]];
        }

        return array_values($result);
    }

    /**
     * @param  list<array{key?: mixed, enabled?: mixed, display?: mixed}>  $facets
     *
     * @throws ValidationException
     */
    public function save(array $facets, string $locale): void
    {
        $available = $this->available($locale);
        $clean = [];
        foreach ($facets as $index => $facet) {
            $key = (string) ($facet['key'] ?? '');
            $display = (string) ($facet['display'] ?? ($available[$key]['displays'][0] ?? 'list'));
            if (! isset($available[$key])) {
                throw ValidationException::withMessages(["facets.{$index}.key" => __('catalog::messages.facet_unknown')]);
            }
            if (! in_array($display, $available[$key]['displays'], true)) {
                throw ValidationException::withMessages(["facets.{$index}.display" => __('catalog::messages.facet_display_invalid')]);
            }
            $clean[$key] = ['key' => $key, 'enabled' => filter_var($facet['enabled'] ?? true, FILTER_VALIDATE_BOOL), 'display' => $display];
        }

        $this->settings->set('core', self::SETTING, array_values($clean));
    }
}
