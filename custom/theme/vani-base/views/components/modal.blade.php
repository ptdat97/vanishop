{{--
    Modal dùng chung (<dialog class="vani-modal">). Mở bằng nút / link có data-vani-modal-open="<id>"; header.js lo đóng mở.
      <x-theme::modal id="voucher-dialog" :title="__('theme::common.discount_code')" class="vani-voucher-dialog" data-voucher-dialog>
          …nội dung…
      </x-theme::modal>
    Thuộc tính khác (class bổ sung, data-*, data-vani-modal-autoopen…) vào <dialog>; giá trị false thì bỏ.
--}}
@props(['id', 'title'])
<dialog id="{{ $id }}" {{ $attributes->class('vani-modal') }} aria-labelledby="{{ $id }}-title">
    <div class="flex max-h-[85dvh] flex-col">
        <div class="flex items-center justify-between gap-4 border-b border-border px-5 py-4 sm:px-6">
            <h2 id="{{ $id }}-title" class="vani-panel-title">{{ $title }}</h2>
            <button type="button" class="inline-flex size-11 cursor-pointer items-center justify-center rounded-[var(--radius-full)] text-muted transition-colors hover:text-primary"
                data-vani-modal-close
                aria-label="{{ __('theme::common.close') }}"><x-theme::icon name="x" /></button>
        </div>
        {{ $slot }}
    </div>
</dialog>
