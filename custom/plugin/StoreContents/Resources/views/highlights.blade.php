{{-- Điểm nổi bật của sản phẩm, dưới tên sản phẩm. --}}
<ul class="mt-3 space-y-1.5 text-sm text-foreground" data-vani-store-contents-highlights>
    @foreach ($highlights as $highlight)
        <li class="flex gap-2.5"><span aria-hidden="true" class="text-gold">✓</span><span>{{ $highlight }}</span></li>
    @endforeach
</ul>
