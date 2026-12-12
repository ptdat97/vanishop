<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Media;

use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\Data\ImageSize;
use Modules\Catalog\Contracts\ImageSizeProvider;
use Modules\Extension\Contracts\Extensions;
use Modules\Tenancy\Contracts\Settings;
use Throwable;

/**
 * Các kích thước ảnh thu nhỏ được phép tạo (0.3.87) — cấu hình ở Admin → Thư viện ảnh → Kích thước ảnh:
 *
 * - **Bề rộng chung** (`media.widths`, mặc định theo `vanishop.media.cache.widths`): ảnh bất kỳ (logo, banner, bài viết…),
 *   chỉ thu nhỏ theo bề rộng, giữ tỉ lệ gốc — nguồn của `srcset` thường.
 * - **Ảnh sản phẩm** (`media.product_widths`, `media.product_ratio`, mặc định 2:3): có thể dùng bề rộng riêng và cắt về đúng tỉ lệ để lưới sản phẩm
 *   đều nhau; `original` = giữ tỉ lệ gốc.
 * - **Kích thước có tên** do plugin khai báo (`ImageSizeProvider`), nhân viên ghi đè rộng/cao/cắt khung (`media.size_overrides`).
 * - **Kích thước tự tạo** (`media.custom_sizes`): dùng tên `custom.<code>` với cùng cơ chế tạo ảnh.
 *
 * Chỉ các kích thước này được tạo khi có request (chặn URL tuỳ ý làm đầy đĩa/CPU).
 *
 * @phpstan-type CustomSize array{code: string, label: string, width: int, height?: ?int, crop: bool}
 */
final class ImageSizes
{
    public const string PRODUCT = 'product';

    public const array RATIOS = ['original' => 'catalog::texts.image_sizes.keep_original_ratio', '2:3' => 'catalog::texts.image_sizes.text_23_portrait_fashion', '3:4' => '3:4', '4:5' => '4:5', '1:1' => 'catalog::texts.image_sizes.text_11_square'];

    public const string DEFAULT_RATIO = '2:3';

    public const int MAX_WIDTHS = 8;

    public const int MAX_CUSTOM_SIZES = 12;

    private const string NAMESPACE = 'core';

    /** @var array{widths: list<int>, productWidths: ?list<int>, ratio: ?array{int, int}, custom: list<CustomSize>, named: array<string, ImageSize>, variants: array<string, ImageSize>}|null */
    private ?array $memo = null;

    /** @var array<string, list<ImageSize>> "ngôn ngữ|nhóm" → kích thước (nhãn theo ngôn ngữ); mỗi URL ảnh trên trang đều hỏi */
    private array $responsive = [];

    public function __construct(
        private readonly Settings $settings,
        private readonly Extensions $extensions,
    ) {}

    /**
     * @return list<int> tăng dần
     */
    public function widths(): array
    {
        return $this->load()['widths'];
    }

    /** @return list<int>|null */
    public function productWidthOverrides(): ?array
    {
        return $this->load()['productWidths'];
    }

    /** @return list<CustomSize> */
    public function customSizes(): array
    {
        return $this->load()['custom'];
    }

    /**
     * Tỉ lệ ảnh sản phẩm [rộng, cao]; null = giữ tỉ lệ gốc.
     *
     * @return array{int, int}|null
     */
    public function productRatio(): ?array
    {
        return $this->load()['ratio'];
    }

    public function quality(): int
    {
        return max(1, min(100, (int) $this->settings->get(self::NAMESPACE, 'media.quality', config('vanishop.media.cache.quality', 80))));
    }

    /**
     * Kích thước theo bề rộng: `null` nhóm = thu nhỏ giữ tỉ lệ, `product` = cắt theo tỉ lệ ảnh sản phẩm.
     *
     * @return list<ImageSize>
     */
    public function responsive(?string $group = null): array
    {
        return $this->responsive[App::getLocale().'|'.$group] ??= $this->responsiveSizes($group);
    }

    /** @return list<ImageSize> */
    private function responsiveSizes(?string $group): array
    {
        $product = $group === self::PRODUCT;
        $widths = $product ? ($this->productWidthOverrides() ?? $this->widths()) : $this->widths();
        $ratio = $product ? $this->productRatio() : null;
        $sizes = [];
        foreach ($widths as $width) {
            $height = $ratio === null ? null : $this->heightFor($width, $ratio);
            if ($height !== null && $height > ImageSize::MAX) {
                continue;
            }
            $sizes[] = $height === null
                ? new ImageSize("w{$width}", "{$width}px", $width)
                : new ImageSize(self::PRODUCT.".w{$width}", __('catalog::texts.image_sizes.product_widthpx', ['width' => $width]), $width, $height, true);
        }

        return $sizes;
    }

