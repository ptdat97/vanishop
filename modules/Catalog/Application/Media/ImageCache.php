<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Media;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\Encoders\PngEncoder;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\Interfaces\EncoderInterface;
use Intervention\Image\Interfaces\ImageInterface;
use Intervention\Image\Interfaces\ImageManagerInterface;
use Modules\Catalog\Contracts\Data\ImageSize;
use Modules\Catalog\Contracts\ImageFormat;
use Modules\Catalog\Persistence\Models\Media;
use Modules\Extension\Contracts\Extensions;
use Modules\Shared\Contracts\PageCacheTags;

/**
 * Ảnh thu nhỏ tạo khi có request đầu tiên và lưu tại public/cache:
 *
 * - URL `/cache/media/{ab}/{checksum}-{kích thước}.{ext}` (kích thước `w400`, `w400h600`, `w400h600c` — ImageSize::key):
 *   file có sẵn → web server trả tĩnh; chưa có → route Laravel gọi render() rồi trả file (ImageCacheController).
 * - Chỉ các kích thước của ImageSizes (cấu hình Admin + plugin); không phóng to; không có bản phù hợp → ảnh gốc
 *   (original()).
 * - **Ảnh gốc** phục vụ ra ngoài cũng đi qua cache (original(), khoá `o{rộng}h{cao}`): file tải lên thu vừa khung
 *   `vanishop.media.cache.original`, nén, bỏ EXIF. URL file tải lên thật (sourceUrl()) chỉ Core dùng; plugin/theme chỉ
 *   nhận URL qua MediaUrls/MediaDirectory/`vani_*` nên không bao giờ thấy file gốc. Video không xử lý được → file gốc.
 * - Ảnh sản phẩm (`group: product`) cắt theo tỉ lệ cấu hình (mặc định 2:3) để lưới đều nhau; ảnh khác giữ tỉ lệ gốc.
 * - Định dạng giữ như gốc; plugin đóng góp ImageFormat (vd. vani.media-webp) thì dùng định dạng của plugin.
 * - Ảnh gốc định danh theo checksum, kích thước nằm trong tên file → bản cache không bao giờ cũ, không cần so mtime.
 * - Khoá file khi tạo để nhiều request cùng lúc chỉ resize một lần; ghi file tạm rồi rename (không lộ file dở). Disk local
 *   đọc thẳng từ đường dẫn file (không nạp cả ảnh gốc vào bộ nhớ PHP hai lần).
 */
final class ImageCache
{
    /** MIME nguồn xử lý được → đuôi file khi giữ định dạng gốc. */
    public const array SOURCES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /** Đuôi file đầu ra hợp lệ (khớp route). */
    public const array EXTENSIONS = ['jpg', 'png', 'webp', 'avif'];

    /** Mẫu khoá kích thước trong tên file (khớp route). */
    public const string KEY_PATTERN = '(?:o[0-9]{1,4}h[0-9]{1,4}|w[0-9]{1,4}(?:h[0-9]{1,4}(?:c(?:-f[0-9]{1,3}-[0-9]{1,3}-[0-9a-f]{20})?)?)?)';

    public function __construct(
        private readonly ImageManagerInterface $images,
        private readonly Extensions $extensions,
        private readonly ImageSizes $sizes,
        private readonly string $directory,
    ) {}

    /**
     * URL ảnh: `$size` số = bản nhỏ nhất rộng ≥ số đó (theo `$group`: null giữ tỉ lệ, `product` cắt theo tỉ lệ sản phẩm);
     * chuỗi = kích thước có tên (plugin). Không có `$size` hoặc không có bản phù hợp → ảnh gốc đã xử lý (original()).
     */
    public function url(Media $media, int|string|null $size = null, ?string $group = null): string
    {
        $variant = match (true) {
            $size === null => null,
            is_string($size) => ($named = $this->sizes->named($size)) !== null && $this->allows($media, $named) ? $named : null,
            default => $this->variantFor($media, $size, $group),
        };

        return $variant === null ? $this->original($media) : $this->cachedUrl($media, $variant, is_int($size) && $group === ImageSizes::PRODUCT);
    }

