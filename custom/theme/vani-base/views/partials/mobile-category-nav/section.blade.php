{{-- Nhóm danh mục: tiêu đề (bấm được khi mục có link) + lưới ảnh, hoặc danh sách chữ khi cả nhóm không có ảnh. --}}
<template data-cnav-template="section">
    <section class="mt-5 first:mt-0">
        <h3 class="mb-1 text-base font-medium text-primary" data-cnav-section-title>
            <a class="flex min-h-11 items-center justify-between gap-3 [&:not([href])>svg]:hidden" data-cnav-link><span data-cnav-name></span>@include('theme::partials.mobile-category-nav.arrow')</a>
        </h3>
        {{-- Nhóm 1–2 mục: hai ô lớn. --}}
        <ul class="grid grid-cols-3 gap-x-2.5 gap-y-4 data-few:grid-cols-2 sm:grid-cols-4" data-cnav-grid></ul>
        <ul class="grid grid-cols-2 gap-x-4" data-cnav-list hidden></ul>
    </section>
</template>
