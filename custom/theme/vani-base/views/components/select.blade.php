{{--
    Ô chọn dùng chung; slot nhận <option> hoặc <optgroup>. Dùng bare để tự định kiểu bố cục của trường.
--}}
@props(['bare' => false])
@aware(['for' => null, 'error' => null, 'hint' => null, 'variant' => 'default'])
@php
    // Lỗi của trường → aria-invalid; gợi ý / lỗi → aria-describedby ("{id}-hint", "{id}-error" do <x-theme::field> in ra).
    $controlId = $for ?? $attributes->get('id');
    $errorKeys = (array) ($error ?? $controlId ?? str_replace(['[]', '[', ']'], ['', '.', ''], (string) $attributes->get('name')));
    $invalid = collect($errorKeys)->contains(fn (?string $key): bool => $key !== null && $key !== '' && isset($errors) && $errors->has($key));
    $describedBy = implode(' ', array_filter([$hint && $controlId ? $controlId.'-hint' : null, $invalid && $controlId ? $controlId.'-error' : null]));
    $controlAttributes = array_filter(['aria-invalid' => $invalid ? 'true' : null, 'aria-describedby' => $describedBy ?: null]);
    $controlClass = $variant === 'checkout' ? 'vani-checkout-input mt-2' : 'vani-input mt-1';
@endphp
<select {{ $attributes->merge($controlAttributes)->class(['vani-select', $controlClass => ! $bare]) }}>{{ $slot }}</select>
