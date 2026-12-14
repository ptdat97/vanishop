{{--
    Tiêu đề trang (h1) dùng chung: <x-theme::page-title :title="__('theme::account.profile')" />
    Slot mặc định: dòng phụ dưới tiêu đề (mô tả, mã đơn…). Slot `actions`: nút / link cùng hàng bên phải tiêu đề.
    Trang có kiểu tiêu đề riêng (trang chủ, danh mục, sản phẩm, giỏ, lỗi) không dùng component này.
--}}
@props(['title'])
<div {{ $attributes->class('mb-8 md:mb-12') }}>
    @isset($actions)
        <div class="flex flex-wrap items-baseline justify-between gap-4">
            <h1 class="vani-page-title">{{ $title }}</h1>
            {{ $actions }}
        </div>
    @else
        <h1 class="vani-page-title">{{ $title }}</h1>
    @endisset
    @if ($slot->isNotEmpty())
        <div class="vani-page-subtitle">{{ $slot }}</div>
    @endif
</div>
