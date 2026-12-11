{{--
    Trạng thái lỗi của trang lỗi (404/403/419/429/500/503…):
      <x-theme::error-state :code="404" :title="…" :message="…">
          <x-slot:icon><svg …/></x-slot:icon>
          <x-theme::button variant="primary" :href="…">Về trang chủ</x-theme::button>
      </x-theme::error-state>
    Slot mặc định: các nút hành động.
--}}
@props(['code', 'title', 'message'])
<section {{ $attributes->class('flex flex-col items-center px-4 py-12 text-center sm:py-16') }}>
    @isset($icon)
        <div class="text-accent [&>svg]:size-16" aria-hidden="true">{{ $icon }}</div>
    @endisset
    <p class="vani-overline mt-6 text-accent">{{ __('theme::errors.code', ['code' => $code]) }}</p>
    <h1 class="mt-2 text-3xl font-normal tracking-tight text-primary sm:text-4xl">{{ $title }}</h1>
    <p class="mt-4 max-w-md text-slate-500">{{ $message }}</p>
    <div class="mt-8 flex flex-wrap items-center justify-center gap-3">
        {{ $slot }}
    </div>
</section>