    /**
     * Giá trị `srcset` theo kích thước đã lưu trong DB — không đọc file; rỗng khi không có bản thu nhỏ. Ảnh giữ tỉ lệ có
     * thêm ảnh gốc; ảnh cắt theo tỉ lệ sản phẩm thì không (gốc khác tỉ lệ làm khung nhảy).
     */
    public function srcset(Media $media, ?string $group = null): string
    {
        $variants = $this->variantsFor($media, $group);
        if ($variants === []) {
            return '';
        }
        $extension = $this->extensionFor($media);
        $sources = array_map(fn (ImageSize $size): string => $this->cachedUrl($media, $size, $group === ImageSizes::PRODUCT, $extension)." {$size->width}w", $variants);
        $original = $this->originalDimensions($media);
        if ($original !== null && ($group !== ImageSizes::PRODUCT || $this->sizes->productRatio() === null)) {
            $sources[] = $this->original($media)." {$original[0]}w";
        }

        return implode(', ', $sources);
    }

    /**
     * @param  list<string>  $presets
     * @return array{url: string, srcset: string, width: int, height: int}|null
     */
    public function resized(Media $media, array $presets): ?array
    {
        if ($media->width === null || $media->height === null) {
            return null;
        }

        $variants = [];
        $extension = null;
        foreach ($presets as $name) {
            $size = $this->sizes->named($name);
            if ($size === null || ! $this->allows($media, $size)) {
                continue;
            }

            $scale = min(1, $size->width / $media->width, ($size->height ?? $media->height) / $media->height);
            $width = $size->crop ? $size->width : max(1, (int) round($media->width * $scale));
            $height = $size->crop && $size->height !== null ? $size->height : max(1, (int) round($media->height * $scale));
            $extension ??= $this->extensionFor($media);
            $variants[$width] = ['url' => $this->cachedUrl($media, $size, false, $extension).'?resized=1', 'width' => $width, 'height' => $height];
        }
        if ($variants === []) {
            return null;
        }

        ksort($variants);
        $largest = $variants[array_key_last($variants)];
        $sources = array_map(fn (array $variant): string => "{$variant['url']} {$variant['width']}w", $variants);

        return [...$largest, 'srcset' => implode(', ', $sources)];
    }

    /**
     * URL "ảnh gốc" dùng chung — mọi nơi cần ảnh không kèm kích thước (vani_media(), MediaUrls::url() không size,
     * MediaData::$url, srcset). Ảnh: bản thu vừa khung `vanishop.media.cache.original` trong cache; video (không xử lý
     * được) → file gốc.
     */
    public function original(Media $media): string
    {
        return $this->hasOriginal($media)
            ? asset('cache/'.self::relativePath($media->checksum, $this->originalKey(), $this->extensionFor($media)))
            : $this->sourceUrl($media);
    }

    /**
     * Rộng × cao của ảnh original() trả về; null khi chưa biết kích thước file gốc.
     *
     * @return array{int, int}|null
     */
    public function originalDimensions(Media $media): ?array
    {
        if ($media->width === null || $media->height === null) {
            return null;
        }
        if (! $this->hasOriginal($media)) {
            return [$media->width, $media->height];
        }
        [$maxWidth, $maxHeight] = $this->originalBox();
        $scale = min(1, $maxWidth / $media->width, $maxHeight / $media->height);

        return [max(1, (int) round($media->width * $scale)), max(1, (int) round($media->height * $scale))];
    }

    /**
     * URL file tải lên thật trên disk. **Chỉ Core** (Admin, chuyển hướng dự phòng khi xử lý ảnh lỗi) — không đưa ra
     * storefront, plugin hay theme; nơi khác dùng original().
     */
    public function sourceUrl(Media $media): string
    {
        return Storage::disk($media->disk)->url($media->path);
    }

