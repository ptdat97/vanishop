<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Contracts\Data\VariantOptionsText;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Inventory\Contracts\AvailabilityReader;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Payment\Contracts\RefundAccounts;
use Modules\Returns\Contracts\Returns;
use Modules\Shared\Support\StoreClock;

/**
 * Dữ liệu form đổi/trả trên storefront native (order §7, §7.1): dòng còn trả được + lựa chọn đổi size/màu CÙNG MẪU
 * (variant đang bán, kèm còn hàng hay không); đơn quốc tế không có lựa chọn đổi (ADR-061 §8). Đổi sang mẫu khác qua CSKH (Admin), không có trên form khách.
 */
final class ReturnFormPresenter
{
    public function __construct(
        private readonly VariantDirectory $variants,
        private readonly CatalogReader $catalog,
        private readonly AvailabilityReader $availability,
        private readonly Returns $returns,
        private readonly OrderReader $orders,
        private readonly RefundAccounts $refundAccounts,
    ) {}

    /**
     * @param  array<string, mixed>  $order  OrderPresenter::present()
     * @return array{lines: list<array<string, mixed>>, exchangeable: bool, reasons: array<string, string>, deadline: ?string, deadline_label: ?string, refund_account_needed: bool}|null null = không còn gì trả được hoặc đã quá hạn
     */
    public function present(array $order): ?array
    {
        $returnable = array_filter((array) ($order['returnable']['lines'] ?? []), fn (int $quantity): bool => $quantity > 0);
        $deadline = $order['returnable']['deadline'] ?? null;
        // Quá hạn thì gửi lên cũng bị từ chối: không mời khách điền form. Nhân viên vẫn tạo yêu cầu hộ được ở Admin.
        if ($returnable === [] || ($deadline !== null && Carbon::parse($deadline)->isPast())) {
            return null;
        }

        $orderLines = collect((array) $order['lines'])->keyBy('id');
        $lineIds = array_values(array_filter(array_keys($returnable), fn (int $id): bool => $orderLines->has($id)));
        $ownVariants = $this->variants->find(array_values(array_unique(array_map(fn (int $id): int => (int) $orderLines[$id]['variant_id'], $lineIds))));

        $orderId = $this->orders->findByPublicId((string) $order['id'])?->id;
        $siblingsByProduct = [];
        foreach ($orderId !== null && $this->returns->exchangeable($orderId) ? $ownVariants : [] as $variant) {
            $siblingsByProduct[$variant->productCode] ??= array_map(fn (mixed $sibling): int => $sibling->id, $this->variants->ofProductCode($variant->productCode));
        }
        $candidateIds = array_values(array_unique(array_merge(...array_values($siblingsByProduct ?: [[]]))));
        $sellable = $candidateIds === [] ? [] : $this->catalog->sellableVariants($candidateIds, app()->getLocale(), now()->getTimestamp());
        $stock = $sellable === [] ? [] : $this->availability->forVariants(array_keys($sellable));

        $lines = [];
        foreach ($lineIds as $lineId) {
            $line = $orderLines[$lineId];
            $own = $ownVariants[(int) $line['variant_id']] ?? null;
            $options = [];
            foreach ($own === null ? [] : $siblingsByProduct[$own->productCode] ?? [] as $variantId) {
                $variant = $sellable[$variantId] ?? null;
                if ($variant !== null) {
                    $options[] = [
                        'variant_id' => $variantId,
                        'label' => VariantOptionsText::label($variant->options).($variantId === $own->id ? __('storefront::texts.return_form_presenter.unchanged') : ''),
                        'available' => ($stock[$variantId] ?? 0) > 0,
                    ];
                }
            }
            $lines[] = [
                'id' => $lineId, 'name' => $line['name'], 'variant' => (string) $line['variant_label'],
                'image_url' => $line['image_url'], 'returnable' => $returnable[$lineId], 'exchange_options' => $options,
            ];
        }

        // Danh mục lý do do Admin quản lý (§3.13-1), theo ngôn ngữ trang.
        $reasons = array_column($this->returns->reasons(App::getLocale()), 'label', 'code');

        // `deadline_label`: ngày theo giờ cửa hàng, theme in thẳng.
        return ['lines' => $lines, 'exchangeable' => array_filter(array_column($lines, 'exchange_options')) !== [], 'reasons' => $reasons, 'deadline' => $deadline, 'deadline_label' => StoreClock::format($deadline, 'date'),
            'refund_account_needed' => $orderId !== null && $this->refundAccounts->neededFor($orderId)];
    }

    /**
     * Cùng dữ liệu cho Storefront API (0.5.165, G37): `GET /orders/{order}/returns/form`. Lý do là danh sách
     * `{code, label}` (giữ thứ tự Admin), hạn đổi trả ISO-8601 (client tự định dạng).
     *
     * @param  array<string, mixed>  $order  OrderPresenter::detail()
     * @return array{lines: list<array<string, mixed>>, reasons: list<array{code: string, label: string}>, deadline: ?string, refund_account_needed: bool}|null
     */
    public function forApi(array $order): ?array
    {
        $form = $this->present($order);
        if ($form === null) {
            return null;
        }

        return [
            'lines' => $form['lines'],
            'reasons' => array_map(fn (string|int $code, string $label): array => ['code' => (string) $code, 'label' => $label], array_keys($form['reasons']), $form['reasons']),
            'deadline' => $form['deadline'],
            'refund_account_needed' => $form['refund_account_needed'],
        ];
    }
}
