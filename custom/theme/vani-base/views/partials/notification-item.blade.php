{{-- Một thông báo (theme::partials.notification): $item = {id|null, type, role, message, dismissible}. --}}
@php($type = $item['type'])
<div @if ($item['id'] !== null) id="{{ $item['id'] }}" @endif
     class="vani-notification-item mb-3 rounded-[var(--radius-theme)] border p-3 text-sm leading-relaxed
            @if ($type === 'success') bg-emerald-50 border-emerald-200 text-emerald-800
            @elseif ($type === 'error') bg-red-50 border-red-200 text-red-700
            @elseif ($type === 'warning') bg-amber-50 border-amber-200 text-amber-800
            @else bg-blue-50 border-blue-200 text-blue-800 @endif"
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
