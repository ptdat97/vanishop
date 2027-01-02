{{--
    Nhãn trên ảnh sản phẩm, luôn một dòng: thiếu chỗ thì rút gọn `text` bằng dấu ba chấm.
    suffix: phần ngắn nối sau dấu "·" và luôn hiện đủ (vd. số suất còn lại).
    Điện thoại viết chữ thường cho vừa thẻ hai cột; từ 640px viết hoa.
--}}
@props(['text', 'suffix' => null, 'accentColor' => null])

<span {{ $attributes->class([
    'inline-flex max-w-full min-w-0 items-baseline rounded-[var(--radius-theme)] px-1.5 py-0.5 text-[11px] leading-snug font-semibold whitespace-nowrap sm:px-2 sm:tracking-[0.08em] sm:uppercase',
    'bg-surface text-foreground' => ! $attributes->has('class'),
]) }} @if (is_string($accentColor) && preg_match('/\A#[0-9a-f]{6}\z/i', $accentColor)) style="background-color: {{ $accentColor }}" @endif>
    <span class="truncate">{{ $text }}</span>
    @if (filled($suffix))
        <span class="shrink-0 whitespace-pre" data-vani-label-suffix> · {{ $suffix }}</span>
    @endif
</span>
