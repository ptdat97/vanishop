<?php

declare(strict_types=1);

namespace Modules\Extension\Contracts\Data;

use Modules\Shared\Contracts\PluginApi;
use Modules\Shared\Contracts\RichText;

/**
 * Trường form do plugin khai báo (phần form trên màn hình Admin của Core — ADR-030). Admin render chung,
 * Core validate theo kiểu trước khi gọi `save` của plugin.
 */
#[PluginApi]
final readonly class FieldDefinition
{
    /**
     * `media` (0.3.87): id ảnh của Thư viện ảnh; `video` (0.3.91): id video của Thư viện ảnh — ô chọn dùng chung. `money`: số tiền
     * nguyên minor unit (VND: đồng), không âm — Admin hiện ô tiền có nhóm nghìn và ký hiệu tiền.
     */
    public const array TYPES = ['string', 'text', 'rich_text', 'int', 'money', 'bool', 'select', 'date', 'media', 'video', 'repeater'];

    /**
     * @param  array<array-key, string>  $options  (select) giá trị => nhãn
     * @param  list<self>  $fields  các trường trong mỗi dòng repeater của Builder
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $type = 'string',
        public bool $required = false,
        public array $options = [],
        public ?string $help = null,
        public int $max = 255,
        public array $fields = [],
        public bool $editable = true,
        public bool $legacyMarkdown = false,
        /** Giới hạn giá trị của trường `int`/`money` (0.5.203), null = không giới hạn (`money` mặc định tối thiểu 0). */
        public ?int $minValue = null,
        public ?int $maxValue = null,
        /** Chỉ trường checkout: khoá của ô `bool` cùng plugin phải được tích thì trường này mới hiện và được kiểm ({@see onlyWhen()}). */
        public ?string $showWhen = null,
        /** Trường `money` là giá bán ở tiền tệ cửa hàng: Admin nhập theo cài đặt giá đã/chưa gồm thuế; giá trị gửi lên luôn đã gồm thuế. */
        public bool $sellingPrice = false,
    ) {
        if (! in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException("Kiểu trường [{$type}] không hỗ trợ.");
        }
        if (preg_match('/^[a-z][a-z0-9_]{0,63}$/', $key) !== 1) {
            throw new \InvalidArgumentException("Khoá trường [{$key}] phải là snake_case.");
        }
        if ($type === 'repeater' && ($max < 1 || $max > 50 || $fields === [] || count(array_unique(array_column($fields, 'key'))) !== count($fields) || in_array('repeater', array_column($fields, 'type'), true))) {
            throw new \InvalidArgumentException('Repeater cần từ 1 đến 50 dòng và các trường con có khoá riêng, một cấp.');
        }
    }

    public static function string(string $key, string $label, bool $required = false, ?string $help = null, int $max = 255): self
    {
        return new self($key, $label, 'string', $required, help: $help, max: $max);
    }

    public static function text(string $key, string $label, bool $required = false, ?string $help = null, int $max = 5000): self
    {
        return new self($key, $label, 'text', $required, help: $help, max: $max);
    }

    public static function richText(string $key, string $label, bool $required = false, ?string $help = null, int $max = 5000, bool $legacyMarkdown = false): self
    {
        return new self($key, $label, 'rich_text', $required, help: $help, max: $max, legacyMarkdown: $legacyMarkdown);
    }

    public static function int(string $key, string $label, bool $required = false, ?string $help = null, ?int $min = null, ?int $max = null): self
    {
        return new self($key, $label, 'int', $required, help: $help, minValue: $min, maxValue: $max);
    }

    /** Số tiền minor unit (VND: đồng), không âm; Admin nhập bằng ô tiền định dạng. */
    public static function money(string $key, string $label, bool $required = false, ?string $help = null, ?int $max = null): self
    {
        return new self($key, $label, 'money', $required, help: $help, minValue: 0, maxValue: $max);
    }

    /** Giá bán cho khách (`money`): giá trị lưu đã gồm thuế; Admin hiện ô nhập giá bán dùng chung. */
    public static function sellingPrice(string $key, string $label, bool $required = false, ?string $help = null, ?int $max = null): self
    {
        return new self($key, $label, 'money', $required, help: $help, minValue: 0, maxValue: $max, sellingPrice: true);
    }

    public static function bool(string $key, string $label, ?string $help = null): self
    {
        return new self($key, $label, 'bool', help: $help);
    }

    /**
     * @param  array<array-key, string>  $options
     */
    public static function select(string $key, string $label, array $options, bool $required = false, ?string $help = null): self
    {
        return new self($key, $label, 'select', $required, $options, $help);
    }

    public static function date(string $key, string $label, bool $required = false, ?string $help = null): self
    {
        return new self($key, $label, 'date', $required, help: $help);
    }

    /**
     * Ảnh của Thư viện ảnh (0.3.87): giá trị là id ảnh; hiển thị bằng `Catalog\Contracts\MediaUrls::image()` / `srcset()`.
     */
    public static function media(string $key, string $label, bool $required = false, ?string $help = null): self
    {
        return new self($key, $label, 'media', $required, help: $help);
    }

    /**
     * Video của Thư viện ảnh (0.3.91, mp4/webm): giá trị là id; hiển thị bằng `Catalog\Contracts\MediaUrls::url($id)` (video: URL file gốc).
     */
    public static function video(string $key, string $label, bool $required = false, ?string $help = null): self
    {
        return new self($key, $label, 'video', $required, help: $help);
    }

    /** @param list<self> $fields */
    public static function repeater(string $key, string $label, array $fields, int $max = 12, bool $required = false, ?string $help = null): self
    {
        return new self($key, $label, 'repeater', $required, help: $help, max: $max, fields: $fields);
    }

    /** Bản sao chỉ hiện khi khách tích ô `bool` có khoá này (trường checkout); `required` chỉ áp khi trường đang hiện. */
    public function onlyWhen(string $boolKey): self
    {
        return new self($this->key, $this->label, $this->type, $this->required, $this->options, $this->help, $this->max, $this->fields,
            $this->editable, $this->legacyMarkdown, $this->minValue, $this->maxValue, $boolKey, $this->sellingPrice);
    }

    /**
     * @return list<mixed>
     */
    public function rules(): array
    {
        $presence = $this->required ? 'required' : 'nullable';

        return match ($this->type) {
            'string', 'text' => [$presence, 'string', "max:{$this->max}"],
            'rich_text' => RichText::rules($this->max, $this->required),
            'int', 'money' => [$presence, 'integer', ...($this->minValue === null ? [] : ["min:{$this->minValue}"]), ...($this->maxValue === null ? [] : ["max:{$this->maxValue}"])],
            'bool' => ['nullable', 'boolean'],
            'select' => [$presence, 'string', 'in:'.implode(',', array_map('strval', array_keys($this->options)))],
            'date' => [$presence, 'date_format:Y-m-d'],
            'media', 'video' => [$presence, 'integer', 'min:1'],
            'repeater' => [$presence, 'array', 'list', "max:{$this->max}"],
            // Không tới được: constructor đã chặn kiểu ngoài TYPES.
            default => throw new \InvalidArgumentException("Kiểu trường [{$this->type}] không hỗ trợ."),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        // Nhãn/help/lựa chọn có thể là khoá dịch (khai báo lúc boot) — dịch theo ngôn ngữ hiện tại (ADR-049).
        return [
            'key' => $this->key, 'label' => __($this->label), 'type' => $this->type, 'required' => $this->required,
            'options' => array_map(fn (string $label): string => (string) __($label), $this->options),
            'help' => $this->help === null ? null : __($this->help),
        ] + ($this->legacyMarkdown ? ['legacy_markdown' => true] : []) + ($this->sellingPrice ? ['selling_price' => true] : []) + ($this->type === 'repeater' ? [
            'max' => $this->max,
            'fields' => array_values(array_map(fn (self $field): array => $field->toArray(), array_filter($this->fields, fn (self $field): bool => $field->editable))),
        ] : []);
    }
}
