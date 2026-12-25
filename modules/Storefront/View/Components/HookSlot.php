<?php

declare(strict_types=1);

namespace Modules\Storefront\View\Components;

use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;
use Illuminate\View\Component;
use Modules\Extension\Facades\Hook;
use Modules\Storefront\Contracts\Data\SlotView;
use Modules\Storefront\View\IsolatedRender;
use Throwable;

/**
 * `<x-vani::hook-slot name="vani.storefront.pdp.after_price" :args="[$product]" />` — render các phần tử plugin
 * trả cho slot theo priority (ADR-025). Chỉ nối thêm; phần tử lỗi (listener hoặc lúc render) bị bỏ, ghi log.
 * Phần tử hợp lệ: SlotView, Htmlable (vd. view()), hoặc null (không có gì để hiện). Chuỗi thô bị bỏ để không chèn HTML chưa escape.
 * Thứ tự theo priority của listener.
 *
 * Nội dung mặc định (0.5.86): nội dung giữa thẻ mở/đóng chỉ hiện khi slot không có gì, vd. phần đầu trang của theme mà
 * plugin thay bằng nội dung riêng:
 *
 *     <x-vani::hook-slot name="vani.storefront.plp.header" :args="[$context]">@include('theme::partials.listing-header')</x-vani::hook-slot>
 */
final class HookSlot extends Component
{
    /**
     * @param  list<mixed>  $args
     */
    public function __construct(
        public string $name,
        public array $args = [],
        public bool $wrap = true,
    ) {}

    public function render(): Htmlable
    {
        return $this->renderSlot(null);
    }

    public function resolveView(): Closure
    {
        return fn (array $data = []): Htmlable => $this->renderSlot(($data['slot'] ?? null) instanceof Htmlable ? $data['slot'] : null);
    }

    private function renderSlot(?Htmlable $fallback): Htmlable
    {
        $html = '';
        foreach (Hook::slot($this->name, ...$this->args) as $item) {
            try {
                $html .= app(IsolatedRender::class)->run(fn (): string => match (true) {
                    $item === null => '',
                    $item instanceof SlotView => view($item->view, $item->data)->render(),
                    $item instanceof Htmlable => $item->toHtml(),
                    default => throw new \UnexpectedValueException('Phần tử slot phải là SlotView hoặc Htmlable, nhận '.get_debug_type($item).'.'),
                });
            } catch (Throwable $exception) {
                Log::error('Render phần tử slot storefront lỗi, bỏ qua.', ['hook' => $this->name, 'exception' => $exception]);
            }
        }

        if ($html === '') {
            return new HtmlString($fallback === null ? '' : $fallback->toHtml());
        }

        // Blade luôn gán attributes (withAttributes) trước khi render component.
        $attributes = $this->attributes->merge(['class' => 'vani-slot', 'data-slot' => $this->name]);

        return new HtmlString($this->wrap ? '<div '.$attributes.'>'.$html.'</div>' : $html);
    }
}
