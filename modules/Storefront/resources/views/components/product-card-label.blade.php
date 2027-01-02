@props(['text', 'accentColor' => null])

<span {{ $attributes->class([
    'inline-block max-w-full text-pretty wrap-anywhere rounded-[var(--radius-theme)] px-1.5 py-0.5 text-[11px] leading-snug font-medium tracking-[0.04em] sm:px-2 sm:tracking-[0.08em] uppercase',
    'bg-surface text-foreground' => ! $attributes->has('class'),
]) }} @if (is_string($accentColor) && preg_match('/\A#[0-9a-f]{6}\z/i', $accentColor)) style="background-color: {{ $accentColor }}" @endif>
    {{ $text }}
</span>
