{{--
    Trạng thái trống (danh sách, giỏ): <x-theme::empty-state :message="__('theme::cart.cart_empty')" :action-url="…" :action-label="…" />
    Slot (nếu có) in dưới thông báo thay cho nút hành động. Lớp khung mặc định `vani-empty-state`; class thêm vào khung.
--}}
@props(['message', 'actionUrl' => null, 'actionLabel' => null])
<div {{ $attributes->class('vani-empty-state') }}>
    <p>{{ $message }}</p>
    @if ($slot->isNotEmpty())
        {{ $slot }}
    @elseif ($actionUrl !== null)
        <x-theme::button variant="outline" :href="$actionUrl" class="mt-5">{{ $actionLabel }}</x-theme::button>
    @endif
</div>
