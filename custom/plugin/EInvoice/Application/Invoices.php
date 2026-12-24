<?php

declare(strict_types=1);

namespace Plugin\EInvoice\Application;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Extension\Contracts\Extensions;
use Modules\Ordering\Contracts\Data\OrderData;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Contracts\OrderReader;
use Plugin\EInvoice\Contracts\Data\InvoiceDraft;
use Plugin\EInvoice\Contracts\Data\InvoiceParty;
use Plugin\EInvoice\Contracts\Data\IssuedInvoice;
use Plugin\EInvoice\Contracts\EInvoiceProvider;
use Plugin\EInvoice\Contracts\EInvoiceRejected;
use Plugin\EInvoice\Domain\InvoiceStatus;
use Plugin\EInvoice\Jobs\ProcessInvoice;
use Plugin\EInvoice\Persistence\Invoice;
use Plugin\EInvoice\Persistence\InvoiceEvent;
use Throwable;

/**
 * Vòng đời hoá đơn (spec einvoice §4): yêu cầu → hàng đợi phát hành qua nhà cung cấp (thử lại có giãn cách khi lỗi tạm)
 * → đã phát hành; điều chỉnh khi trả hàng, huỷ/thay thế do nhân viên. Nhà cung cấp không tự động (`manual`) → chờ nhân
 * viên nhập số hoá đơn đã xuất ở phần mềm khác.
 */
