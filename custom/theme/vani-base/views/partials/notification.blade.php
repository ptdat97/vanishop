{{--
    Thành phần thông báo dùng chung cho storefront. Tham số: messages ([{type, message, dismissible}], mặc định []),
    fromFlash (đọc flash `status`/`error` và lỗi `business`, mặc định true), dismissible (mặc định true), class, pageCache,
    toast (mặc định false — thông báo chính của trang: trình duyệt bật JS thì hiện bằng toast, tắt JS thì đọc trong trang).
    $notifications do Core dựng sẵn (NotificationComposer): [{id, type, role, message, dismissible}].
--}}
<div class="vani-notification {{ $class ?? '' }}" data-vani-notification-container @if ($toast ?? false) data-vani-notification-toast @endif>
    @foreach ($notifications as $item)
        @include('theme::partials.notification-item', ['item' => $item])
    @endforeach
</div>
