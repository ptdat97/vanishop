{{--
    Bộ tăng / giảm số lượng (lớp `vani-quantity*`): nút −, ô nhập, nút + trong một khung liền.
      <x-theme::quantity id="quantity" name="quantity" :min="1" :max="10" :value="1" />
    id, max bắt buộc (nút trỏ tới ô bằng aria-controls); label: nhãn ẩn cho trình đọc màn hình, bỏ trống khi trang đã có <label>.
    step: thuộc tính gắn vào nút — `data-quantity-step` (mặc định, app.js đổi giá trị ô) hoặc `data-cart-step` (trang giỏ,
    cart.js gửi lên máy chủ). Nút − dừng ở 1 dù min = 0 (xoá dòng có nút riêng). Thuộc tính khác đi vào ô nhập.
--}}
@props(['id', 'value' => 1, 'min' => 1, 'max', 'label' => null, 'step' => 'data-quantity-step'])
<div class="vani-quantity">
    <button id="{{ $id }}-less" type="button" data-js-only {{ $step }}="-1" aria-controls="{{ $id }}" @if ($value <= max(1, $min)) aria-disabled="true" @endif aria-label="{{ __('theme::cart.decrease_quantity') }}" class="vani-quantity-button">−</button>
    @if ($label !== null)
        <label for="{{ $id }}" class="sr-only">{{ $label }}</label>
    @endif
    <input id="{{ $id }}" {{ $attributes->only('name') }} type="number" min="{{ $min }}" max="{{ $max }}" value="{{ $value }}" inputmode="numeric" {{ $attributes->except('name')->class('vani-quantity-input') }}>
    <button id="{{ $id }}-more" type="button" data-js-only {{ $step }}="1" aria-controls="{{ $id }}" @if ($value >= $max) aria-disabled="true" @endif aria-label="{{ __('theme::cart.increase_quantity') }}" class="vani-quantity-button">+</button>
</div>
