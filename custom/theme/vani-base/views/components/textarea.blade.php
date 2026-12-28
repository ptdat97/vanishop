{{--
    Ô văn bản nhiều dòng dùng chung — như <x-theme::input>; slot là giá trị (đã escape bằng {{ }} ở nơi gọi).
--}}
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
<textarea {{ $attributes->merge($controlAttributes)->class($controlClass) }}>{{ $slot }}</textarea>
