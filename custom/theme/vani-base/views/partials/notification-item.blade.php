{{-- Một thông báo (theme::partials.notification): $item = {id|null, type, role, message, dismissible}. --}}
@php($type = $item['type'])
<div @if ($item['id'] !== null) id="{{ $item['id'] }}" @endif
     class="vani-notification-item vani-alert vani-alert-{{ in_array($type, ['success', 'error', 'warning'], true) ? $type : 'info' }} mb-3"
     role="{{ $item['role'] }}"
     aria-live="polite"
     data-vani-notification="{{ $type }}">
    <div class="flex items-start gap-3">
        <p>{{ $item['message'] }}</p>
        @if ($item['dismissible'])
            <button type="button"
                    class="mt-0.5 shrink-0 inline-flex items-center rounded text-current hover:bg-current hover:text-white opacity-70 hover:opacity-100"
                    data-vani-notification-close
                    aria-label="{{ __('theme::common.close') }}"
                    title="{{ __('theme::common.close') }}">×</button>
        @endif
    </div>
</div>
