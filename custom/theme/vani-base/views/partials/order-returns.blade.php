{{-- Đổi/trả trên storefront native (order §7, §7.1). Không cần JS: <details> mở form; đổi size/màu cùng mẫu chọn bằng select. --}}
@php($returns = $order['returns'] ?? [])
@if ($returns !== [] || ($returnForm ?? null) !== null)
    <section class="mt-8" aria-labelledby="returns-heading">
        <h2 id="returns-heading" class="vani-panel-title mb-3">{{ __('theme::order.returns_exchanges') }}</h2>

        @foreach ($returns as $return)
            <div class="mb-3 rounded-[var(--radius-theme)] bg-subtle p-4 text-sm" data-return="{{ $return['number'] }}">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p>
                        <strong>{{ $return['number'] }}</strong> · {{ ($return['resolution'] ?? 'refund') === 'exchange' ? __('theme::order.exchange') : __('theme::order.return_refund') }}
                        · <span class="text-muted">{{ __('storefront::messages.return_statuses.'.$return['status']) }}</span>
                    </p>
                    @if ($return['status'] === 'requested')
                        <form action="{{ vani_route('storefront.order.returns.cancel', [$order['id'], $return['id']]) }}" method="post">
                            @csrf
                            <button type="submit" class="vani-text-link min-h-9 text-xs text-danger">{{ __('theme::order.cancel_request') }}</button>
                        </form>
                    @endif
                </div>
                <ul class="mt-2 text-muted">
                    @foreach ($return['lines'] as $line)
                        <li>{{ $line['name'] }} × {{ $line['quantity'] }}</li>
                    @endforeach
                </ul>
                @if ($return['reason'] ?? null)
                    <p class="mt-1 text-muted">{{ __('theme::order.reason_value', ['reason' => $return['reason']]) }}</p>
                @endif
                @if (($return['resolution'] ?? 'refund') === 'refund')
                    <p class="mt-1 tabular-nums text-muted">{{ __('theme::order.estimated_refund_amount', ['amount' => $return['refund']['formatted'] ?? '']) }}</p>
                @endif
                @if (($return['attachments'] ?? []) !== [])
                    <div class="mt-2 flex flex-wrap gap-2" data-return-photos>
                        @foreach ($return['attachments'] as $attachment)
                            <a href="{{ $attachment['url'] }}" target="_blank" rel="noopener"><img src="{{ $attachment['url'] }}" alt="{{ __('theme::order.attached_photo') }}" class="h-16 w-16 rounded-[var(--radius-theme)] object-cover" loading="lazy"></a>
                        @endforeach
                    </div>
                @endif
                {{-- Yêu cầu chờ duyệt/đã duyệt, chưa đủ 5 ảnh: khách gửi thêm ảnh (CSKH hỏi thêm ảnh lỗi…). --}}
                @if ($return['can_add_photos'] ?? false)
                    <form action="{{ vani_route('storefront.order.returns.photos', [$order['id'], $return['id']]) }}" method="post" enctype="multipart/form-data" class="mt-3 flex flex-wrap items-end gap-2" data-return-add-photos>
                        @csrf
                        <x-theme::field for="return-{{ $return['id'] }}-photos" :label="__('theme::order.add_more_photos')" :error="['photos', 'photos.*']">
                            <input id="return-{{ $return['id'] }}-photos" name="photos[]" type="file" accept="image/jpeg,image/png,image/webp" multiple required class="mt-1 text-sm">
                        </x-theme::field>
                        <x-theme::button type="submit" variant="outline" size="sm">{{ __('theme::order.send_photos') }}</x-theme::button>
                    </form>
                @endif
                @if ($return['return_tracking_number'] ?? null)
                    <p class="mt-1 text-muted">{{ __('theme::order.return_tracking_number_number', ['number' => $return['return_tracking_number']]) }}</p>
                @endif
                {{-- Đã duyệt: khách báo đã gửi hàng về (§3.13-2), mã vận đơn tuỳ chọn. --}}
                @if ($return['status'] === 'approved')
                    <form action="{{ vani_route('storefront.order.returns.shipped', [$order['id'], $return['id']]) }}" method="post" class="mt-3 flex flex-wrap items-end gap-2" data-return-shipped>
                        @csrf
                        <x-theme::field for="return-{{ $return['id'] }}-tracking" :label="__('theme::order.return_tracking_number_optional')" error="tracking_number">
                            <x-theme::input id="return-{{ $return['id'] }}-tracking" name="tracking_number" maxlength="64" />
                        </x-theme::field>
                        <x-theme::button type="submit" size="sm">{{ __('theme::order.mark_shipped_back') }}</x-theme::button>
                    </form>
                @endif
            </div>
        @endforeach

        @if (($returnForm ?? null) !== null)
            <details class="rounded-[var(--radius-theme)] border border-border bg-surface p-4" @if ($errors->hasAny(['lines', 'business', 'refund_account.*'])) open @endif>
                <summary class="vani-summary min-h-11 text-xs tracking-[0.12em] uppercase text-primary">{{ $returnForm['exchangeable'] ? __('theme::order.request_return_exchange') : __('theme::order.request_return') }}<svg class="size-4 shrink-0 text-muted transition-transform" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.35" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" data-chevron><path d="m6 9 6 6 6-6"/></svg></summary>
                <form action="{{ vani_route('storefront.order.returns.store', $order['id']) }}" method="post" class="mt-4 space-y-4 text-sm" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', (string) \Illuminate\Support\Str::ulid()) }}">
                    @if ($returnForm['deadline_label'])
                        <p class="text-xs text-muted">{{ __('theme::order.return_deadline_date', ['date' => $returnForm['deadline_label']]) }}</p>
                    @endif

                    @if ($returnForm['exchangeable'])
                    <fieldset>
                        <legend class="mb-2 vani-overline text-muted">{{ __('theme::order.return_intent_prefix') }}</legend>
                        <label class="mr-4 inline-flex items-center gap-1.5"><input type="radio" name="resolution" value="refund" class="accent-primary" @checked(old('resolution', 'refund') === 'refund')> {{ __('theme::order.return_refund_short') }}</label>
                        <label class="inline-flex items-center gap-1.5"><input type="radio" name="resolution" value="exchange" class="accent-primary" @checked(old('resolution') === 'exchange')> {{ __('theme::order.exchange_free_option') }}</label>
                    </fieldset>
                    @else
                        <input type="hidden" name="resolution" value="refund">
                    @endif

                    <table class="w-full">
                        <thead class="text-left text-xs uppercase tracking-[0.1em] text-muted">
                            <tr><th class="py-1 font-normal">{{ __('theme::common.products') }}</th><th class="py-1 font-normal">{{ __('theme::common.quantity') }}</th>@if ($returnForm['exchangeable'])<th class="py-1 font-normal">{{ __('theme::order.exchange_if_exchanging') }}</th>@endif</tr>
                        </thead>
                        <tbody>
                            @foreach ($returnForm['lines'] as $line)
                                <tr class="border-t border-border align-top">
                                    <td class="py-2 pr-2">{{ $line['name'] }}<span class="block text-xs text-muted">{{ $line['variant'] }}</span></td>
                                    <td class="py-2 pr-2">
                                        <label class="sr-only" for="return-qty-{{ $line['id'] }}">{{ __('theme::order.quantity_return_name', ['name' => $line['name']]) }}</label>
                                        <x-theme::select bare id="return-qty-{{ $line['id'] }}" name="lines[{{ $line['id'] }}][quantity]" class="min-h-11 rounded-[var(--radius-theme)] border border-border bg-surface px-2 py-1 tabular-nums">
                                            @for ($quantity = 0; $quantity <= $line['returnable']; $quantity++)
                                                <option value="{{ $quantity }}" @selected((int) old("lines.{$line['id']}.quantity", 0) === $quantity)>{{ $quantity }}</option>
                                            @endfor
                                        </x-theme::select>
                                    </td>
                                    @if ($returnForm['exchangeable'])
                                    <td class="py-2">
                                        @if ($line['exchange_options'] !== [])
                                            <label class="sr-only" for="return-exchange-{{ $line['id'] }}">{{ __('theme::order.exchange_item_for', ['name' => $line['name']]) }}</label>
                                            <x-theme::select bare id="return-exchange-{{ $line['id'] }}" name="lines[{{ $line['id'] }}][exchange_variant_id]" class="min-h-11 rounded-[var(--radius-theme)] border border-border bg-surface px-2 py-1">
                                                <option value="">{{ __('theme::order.select_size_colour') }}</option>
                                                @foreach ($line['exchange_options'] as $option)
                                                    <option value="{{ $option['variant_id'] }}" @disabled(! $option['available']) @selected((int) old("lines.{$line['id']}.exchange_variant_id") === $option['variant_id'])>
                                                        {{ $option['label'] }}{{ $option['available'] ? '' : __('theme::order.option_out_of_stock_suffix') }}
                                                    </option>
                                                @endforeach
                                            </x-theme::select>
                                        @else
                                            <span class="text-xs text-muted">{{ __('theme::order.no_exchange_options') }}</span>
                                        @endif
                                    </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <x-theme::error name="lines" />

                    <x-theme::field for="return-reason" :label="__('theme::order.reason')" error="reason_code">
                        <x-theme::select id="return-reason" name="reason_code">
                            @foreach ($returnForm['reasons'] as $code => $label)
                                <option value="{{ $code }}" @selected(old('reason_code') === $code)>{{ $label }}</option>
                            @endforeach
                        </x-theme::select>
                    </x-theme::field>
                    <x-theme::field for="return-note" :label="__('theme::order.note_shop_optional')" error="note">
                        <x-theme::textarea id="return-note" name="note" rows="2" maxlength="500">{{ old('note') }}</x-theme::textarea>
                    </x-theme::field>
                    <x-theme::field for="return-photos" :label="__('theme::order.return_photos_hint')" :error="['photos', 'photos.*']">
                        <input id="return-photos" name="photos[]" type="file" accept="image/jpeg,image/png,image/webp" multiple class="mt-1 text-sm">
                    </x-theme::field>
                    @if ($returnForm['refund_account_needed'])
                        <fieldset class="space-y-3" data-refund-account>
                            <legend class="vani-overline text-muted">{{ __('theme::order.refund_account') }}</legend>
                            <p class="text-xs text-muted">{{ __('theme::order.refund_account_hint') }}</p>
                            @foreach (['bank_name' => 'refund_account_bank', 'account_number' => 'refund_account_number', 'account_holder' => 'refund_account_holder'] as $field => $label)
                                <x-theme::field for="refund-{{ $field }}" :label="__('theme::order.'.$label)" error="refund_account.{{ $field }}">
                                    <x-theme::input id="refund-{{ $field }}" name="refund_account[{{ $field }}]" :value="old('refund_account.'.$field)" maxlength="{{ $field === 'account_number' ? 40 : 100 }}" autocomplete="off" />
                                </x-theme::field>
                            @endforeach
                        </fieldset>
                    @endif
                    <p class="text-xs text-muted">{{ __('theme::order.return_process_hint') }}</p>
                    <x-theme::button type="submit">{{ __('theme::order.submit_request') }}</x-theme::button>
                </form>
            </details>
        @endif
    </section>
@endif