final readonly class Invoices
{
    /** Phút chờ trước lần thử lại thứ n (lỗi tạm); hết danh sách → failed, chờ nhân viên. */
    public const array BACKOFF_MINUTES = [1, 5, 30, 120, 480];

    /**
     * "Đang phát hành" lâu hơn số phút này (job timeout 60 giây) → tiến trình đã bị ngắt giữa chừng: gửi lại, nhà cung cấp
     * idempotent theo `reference`.
     */
    public const int STALE_ISSUING_MINUTES = 15;

    public function __construct(
        private OrderReader $orders,
        private InvoiceDrafts $drafts,
        private EInvoiceSettings $settings,
        private Extensions $extensions,
    ) {}

    /**
     * Lập hoá đơn gốc cho đơn (idempotent: đã có thì trả hoá đơn đó). null = khách lẻ không cần hoá đơn (cài đặt
     * `consumer_invoices` tắt) hoặc đơn không dùng tiền tệ của cửa hàng, và `$force` = false.
     */
    public function requestFor(int $orderId, string $actor = 'system', bool $force = false): ?Invoice
    {
        $existing = $this->original($orderId);
        if ($existing !== null) {
            return $existing;
        }
        $order = $this->orders->find($orderId);
        if ($order === null || $order->status->value === 'cancelled') {
            return null;
        }
        if (! $force && ! self::issuesAutomatically($order)) {
            return null;
        }
        $buyer = BuyerDetails::fromOrder($order);
        if (! $buyer->company && ! $force && ! $this->settings->consumerInvoices()) {
            return null;
        }
        $invoice = $this->create($order, InvoiceDraft::ORIGINAL, $buyer, "VANI-{$order->number}");
        $this->log($invoice, 'requested', null, $actor);
        $this->dispatch($invoice);

        return $invoice;
    }

    /** Đơn dùng tiền tệ khác của cửa hàng (ADR-061): nhân viên quyết định có lập hoá đơn không. */
    public static function issuesAutomatically(OrderData $order): bool
    {
        return $order->currencyCode === config('vanishop.currency');
    }

    /**
     * Trả hàng đã giải quyết → hoá đơn điều chỉnh giảm cho hoá đơn gốc (nếu đơn có hoá đơn).
     *
     * @param  list<array{order_line_id: int, quantity: int, refund_amount: int}>  $lines
     */
    public function adjustForReturn(int $orderId, int $returnId, array $lines): ?Invoice
    {
        $original = $this->original($orderId);
        if ($original === null || in_array($original->status, [InvoiceStatus::Cancelled], true) || array_sum(array_column($lines, 'refund_amount')) <= 0) {
            return null;
        }
        $existing = Invoice::query()->where('return_id', $returnId)->where('kind', InvoiceDraft::ADJUSTMENT)->first();
        if ($existing !== null) {
            return $existing;
        }
        $invoice = $this->create($original, InvoiceDraft::ADJUSTMENT, InvoiceParty::fromArray($original->buyer), "{$original->reference}-R{$returnId}",
            parentId: $original->id, returnId: $returnId, draft: ['returned' => $lines]);
        $this->log($invoice, 'requested', null, 'system');
        $this->dispatch($invoice);

        return $invoice;
    }

    /** Đơn huỷ: hoá đơn chưa xuất thì bỏ. */
    public function orderCancelled(int $orderId): void
    {
        foreach (Invoice::query()->where('order_id', $orderId)->whereIn('status', [InvoiceStatus::Pending->value, InvoiceStatus::Failed->value])->get() as $invoice) {
            $invoice->update(['status' => InvoiceStatus::Cancelled, 'next_attempt_at' => null]);
            $this->log($invoice, 'cancelled', __('vani-einvoice::texts.invoices.order_cancelled'), 'system');
        }
    }

    /**
     * Gửi nhà cung cấp (job hàng đợi / lệnh thử lại). Giành quyền bằng cập nhật có điều kiện pending → issuing để hai
     * tiến trình không cùng gửi.
     */
    public function process(int $invoiceId): void
    {
        $invoice = Invoice::query()->find($invoiceId);
        if ($invoice === null || $invoice->status !== InvoiceStatus::Pending) {
            return;
        }
        // Sự kiện huỷ đơn có thể mất (R40): không phát hành hoá đơn của đơn đã huỷ.
        if ($this->orders->find($invoice->order_id)?->status === OrderStatus::Cancelled) {
            $this->orderCancelled($invoice->order_id);

            return;
        }
        $provider = $this->provider();
        if ($provider === null) {
            $this->hold($invoice, __('vani-einvoice::texts.invoices.no_provider'));

            return;
        }
        if ($invoice->kind === InvoiceDraft::ADJUSTMENT && $invoice->parent?->status !== InvoiceStatus::Issued) {
            $this->hold($invoice, __('vani-einvoice::texts.invoices.waiting_original'), now()->addMinutes(30));

            return;
        }
        try {
            $draft = $this->draftFor($invoice);
        } catch (EInvoiceRejected $rejected) {
            $this->fail($invoice, $rejected->getMessage(), false);

            return;
        }
        $invoice->update(['draft' => $this->storedDraft($invoice, $draft), 'total_amount' => $draft->total->amount, 'tax_amount' => $draft->tax->amount, 'provider' => $provider->code()]);
        if (! $provider->automatic()) {
            $this->hold($invoice, __('vani-einvoice::texts.invoices.awaiting_manual_number'));

            return;
        }
        $claimed = Invoice::query()->whereKey($invoice->id)->where('status', InvoiceStatus::Pending->value)
            ->update(['status' => InvoiceStatus::Issuing->value, 'attempts' => DB::raw('attempts + 1'), 'updated_at' => now()]);
        if ($claimed === 0) {
            return;
        }
        $invoice->refresh();
        try {
            $issued = match ($invoice->kind) {
                InvoiceDraft::ADJUSTMENT => $provider->adjust($invoice->parent->issued(), $draft),
                InvoiceDraft::REPLACEMENT => $provider->replace($invoice->parent->issued(), $draft),
                default => $provider->issue($draft),
            };
        } catch (EInvoiceRejected $rejected) {
            $this->fail($invoice, $rejected->getMessage(), $rejected->retryable);

            return;
        } catch (Throwable $error) {
            report($error);
            $this->fail($invoice, __('vani-einvoice::texts.invoices.provider_error'), true);

            return;
        }
        $this->markIssued($invoice, $issued, 'system');
    }

    /**
     * Nhân viên nhập số hoá đơn đã xuất ở phần mềm khác (nhà cung cấp `manual`, hoặc lỗi kéo dài phải xuất tay).
     *
     * @param  array{number: string, template_code?: ?string, series?: ?string, lookup_code?: ?string, lookup_url?: ?string}  $data
     */
    public function record(Invoice $invoice, array $data, string $actor): void
    {
        $this->assertOpen($invoice);
        if ($invoice->draft === null || ! isset($invoice->draft['lines'])) {
            try {
                $draft = $this->draftFor($invoice);
                $invoice->update(['draft' => $this->storedDraft($invoice, $draft), 'total_amount' => $draft->total->amount, 'tax_amount' => $draft->tax->amount]);
            } catch (EInvoiceRejected) {
                // Số liệu không dựng được vẫn cho ghi số — hoá đơn đã xuất ở nơi khác.
            }
        }
        $this->markIssued($invoice, new IssuedInvoice($invoice->provider ?? 'manual', trim($data['number']), $data['template_code'] ?? $this->settings->templateCode(),
            $data['series'] ?? $this->settings->series(), $data['lookup_code'] ?? null, $data['lookup_url'] ?? null), $actor, 'recorded');
    }

    public function retry(Invoice $invoice, string $actor): void
    {
        $this->assertOpen($invoice);
        $invoice->update(['status' => InvoiceStatus::Pending, 'attempts' => 0, 'next_attempt_at' => null, 'error' => null]);
        $this->log($invoice, 'retried', null, $actor);
        $this->dispatch($invoice);
    }

    public function updateBuyer(Invoice $invoice, InvoiceParty $buyer, string $actor): void
    {
        $this->assertOpen($invoice);
        $problems = BuyerDetails::problems($buyer);
        if ($problems !== []) {
            throw ValidationException::withMessages(['buyer' => $problems]);
        }
        $invoice->update(['buyer' => $buyer->toArray()]);
        $this->log($invoice, 'buyer_updated', $buyer->company ? "{$buyer->name} — {$buyer->taxCode}" : $buyer->name, $actor);
    }

    /** Huỷ hoá đơn đã xuất (sai sót, đơn không thành) — gửi nhà cung cấp nếu tự động. */
    public function cancel(Invoice $invoice, string $reason, string $actor): void
    {
        if ($invoice->status !== InvoiceStatus::Issued) {
            throw ValidationException::withMessages(['invoice' => __('vani-einvoice::texts.invoices.not_issued')]);
        }
        $provider = $this->provider();
        if ($provider !== null && $provider->automatic() && $provider->code() === $invoice->provider) {
            try {
                $provider->cancel($invoice->issued(), $reason);
            } catch (EInvoiceRejected $rejected) {
                throw ValidationException::withMessages(['invoice' => $rejected->getMessage()]);
            }
        }
        $invoice->update(['status' => InvoiceStatus::Cancelled]);
        $this->log($invoice, 'cancelled', $reason, $actor);
    }

    /** Lập hoá đơn thay thế cho hoá đơn đã xuất (sai thông tin người mua…): hoá đơn mới vào hàng đợi, bản cũ thành "đã thay thế" khi bản mới xuất. */
    public function replace(Invoice $invoice, InvoiceParty $buyer, string $reason, string $actor): Invoice
    {
        if ($invoice->status !== InvoiceStatus::Issued || $invoice->kind === InvoiceDraft::ADJUSTMENT) {
            throw ValidationException::withMessages(['invoice' => __('vani-einvoice::texts.invoices.not_issued')]);
        }
        if (Invoice::query()->where('parent_id', $invoice->id)->where('kind', InvoiceDraft::REPLACEMENT)->whereNotIn('status', [InvoiceStatus::Cancelled->value])->exists()) {
            throw ValidationException::withMessages(['invoice' => __('vani-einvoice::texts.invoices.already_replacing')]);
        }
        $problems = BuyerDetails::problems($buyer);
        if ($problems !== []) {
            throw ValidationException::withMessages(['buyer' => $problems]);
        }
        $count = Invoice::query()->where('parent_id', $invoice->id)->count() + 1;
        $replacement = $this->create($invoice, InvoiceDraft::REPLACEMENT, $buyer, "{$invoice->reference}-T{$count}", parentId: $invoice->id);
        $this->log($replacement, 'requested', $reason, $actor);
        $this->dispatch($replacement);

        return $replacement;
    }

    /** Hoá đơn đến hạn thử lại (lệnh định kỳ), kể cả hoá đơn kẹt "đang phát hành" do tiến trình bị ngắt. */
    public function processDue(int $limit = 100): int
    {
        $this->reclaimInterrupted();
        $ids = Invoice::query()->where('status', InvoiceStatus::Pending->value)
            ->where(fn (Builder $query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->orderBy('id')->limit($limit)->pluck('id');
        foreach ($ids as $id) {
            $this->process((int) $id);
        }

        return $ids->count();
    }

    public function original(int $orderId): ?Invoice
    {
        return Invoice::query()->where('order_id', $orderId)->where('kind', InvoiceDraft::ORIGINAL)->first();
    }

    public function provider(): ?EInvoiceProvider
    {
        $code = $this->settings->provider();
        $provider = $code === '' ? null : $this->extensions->select(EInvoiceProvider::TAG, $code);

        return $provider instanceof EInvoiceProvider ? $provider : null;
    }

    private function draftFor(Invoice $invoice): InvoiceDraft
    {
        $draft = match ($invoice->kind) {
            InvoiceDraft::ADJUSTMENT => $this->drafts->adjustment($invoice, (array) ($invoice->draft['returned'] ?? [])),
            default => $this->drafts->original($invoice),
        };
        $problems = BuyerDetails::problems($draft->buyer);
        if ($problems !== []) {
            throw EInvoiceRejected::invalid(implode(' ', $problems));
        }
        if ($draft->lines === []) {
            throw EInvoiceRejected::invalid(__('vani-einvoice::texts.invoices.no_lines'));
        }

        return $draft;
    }

    /**
     * Bản lưu của draft; hoá đơn điều chỉnh giữ thêm dòng trả hàng để dựng lại.
     *
     * @return array<string, mixed>
     */
    private function storedDraft(Invoice $invoice, InvoiceDraft $draft): array
    {
        return [...$draft->toArray(), ...(isset($invoice->draft['returned']) ? ['returned' => $invoice->draft['returned']] : [])];
    }

    private function markIssued(Invoice $invoice, IssuedInvoice $issued, string $actor, string $event = 'issued'): void
    {
        DB::transaction(function () use ($invoice, $issued, $actor, $event): void {
            $invoice->update([
                'status' => InvoiceStatus::Issued, 'provider' => $issued->provider, 'number' => $issued->number, 'template_code' => $issued->templateCode, 'series' => $issued->series,
                'lookup_code' => $issued->lookupCode, 'lookup_url' => $issued->lookupUrl, 'authority_code' => $issued->authorityCode,
                'issued_at' => $issued->issuedAt ?? now(), 'next_attempt_at' => null, 'error' => null,
            ]);
            $this->log($invoice, $event, $invoice->label(), $actor);
            if ($invoice->kind === InvoiceDraft::REPLACEMENT && $invoice->parent !== null) {
                $invoice->parent->update(['status' => InvoiceStatus::Replaced]);
                $this->log($invoice->parent, 'replaced', $invoice->label(), $actor);
            }
        });
    }

    private function fail(Invoice $invoice, string $message, bool $retryable): void
    {
        $delay = self::BACKOFF_MINUTES[$invoice->attempts] ?? null;
        if ($retryable && $delay !== null) {
            $invoice->update(['status' => InvoiceStatus::Pending, 'error' => mb_substr($message, 0, 500), 'next_attempt_at' => now()->addMinutes($delay)]);
            $this->log($invoice, 'retrying', $message, 'system');

            return;
        }
        $invoice->update(['status' => InvoiceStatus::Failed, 'error' => mb_substr($message, 0, 500), 'next_attempt_at' => null]);
        $this->log($invoice, 'failed', $message, 'system');
    }

    /**
     * Hoá đơn kẹt `issuing` (worker chết, deploy, timeout sau khi giành quyền): về `pending` để gửi lại ngay; hết lượt thử →
     * `failed`, chờ nhân viên thử lại hoặc nhập số.
     */
    private function reclaimInterrupted(): void
    {
        $staleBefore = now()->subMinutes(self::STALE_ISSUING_MINUTES);
        $ids = Invoice::query()->where('status', InvoiceStatus::Issuing->value)->where('updated_at', '<=', $staleBefore)->orderBy('id')->pluck('id');
        foreach ($ids as $id) {
            DB::transaction(function () use ($id, $staleBefore): void {
                $invoice = Invoice::query()->whereKey($id)->lockForUpdate()->first();
                if ($invoice === null || $invoice->status !== InvoiceStatus::Issuing || $invoice->updated_at?->gt($staleBefore)) {
                    return;
                }
                $message = __('vani-einvoice::texts.invoices.interrupted');
                $retry = isset(self::BACKOFF_MINUTES[$invoice->attempts]);
                $invoice->update(['status' => $retry ? InvoiceStatus::Pending : InvoiceStatus::Failed, 'error' => $message, 'next_attempt_at' => $retry ? now() : null]);
                $this->log($invoice, $retry ? 'retrying' : 'failed', $message, 'system');
            });
        }
    }

    /** Giữ "chờ" kèm lý do (chưa có nhà cung cấp, chờ nhập số tay, chờ hoá đơn gốc); không ghi nhật ký lặp lại. */
    private function hold(Invoice $invoice, string $message, mixed $nextAttempt = null): void
    {
        $invoice->update(['error' => $message, 'next_attempt_at' => $nextAttempt ?? now()->addDay()]);
    }

    private function assertOpen(Invoice $invoice): void
    {
        if (! $invoice->status->open()) {
            throw ValidationException::withMessages(['invoice' => __('vani-einvoice::texts.invoices.not_open')]);
        }
    }

    /**
     * Hoá đơn mới của đơn `$order` (hoặc cùng đơn với hoá đơn `$order`).
     *
     * @param  array<string, mixed>|null  $draft
     */
    private function create(OrderData|Invoice $order, string $kind, InvoiceParty $buyer, string $reference, ?int $parentId = null, ?int $returnId = null, ?array $draft = null): Invoice
    {
        [$orderId, $publicId, $number] = $order instanceof OrderData ? [$order->id, $order->publicId, $order->number] : [$order->order_id, $order->order_public_id, $order->order_number];

        return Invoice::query()->create([
            'order_id' => $orderId, 'order_public_id' => $publicId, 'order_number' => $number, 'kind' => $kind, 'parent_id' => $parentId, 'return_id' => $returnId, 'reference' => mb_substr($reference, 0, 64),
            'status' => InvoiceStatus::Pending, 'buyer' => $buyer->toArray(), 'draft' => $draft,
        ]);
    }

    private function dispatch(Invoice $invoice): void
    {
        ProcessInvoice::dispatch($invoice->id)->afterCommit();
    }

    private function log(Invoice $invoice, string $type, ?string $message, string $actor): void
    {
        InvoiceEvent::query()->create(['invoice_id' => $invoice->id, 'type' => $type, 'message' => $message === null ? null : mb_substr($message, 0, 500), 'actor' => $actor]);
    }
}
