{{--
    Drawer dùng chung (<dialog class="vani-drawer">). Mở bằng nút / link có data-vani-drawer-open="<id>".
      <x-theme::drawer id="vani-listing-filters" :title="__('theme::catalog.filters')" :close-attributes="['data-x' => true]">
          …nội dung…
      </x-theme::drawer>
    header = false: nội dung tự dựng thanh tiêu đề (phải có phần tử id="<id>-title" và nút data-vani-drawer-close).
    close-attributes: thuộc tính thêm cho nút đóng. Thuộc tính khác (class bổ sung, data-*) vào <dialog>.
--}}
@props(['id', 'title' => null, 'header' => true, 'closeAttributes' => []])
<dialog id="{{ $id }}" {{ $attributes->class('vani-drawer') }} aria-labelledby="{{ $id }}-title">
    <div class="flex h-full flex-col">
        @if ($header)
            <div class="flex items-center justify-between gap-4 border-b border-border px-5 py-4 sm:px-6">
                <h2 id="{{ $id }}-title" class="vani-panel-title">{{ $title }}</h2>
                <button type="button" class="inline-flex size-11 items-center justify-center rounded-[var(--radius-full)] text-muted transition-colors hover:text-primary"
                    data-vani-drawer-close {{ new \Illuminate\View\ComponentAttributeBag($closeAttributes) }}
                    aria-label="{{ __('theme::common.close') }}"><x-theme::icon name="x" /></button>
            </div>
        @endif
        {{ $slot }}
    </div>
</dialog>
