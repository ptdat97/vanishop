{{--
    Khung thông báo dùng chung: <x-theme::alert type="warning">…</x-theme::alert>
    type: success | error | warning | info (mặc định) — màu theo lớp `vani-alert-{type}` (cùng màu với thông báo / toast).
    as: thẻ bọc (div mặc định; p, section…). role mặc định: error → alert, success → status, còn lại không có — truyền
    `role` để đổi. Thuộc tính khác (id, hidden, data-*, class bổ sung) vào thẻ bọc.
--}}
@props(['type' => 'info', 'as' => 'div'])
@php
    $type = in_array($type, ['success', 'error', 'warning', 'info'], true) ? $type : 'info';
    $role = ['error' => 'alert', 'success' => 'status'][$type] ?? null;
    $defaults = $role === null || $attributes->has('role') ? [] : ['role' => $role];
@endphp
<{{ $as }} {{ $attributes->merge($defaults)->class(['vani-alert', 'vani-alert-'.$type]) }}>{{ $slot }}</{{ $as }}>
