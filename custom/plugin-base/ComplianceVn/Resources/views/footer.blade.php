{{-- Thông tin chủ quản website, nối liền dưới chân trang nền tối của theme. Nhập ở Admin → Plugin → Tuân thủ pháp luật Việt Nam. --}}
<div class="vani-site-footer bg-background text-muted">
    <div class="container">
        <section class="flex flex-col gap-3 border-t border-border py-5 text-xs leading-5 md:flex-row md:items-center md:justify-between md:gap-8" aria-label="{{ __('vani-compliance-vn::storefront.legal_information') }}" data-vani-footer-legal>
            <div class="min-w-0 space-y-1 wrap-anywhere">
                @if ($owner['name'])
                    <p class="text-sm font-semibold text-primary">{{ $owner['name'] }}</p>
                @endif
                @if ($owner['address'])
                    <p>{{ __('vani-compliance-vn::storefront.company_address', ['address' => $owner['address']]) }}</p>
                @endif
                @if ($owner['registration'])
                    {{-- Có ngày cấp hoặc nơi cấp = giấy chứng nhận của doanh nghiệp; không có = mã số thuế của hộ, cá nhân kinh doanh. --}}
                    <p>{{ $owner['registered_on'] || $owner['registered_by'] ? __('vani-compliance-vn::storefront.registration_certificate', ['number' => $owner['registration']]) : __('vani-compliance-vn::storefront.tax_code', ['number' => $owner['registration']]) }}@if ($owner['registered_on']), {{ __('vani-compliance-vn::storefront.registered_on', ['date' => $owner['registered_on']]) }}@endif@if ($owner['registered_by']), {{ __('vani-compliance-vn::storefront.registered_by', ['place' => $owner['registered_by']]) }}@endif</p>
                @endif
                @if ($owner['representative'])
                    <p>{{ __('vani-compliance-vn::storefront.legal_representative', ['name' => $owner['representative']]) }}</p>
                @endif
            </div>
            @if ($owner['moit_badge'])
                <a href="{{ $owner['moit_url'] }}" target="_blank" rel="noopener" class="inline-flex min-h-11 w-fit shrink-0 items-center" data-vani-moit-badge><img src="{{ $owner['moit_badge'] }}" alt="{{ __('vani-compliance-vn::storefront.moit_confirmed') }}" loading="lazy" class="h-12 w-auto max-w-44 object-contain"></a>
            @elseif ($owner['moit_url'])
                <a href="{{ $owner['moit_url'] }}" target="_blank" rel="noopener" class="inline-flex min-h-11 w-fit shrink-0 items-center gap-2 rounded-[var(--radius-theme)] border border-border px-3.5 text-primary"><x-theme::icon name="check" class="size-4 shrink-0" />{{ __('vani-compliance-vn::storefront.moit_confirmed') }}</a>
            @endif
        </section>
    </div>
</div>
