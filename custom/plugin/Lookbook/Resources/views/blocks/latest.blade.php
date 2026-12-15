@if ($lookbooks !== [])
    <section class="mb-16 md:mb-24" data-block="lookbook_latest">
        <div class="mb-6 flex flex-wrap items-center justify-between gap-x-5 border-b border-border pb-3">
            <h2 class="font-serif text-3xl leading-tight font-normal tracking-[0.015em] md:text-4xl">{{ $title !== '' ? $title : __('vani-lookbook::storefront.lookbook') }}</h2>
            <a href="{{ vani_route('storefront.p.vani-lookbook.index') }}" class="vani-text-link">{{ __('vani-lookbook::storefront.see_all') }}</a>
        </div>
        <div class="grid grid-cols-2 gap-x-4 gap-y-8 md:grid-cols-3 md:gap-x-8">
            @foreach ($lookbooks as $lookbook)
                @include('vani-lookbook::_card', ['lookbook' => $lookbook])
            @endforeach
        </div>
    </section>
@endif
