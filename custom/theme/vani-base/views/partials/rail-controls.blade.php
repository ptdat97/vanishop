{{-- Thanh tiến độ và nút trước/sau của dải trượt (`.vani-rail` > `.vani-rail-track`); rail.js hiện khi nội dung dài hơn khung. --}}
<div class="vani-rail-controls" data-rail-controls hidden>
    <span class="vani-rail-progress" aria-hidden="true"><span data-rail-progress></span></span>
    <button type="button" class="vani-rail-button" data-rail-previous aria-label="{{ __('theme::js.carousel_prev') }}"><x-theme::chevron-icon direction="left" /></button>
    <button type="button" class="vani-rail-button" data-rail-next aria-label="{{ __('theme::js.carousel_next') }}"><x-theme::chevron-icon direction="right" /></button>
</div>
