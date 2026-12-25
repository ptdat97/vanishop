{{-- Một thông báo (theme::partials.notification): $item = {id, type, role, message, dismissible}. --}}
@php($type = $item['type'])
<div id="{{ $item['id'] }}"
     class="vani-notification-item vani-alert vani-alert-{{ in_array($type, ['success', 'error', 'warning'], true) ? $type : 'info' }} mb-3"
     role="{{ $item['role'] }}"
     aria-live="polite"
     data-vani-notification="{{ $type }}">
    <div class="flex items-start gap-3">
        <p>{{ $item['message'] }}</p>
        @if ($item['dismissible'])
            <button type="button"
                    class="ms-auto inline-flex size-11 shrink-0 items-center justify-center rounded-[var(--radius-full)] text-current hover:bg-subtle"
                    data-vani-notification-close
                    aria-label="{{ __('theme::common.close') }}"
                    title="{{ __('theme::common.close') }}"><x-theme::icon name="x" /></button>
        @endif
    </div>
</div>
