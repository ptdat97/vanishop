{{--
    Breadcrumb + JSON-LD BreadcrumbList (§3.16-6). Trang truyền $crumbs = list<{label, url?: string|null, link?: LinkTarget|{type, value}}>;
    Core dựng sẵn $breadcrumb (Storefront\Application\Seo\Breadcrumbs: thêm Trang chủ, phân giải link, mục cuối không link) — partial chỉ hiển thị.
--}}
<nav aria-label="Breadcrumb" class="vani-overline mb-5 text-muted" data-vani-breadcrumb>
    <ol class="flex flex-wrap gap-1.5">
        @foreach ($breadcrumb['items'] as $crumb)
            <li @if ($crumb['current']) aria-current="page" class="text-foreground" @endif>
                @unless ($loop->first)<span aria-hidden="true" class="me-1">/</span>@endunless
                @if ($crumb['url'])<a href="{{ $crumb['url'] }}" class="underline-offset-4 hover:text-primary hover:underline hover:decoration-gold">{{ $crumb['label'] }}</a>@else{{ $crumb['label'] }}@endif
            </li>
        @endforeach
    </ol>
</nav>
<script type="application/ld+json">{!! $breadcrumb['json_ld'] !!}</script>