    /**
     * Kích thước có tên do plugin hoặc nhân viên khai báo.
     */
    public function named(string $name): ?ImageSize
    {
        return $this->load()['named'][$name] ?? null;
    }

    /**
     * @return list<ImageSize>
     */
    public function namedSizes(): array
    {
        return array_values($this->load()['named']);
    }

    /**
     * Mọi kích thước được phép tạo, theo khoá tên file.
     *
     * @return array<string, ImageSize>
     */
    public function variants(): array
    {
        return $this->load()['variants'];
    }

    public function find(string $key): ?ImageSize
    {
        return $this->load()['variants'][$key] ?? null;
    }

    /**
     * Cho màn hình Admin: kích thước có tên kèm plugin khai báo và giá trị mặc định.
     *
     * @return list<array{name: string, label: string, plugin: ?string, default: array<string, mixed>, current: array<string, mixed>, overridden: bool}>
     */
    public function catalog(): array
    {
        $overrides = $this->overrides();
        $rows = [];
        foreach ($this->declared() as $name => [$size, $plugin]) {
            $current = $this->load()['named'][$name] ?? $size;
            $rows[] = ['name' => $name, 'label' => $size->label, 'plugin' => $plugin, 'default' => $size->toArray(), 'current' => $current->toArray(), 'overridden' => isset($overrides[$name])];
        }

        return $rows;
    }

    /**
     * Lưu cấu hình từ Admin (đã validate dạng ở controller).
     *
     * @param  array{widths: list<int>, product_widths?: ?list<int>, product_ratio: string, quality: int, overrides?: array<string, array{width: int, height?: ?int, crop?: bool}|null>, custom_sizes?: list<CustomSize>}  $input
     */
    public function save(array $input): void
    {
        $widths = array_values(array_unique(array_map('intval', $input['widths'])));
        sort($widths);
        if ($widths === [] || count($widths) > self::MAX_WIDTHS) {
            throw ValidationException::withMessages(['widths' => __('catalog::texts.image_sizes.requires_1').self::MAX_WIDTHS.__('catalog::texts.image_sizes.widths')]);
        }

        $ratioCode = array_key_exists($input['product_ratio'], self::RATIOS) ? $input['product_ratio'] : self::DEFAULT_RATIO;
        $ratio = $this->ratioFor($ratioCode);
        $productWidths = array_key_exists('product_widths', $input) ? $input['product_widths'] : $this->productWidthOverrides();
        foreach ($productWidths ?? [] as $index => $width) {
            if ($ratio !== null && $this->heightFor((int) $width, $ratio) > ImageSize::MAX) {
                throw ValidationException::withMessages(["product_widths.{$index}" => __('catalog::texts.image_sizes.product_height_limit', ['width' => $width, 'max' => ImageSize::MAX])]);
            }
        }

        $declared = $this->declared();
        $custom = [];
        foreach ($input['custom_sizes'] ?? [] as $index => $row) {
            $name = 'custom.'.$row['code'];
            if (isset($declared[$name])) {
                throw ValidationException::withMessages(["custom_sizes.{$index}.code" => __('catalog::texts.image_sizes.custom_code_in_use')]);
            }
            if ($row['crop'] && ! isset($row['height'])) {
                throw ValidationException::withMessages(["custom_sizes.{$index}.height" => __('catalog::texts.image_sizes.crop_needs_height')]);
            }
            $custom[] = ['code' => $row['code'], 'label' => $row['label'], 'width' => (int) $row['width'], 'height' => isset($row['height']) ? (int) $row['height'] : null, 'crop' => (bool) $row['crop']];
        }

        $overrides = [];
        foreach ((array) ($input['overrides'] ?? []) as $name => $override) {
            if ($override === null || ! isset($declared[$name])) {
                continue;
            }
            try {
                $size = new ImageSize($name, $declared[$name][0]->label, (int) $override['width'], isset($override['height']) ? (int) $override['height'] : null, (bool) ($override['crop'] ?? false));
            } catch (\InvalidArgumentException $exception) {
                throw ValidationException::withMessages(["overrides.{$name}" => $exception->getMessage()]);
            }
            if ($size->toArray() !== $declared[$name][0]->toArray()) {
                $overrides[$name] = ['width' => $size->width, 'height' => $size->height, 'crop' => $size->crop];
            }
        }

        DB::transaction(function () use ($input, $widths, $ratioCode, $productWidths, $custom, $overrides): void {
            $this->settings->set(self::NAMESPACE, 'media.widths', $widths);
            $this->settings->set(self::NAMESPACE, 'media.product_ratio', $ratioCode);
            $this->settings->set(self::NAMESPACE, 'media.quality', max(1, min(100, (int) $input['quality'])));
            $this->settings->set(self::NAMESPACE, 'media.size_overrides', $overrides);
            if (array_key_exists('product_widths', $input)) {
                $this->settings->set(self::NAMESPACE, 'media.product_widths', $productWidths === null ? null : $this->normalizeWidths($productWidths));
            }
            if (array_key_exists('custom_sizes', $input)) {
                $this->settings->set(self::NAMESPACE, 'media.custom_sizes', $custom);
            }
        });
        $this->memo = null;
        $this->responsive = [];
    }

