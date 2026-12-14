{{--
    Khung trang tài khoản: menu tài khoản (theme::partials.account-menu) bên trái từ `md`, nội dung bên phải.
      <x-theme::account-layout narrow> … </x-theme::account-layout>
    narrow: giới hạn bề rộng nội dung cho trang form (max-w-lg). Thuộc tính khác vào <section> nội dung.
    Plugin có trang tài khoản dùng component này để cùng bố cục.
--}}
@props(['narrow' => false])
<div class="grid gap-8 md:grid-cols-[minmax(0,13rem)_minmax(0,1fr)] lg:gap-14">
    @include('theme::partials.account-menu')
    <section {{ $attributes->class(['min-w-0', 'max-w-lg' => $narrow]) }}>
        {{ $slot }}
    </section>
</div>
