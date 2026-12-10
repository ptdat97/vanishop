{{--
    Thành phần thông báo dùng chung cho storefront. Tham số: messages ([{type, message, dismissible}], mặc định []),
    fromFlash (đọc flash `status`/`error`, mặc định true), dismissible (mặc định true), class, pageCache,
    placeholders (ô trống cho flash/lỗi `business` mà JS điền, mặc định true — chỉ thông báo chính của trang),
    templates (list type, vd. ['success', 'error']: `<template data-vani-notification-template="type">` để JS dựng thông
    báo cùng markup, vd. giỏ mini). $notifications do Core dựng sẵn (NotificationComposer): [{id, type, role, message, dismissible}].
--}}
<div class="vani-notification {{ $class ?? '' }}" data-vani-notification-container>
    @if ($notifications !== [])
        @foreach ($notifications as $item)
            @include('theme::partials.notification-item', ['item' => $item])
        @endforeach
    @elseif ($placeholders ?? true)
        {{-- Chỗ trống để JS điền khi trang cache CDN (không có session trong HTML). --}}
        <p role="status" class="mb-3 rounded-[var(--radius-theme)] bg-emerald-50 border border-emerald-200 px-4 py-2 text-sm text-emerald-800 hidden" data-vani-flash="status"></p>
        <p role="alert" class="mb-3 rounded-[var(--radius-theme)] bg-red-50 border border-red-200 px-4 py-2 text-sm text-red-700 hidden" data-vani-error-for="business"></p>
    @endif
    @foreach ($templates ?? [] as $templateType)
        <template data-vani-notification-template="{{ $templateType }}">
            @include('theme::partials.notification-item', ['item' => ['id' => null, 'type' => $templateType, 'role' => $templateType === 'error' ? 'alert' : 'status', 'message' => '', 'dismissible' => $dismissible ?? true]])
        </template>
    @endforeach
</div>