    /**
     * Bản cache dùng cho yêu cầu rộng $width (null = dùng ảnh gốc).
     */
    public function variantFor(Media $media, int $width, ?string $group = null): ?ImageSize
    {
        foreach ($this->variantsFor($media, $group) as $variant) {
            if ($variant->width >= $width) {
                return $variant;
            }
        }

        return null;
    }

    /**
     * Kích thước theo bề rộng tạo được cho ảnh này (chỉ thu nhỏ, chỉ định dạng xử lý được), tăng dần.
     *
     * @return list<ImageSize>
     */
    public function variantsFor(Media $media, ?string $group = null): array
    {
        // Đọc thuộc tính model một lần cho mọi kích thước: trang danh sách gọi hàm này vài lần cho mỗi ảnh.
        [$width, $height] = [$media->width, $media->height];
        if ($width === null || $height === null || ! isset(self::SOURCES[$media->mime_type])) {
            return [];
        }

        return array_values(array_filter($this->sizes->responsive($group), fn (ImageSize $size): bool => self::fits($width, $height, $size)));
    }

    /**
     * Ảnh này có bản cache kích thước $size không: định dạng xử lý được và không phải phóng to. Cắt khung: phần ảnh
     * đúng tỉ lệ phải rộng ít nhất bằng bản thu nhỏ; giữ tỉ lệ: ảnh gốc phải rộng hơn (bằng thì dùng luôn ảnh gốc).
     */
    public function allows(Media $media, ImageSize $size): bool
    {
        return $media->width !== null && $media->height !== null && isset(self::SOURCES[$media->mime_type])
            && self::fits($media->width, $media->height, $size);
    }

    private static function fits(int $width, int $height, ImageSize $size): bool
    {
        if ($size->crop && $size->height !== null) {
            return $size->width <= min($width, (int) floor($height * $size->width / $size->height));
        }

        return $size->width < $width || ($size->height !== null && $size->height < $height);
    }

    /**
     * Đuôi file bản cache của ảnh: theo plugin ImageFormat nếu có, không thì giữ định dạng gốc.
     */
    public function extensionFor(Media $media): string
    {
        return $this->format($media)?->extension() ?? self::SOURCES[$media->mime_type] ?? 'jpg';
    }

    /**
     * Tạo (nếu chưa có) bản cache rồi trả đường dẫn tuyệt đối; null nếu kích thước/đuôi file không đúng cấu hình hiện tại
     * cho ảnh này. Lỗi đọc/giải mã ảnh được ném ra để nơi gọi quay về ảnh gốc.
     */
    public function render(Media $media, string $key, string $extension): ?string
    {
        if (str_starts_with($key, 'o')) {
            return $key === $this->originalKey() && $this->hasOriginal($media) && $extension === $this->extensionFor($media)
                ? $this->produce($media, $key, $extension, fn (ImageInterface $image): ImageInterface => $image->scaleDown(...$this->originalBox()))
                : null;
        }

        $focal = null;
        $sizeKey = $key;
        if (str_contains($key, '-')) {
            if (preg_match('/\A(w[0-9]{1,4}h[0-9]{1,4}c)-f([0-9]{1,3})-([0-9]{1,3})-([0-9a-f]{20})\z/', $key, $parts) !== 1
                || ! hash_equals($this->focalSignature($media, "{$parts[1]}-f{$parts[2]}-{$parts[3]}"), $parts[4])) {
                return null;
            }
            $sizeKey = $parts[1];
            $focal = ['x' => (int) $parts[2], 'y' => (int) $parts[3]];
        }
        $size = $this->sizes->find($sizeKey);
        if ($size === null || ! $this->allows($media, $size) || $extension !== $this->extensionFor($media)) {
            return null;
        }

        return $this->produce($media, $key, $extension, fn (ImageInterface $image): ImageInterface => $this->resize($image, $size, $focal));
    }

