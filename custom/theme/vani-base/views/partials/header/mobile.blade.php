@use('Modules\Shared\Support\LocalizedUrls')
{{--
    Header điện thoại (< md): nút menu trái, logo giữa, giỏ phải. Tìm kiếm, tài khoản nằm trong menu di động (ô tìm kiếm +
    thanh điều hướng dưới). Nút menu cần JS (mở <dialog>): chưa có JS thì ẩn, cột trái để trống cho logo vẫn ở giữa.
--}}
<div class="mx-auto grid container grid-cols-[1fr_auto_1fr] items-center gap-x-2 px-4 py-2 md:hidden" data-vani-header="mobile">
    <button type="button" class="vani-header-action hidden justify-self-start"
        data-vani-mobile-menu-open data-vani-drawer-open="vani-mobile-menu" aria-label="{{ __('theme::common.categories') }}" aria-haspopup="dialog" aria-controls="vani-mobile-menu">
        <span class="sr-only">{{ __('theme::common.categories') }}</span>
        <i data-lucide="menu" class="size-5" aria-hidden="true"></i>
    </button>
    <a href="{{ LocalizedUrls::route('storefront.home') }}" class="col-start-2 min-w-0 truncate text-center text-lg font-semibold tracking-[-0.035em] text-primary">{{ config('app.name') }}</a>
    <div class="col-start-3 justify-self-end">
        @include('theme::partials.header.cart')
    </div>
</div>
