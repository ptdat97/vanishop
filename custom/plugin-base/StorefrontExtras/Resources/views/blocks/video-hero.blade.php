{{-- Video hero: tự phát luôn tắt tiếng; JS tôn trọng "giảm chuyển động" (dừng + hiện nút phát). --}}
<section class="relative mb-16 overflow-hidden rounded-[var(--radius-theme)] bg-primary text-surface md:mb-24" data-block="extras_video_hero">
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
    <button type="button" class="absolute bottom-4 right-4 min-h-11 rounded-[var(--radius-theme)] border border-surface/30 bg-primary/75 px-4 py-2 text-xs tracking-[0.12em] uppercase text-surface" data-extras-video-toggle
            data-label-play="{{ __('vani-storefront-extras::storefront.play_video') }}" data-label-pause="{{ __('vani-storefront-extras::storefront.pause_video') }}">{{ $autoplay ? __('vani-storefront-extras::storefront.pause_video') : __('vani-storefront-extras::storefront.play_video') }}</button>
    @if ($title !== '' || $text !== '' || ($ctaLabel !== '' && $ctaUrl !== ''))
        <div class="absolute inset-0 flex flex-col items-start justify-end gap-3 bg-gradient-to-t from-primary/65 to-transparent p-8">
            @if ($title !== '')<h2 class="vani-editorial-title">{{ $title }}</h2>@endif
            @if ($text !== '')<p class="max-w-xl text-sm">{{ $text }}</p>@endif
            @if ($ctaLabel !== '' && $ctaUrl !== '')<a href="{{ $ctaUrl }}" class="inline-flex min-h-11 items-center rounded-[var(--radius-theme)] bg-surface px-6 py-3 text-xs font-semibold tracking-[0.16em] uppercase text-primary">{{ $ctaLabel }}</a>@endif
        </div>
    @endif
</section>