    /**
     * Tạo file cache `$key` (một lần, có khoá) bằng `$transform` trên ảnh gốc rồi trả đường dẫn tuyệt đối.
     *
     * @param  callable(ImageInterface): ImageInterface  $transform
     */
    private function produce(Media $media, string $key, string $extension, callable $transform): string
    {
        $target = $this->path($media->checksum, $key, $extension);
        if (is_file($target)) {
            return $target;
        }

        File::ensureDirectoryExists(dirname($target));
        $this->withLock($target, function () use ($media, $transform, $target): void {
            clearstatcache(true, $target);
            if (is_file($target)) {
                return;
            }

            $encoded = $transform($this->decode($media))->encode($this->encoder($media));
            $temporary = $target.'.'.bin2hex(random_bytes(4)).'.tmp';
            File::put($temporary, (string) $encoded);
            File::move($temporary, $target);
        });

        return $target;
    }

    /**
     * Tạo trước bản cache của ảnh (vani:media:cache --warm): ảnh gốc đã xử lý, bề rộng chung + kích thước có tên; bản cắt
     * theo tỉ lệ sản phẩm chỉ khi `$product` (ảnh nằm trong gallery màu sản phẩm) — không tạo thừa cho logo, banner, bài viết.
     *
     * @return list<string> khoá kích thước đã có trong cache
     */
    public function warm(Media $media, bool $product = false): array
    {
        $extension = $this->extensionFor($media);
        $keys = $this->hasOriginal($media) ? [$this->originalKey()] : [];
        foreach ([...$this->sizes->responsive(), ...$this->sizes->namedSizes()] as $size) {
            if ($this->allows($media, $size)) {
                $keys[] = $size->key();
            }
        }
        if ($product) {
            foreach ($this->variantsFor($media, ImageSizes::PRODUCT) as $size) {
                $keys[] = $this->derivativeKey($media, $size, true);
            }
        }

        return array_values(array_filter(array_unique($keys), fn (string $key): bool => $this->render($media, $key, $extension) !== null));
    }

    /**
     * Xoá mọi bản thu nhỏ của một ảnh (khi xoá ảnh khỏi thư viện).
     */
    public function forget(Media $media): void
    {
        $checksum = $media->checksum;
        File::delete(glob($this->directory.'/media/'.substr($checksum, 0, 2)."/{$checksum}-[wo]*.*") ?: []);
    }

    /**
     * Xoá toàn bộ cache ảnh; các bản sẽ được tạo lại khi có request (sau khi đổi kích thước/định dạng/chất lượng).
     */
    public function flush(): void
    {
        File::deleteDirectory($this->directory.'/media');
    }

    public function path(string $checksum, string $key, string $extension): string
    {
        return $this->directory.'/'.self::relativePath($checksum, $key, $extension);
    }

    public static function relativePath(string $checksum, string $key, string $extension): string
    {
        return 'media/'.substr($checksum, 0, 2)."/{$checksum}-{$key}.{$extension}";
    }

    /** `$extension`: đuôi file đã tra ({@see self::extensionFor()}) khi dựng nhiều kích thước của cùng ảnh. */
    private function cachedUrl(Media $media, ImageSize $size, bool $product, ?string $extension = null): string
    {
        if ($product && $size->crop) {
            app(PageCacheTags::class)->add('media:'.$media->id);
        }

        return asset('cache/'.self::relativePath($media->checksum, $this->derivativeKey($media, $size, $product), $extension ?? $this->extensionFor($media)));
    }

    private function derivativeKey(Media $media, ImageSize $size, bool $product): string
    {
        $key = $size->key();
        $point = $product && $size->crop ? $media->focalPoint() : null;
        if ($point === null) {
            return $key;
        }

        $key .= "-f{$point['x']}-{$point['y']}";

        return $key.'-'.$this->focalSignature($media, $key);
    }