    public function ratioCode(): string
    {
        $code = (string) $this->settings->get(self::NAMESPACE, 'media.product_ratio', config('vanishop.media.cache.product_ratio', self::DEFAULT_RATIO));

        return array_key_exists($code, self::RATIOS) ? $code : self::DEFAULT_RATIO;
    }

    /**
     * @return array{widths: list<int>, productWidths: ?list<int>, ratio: ?array{int, int}, custom: list<CustomSize>, named: array<string, ImageSize>, variants: array<string, ImageSize>}
     */
    private function load(): array
    {
        if ($this->memo !== null) {
            return $this->memo;
        }

        $widths = $this->normalizeWidths((array) $this->settings->get(self::NAMESPACE, 'media.widths', config('vanishop.media.cache.widths', [160, 400, 800, 1600])));
        $productWidths = $this->settings->get(self::NAMESPACE, 'media.product_widths');
        $custom = $this->settings->get(self::NAMESPACE, 'media.custom_sizes', []);

        $overrides = $this->overrides();
        $named = [];
        foreach ($this->declared() as $name => [$size]) {
            $override = $overrides[$name] ?? null;
            $named[$name] = $override === null ? $size : new ImageSize($name, $size->label, (int) $override['width'], $override['height'] === null ? null : (int) $override['height'], (bool) $override['crop']);
        }
        foreach ($custom as $size) {
            $name = 'custom.'.$size['code'];
            $named[$name] ??= new ImageSize($name, $size['label'], $size['width'], $size['height'], $size['crop']);
        }

        $this->memo = [
            'widths' => $widths,
            'productWidths' => is_array($productWidths) ? $this->normalizeWidths($productWidths) : null,
            'ratio' => $this->ratioFor($this->ratioCode()),
            'custom' => $custom,
            'named' => $named,
            'variants' => [],
        ];
        foreach ([...$this->responsive(), ...$this->responsive(self::PRODUCT), ...array_values($named)] as $size) {
            $this->memo['variants'][$size->key()] ??= $size;
        }

        return $this->memo;
    }

    /**
     * @param  array<array-key, mixed>  $widths
     * @return list<int>
     */
    private function normalizeWidths(array $widths): array
    {
        $widths = array_values(array_unique(array_filter(array_map('intval', $widths), fn (int $width): bool => $width >= ImageSize::MIN && $width <= ImageSize::MAX)));
        sort($widths);

        return $widths;
    }

    /** @return array{int, int}|null */
    private function ratioFor(string $code): ?array
    {
        if ($code === 'original') {
            return null;
        }
        [$width, $height] = explode(':', $code);

        return [(int) $width, (int) $height];
    }

    /** @param array{int, int} $ratio */
    private function heightFor(int $width, array $ratio): int
    {
        return (int) round($width * $ratio[1] / $ratio[0]);
    }

    /**
     * Kích thước plugin khai báo (tên → [kích thước, plugin]); plugin lỗi bị bỏ qua.
     *
     * @return array<string, array{ImageSize, ?string}>
     */
    private function declared(): array
    {
        $result = [];
        foreach ($this->extensions->implementations(ImageSizeProvider::TAG, ImageSizeProvider::class, fn (object $provider): string => $provider::class) as $provider) {
            $sizes = $this->extensions->call($provider, fn (): array => $provider->sizes(), [], 'catalog.image_sizes');
            foreach ($sizes as $size) {
                if (! isset($result[$size->name])) {
                    $result[$size->name] = [$size, $this->extensions->ownerOf($provider)];
                }
            }
        }

        return $result;
    }

    /**
     * @return array<string, array{width: int, height: ?int, crop: bool}>
     */
    private function overrides(): array
    {
        try {
            $value = $this->settings->get(self::NAMESPACE, 'media.size_overrides', []);
        } catch (Throwable) {
            return [];
        }

        return is_array($value) ? $value : [];
    }
}
