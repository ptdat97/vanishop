{{-- Video hero: tự phát luôn tắt tiếng; JS tôn trọng "giảm chuyển động" (dừng + hiện nút phát). --}}
<section class="relative mb-10 overflow-hidden rounded-[var(--radius-theme)] bg-slate-900 text-white" data-block="extras_video_hero">
    <video class="aspect-4/5 h-auto w-full object-cover md:aspect-video" playsinline muted preload="none" data-extras-video
           @if ($poster !== '' && ! ($responsive_image['mobile'] ?? null)) poster="{{ $poster }}" @endif @if ($autoplay) autoplay @endif @if ($loop) loop @endif>
        @if ($videoMobile)<source src="{{ $videoMobile['src'] }}" media="(max-width: 767px)" type="{{ $videoMobile['type'] }}">@endif
        <source src="{{ $video['src'] }}" type="{{ $video['type'] }}">
    </video>
    @if ($responsive_image['mobile'] ?? null)
        <div class="pointer-events-none absolute inset-0" data-extras-video-poster aria-hidden="true">
            @include('theme::partials.image', [
                'src' => $poster, 'srcset' => $responsive_image['desktop']['srcset'],
                'width' => $responsive_image['desktop']['width'], 'height' => $responsive_image['desktop']['height'],
                'mobileSource' => $responsive_image['mobile'], 'loading' => 'lazy', 'class' => 'h-full w-full object-cover',
                'layout' => [1152, 1, 1],
            ])
        </div>
    @endif
    <button type="button" class="absolute bottom-4 right-4 rounded-full bg-black/60 px-4 py-2 text-sm" data-extras-video-toggle
            data-label-play="{{ __('vani-storefront-extras::storefront.play_video') }}" data-label-pause="{{ __('vani-storefront-extras::storefront.pause_video') }}">{{ $autoplay ? __('vani-storefront-extras::storefront.pause_video') : __('vani-storefront-extras::storefront.play_video') }}</button>
    @if ($title !== '' || $text !== '' || ($ctaLabel !== '' && $ctaUrl !== ''))
        <div class="absolute inset-0 flex flex-col items-start justify-end gap-3 bg-gradient-to-t from-black/60 to-transparent p-8">
            @if ($title !== '')<h2 class="text-3xl font-semibold">{{ $title }}</h2>@endif
            @if ($text !== '')<p class="max-w-xl">{{ $text }}</p>@endif
            @if ($ctaLabel !== '' && $ctaUrl !== '')<a href="{{ $ctaUrl }}" class="rounded-[var(--radius-theme)] bg-white px-6 py-3 font-medium text-slate-900">{{ $ctaLabel }}</a>@endif
        </div>
    @endif
</section>
