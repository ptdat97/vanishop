{{-- Nút chép một giá trị: $value, $label (tên giá trị, cho trình đọc màn hình). JS ở js/app.js (`data-copy`). --}}
<button type="button" class="vani-text-link -my-3 min-h-11 shrink-0 px-2 text-xs" aria-label="{{ __('theme::order.copy_value', ['label' => $label]) }}" data-copy="{{ $value }}" data-copied="{{ __('theme::order.copied') }}">{{ __('theme::order.copy') }}</button>
