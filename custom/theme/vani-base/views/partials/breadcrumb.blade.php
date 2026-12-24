{{--
    Breadcrumb + JSON-LD BreadcrumbList (§3.16-6). Trang truyền $crumbs = list<{label, url?: string|null, link?: LinkTarget|{type, value}}>;
    Core dựng sẵn $breadcrumb (Storefront\Application\Seo\Breadcrumbs: thêm Trang chủ, phân giải link, mục cuối không link) — partial chỉ hiển thị.
--}}
<nav aria-label="{{ __('theme::layout.breadcrumb') }}" class="vani-overline mb-3 text-muted md:mb-5" data-vani-breadcrumb>
    {{-- Điện thoại: một dòng, tên dài rút gọn bằng dấu ba chấm để ảnh và giá lên cao hơn. --}}
    <ol class="flex gap-1.5 md:flex-wrap">
        @foreach ($breadcrumb['items'] as $crumb)
            <li @if ($crumb['current']) aria-current="page" @endif @class(['truncate py-1.5 md:overflow-visible md:whitespace-normal', 'min-w-0 text-foreground' => $crumb['current'], 'max-w-[40vw] shrink-0 md:max-w-none md:shrink' => ! $crumb['current']])>
                @unless ($loop->first)<span aria-hidden="true" class="me-1">/</span>@endunless
                @if ($crumb['url'])<a href="{{ $crumb['url'] }}" class="py-1.5 hover:text-primary"><span class="vani-hover-underline">{{ $crumb['label'] }}</span></a>@else{{ $crumb['label'] }}@endif
            </li>
        @endforeach
    </ol>
</nav>
<script type="application/ld+json">{!! $breadcrumb['json_ld'] !!}</script>