    private function focalSignature(Media $media, string $key): string
    {
        // Chỉ tạo các bản Core đã phát hành, kể cả khi HTML cache còn trỏ tới điểm cũ.
        return substr(hash_hmac('sha256', "media-focal:{$media->checksum}:{$key}", (string) config('app.key')), 0, 20);
    }

    /** Ảnh có bản gốc đã xử lý không: chỉ định dạng xử lý được (video và định dạng lạ → file gốc). */
    private function hasOriginal(Media $media): bool
    {
        return isset(self::SOURCES[$media->mime_type]);
    }

    /** Khoá tên file của ảnh gốc đã xử lý; đổi khung = đổi URL (không dùng nhầm bản cũ). */
    private function originalKey(): string
    {
        [$width, $height] = $this->originalBox();

        return "o{$width}h{$height}";
    }

    /** @return array{int, int} khung tối đa rộng × cao của ảnh gốc phục vụ ra ngoài */
    private function originalBox(): array
    {
        $box = (array) config('vanishop.media.cache.original', []);
        $clamp = fn (mixed $value): int => max(ImageSize::MIN, min(9999, (int) $value));

        return [$clamp($box['width'] ?? 4160), $clamp($box['height'] ?? 6240)];
    }

    private function decode(Media $media): ImageInterface
    {
        // Disk local: giải mã thẳng từ file (Imagick/GD đọc trực tiếp) — không nạp chuỗi nhị phân vào PHP.
        if (config("filesystems.disks.{$media->disk}.driver") === 'local') {
            $path = Storage::disk($media->disk)->path($media->path);
            if (is_file($path)) {
                return $this->images->decodePath($path);
            }
        }

        return $this->images->decodeBinary((string) Storage::disk($media->disk)->get($media->path));
    }

    /** @param array{x: int, y: int}|null $focal */
    private function resize(ImageInterface $image, ImageSize $size, ?array $focal): ImageInterface
    {
        if ($size->crop && $size->height !== null) {
            if ($focal === null || $image->width() < $size->width || $image->height() < $size->height) {
                return $image->coverDown($size->width, $size->height);
            }
            $width = min($image->width(), (int) floor($image->height() * $size->width / $size->height));
            $height = min($image->height(), (int) floor($image->width() * $size->height / $size->width));
            $left = max(0, min($image->width() - $width, (int) round($image->width() * $focal['x'] / 100 - $width / 2)));
            $top = max(0, min($image->height() - $height, (int) round($image->height() * $focal['y'] / 100 - $height / 2)));

            return $image->crop($width, $height, $left, $top)->resize($size->width, $size->height);
        }

        return $image->scaleDown(width: $size->width, height: $size->height);
    }

    private function format(Media $media): ?ImageFormat
    {
        foreach ($this->extensions->implementations(ImageFormat::TAG, ImageFormat::class) as $format) {
            if ($format->supports($media->mime_type) && in_array($format->extension(), self::EXTENSIONS, true)) {
                return $format;
            }
        }

        return null;
    }

    private function encoder(Media $media): EncoderInterface
    {
        $quality = $this->sizes->quality();

        return $this->format($media)?->encoder($quality) ?? match (self::SOURCES[$media->mime_type]) {
            'png' => new PngEncoder,
            'webp' => new WebpEncoder(quality: $quality),
            default => new JpegEncoder(quality: $quality, progressive: true),
        };
    }

    /**
     * @param  callable(): void  $callback
     */
    private function withLock(string $target, callable $callback): void
    {
        $lockPath = $target.'.lock';
        $handle = @fopen($lockPath, 'c');
        if ($handle === false) {
            $callback();

            return;
        }

        try {
            flock($handle, LOCK_EX);
            $callback();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
            @unlink($lockPath);
        }
    }
}
