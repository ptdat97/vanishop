<?php

declare(strict_types=1);

namespace Modules\Checkout\Application\Validators;

use Illuminate\Support\Facades\Validator;
use Modules\Checkout\Contracts\CheckoutFieldPolicy;
use Modules\Checkout\Contracts\CheckoutValidator;
use Modules\Checkout\Contracts\Data\CheckoutIssue;
use Modules\Checkout\Contracts\Data\CheckoutRequest;
use Modules\Checkout\Contracts\Data\Totals;
use Modules\Extension\Contracts\PluginDirectory;

/**
 * Trường checkout plugin đã khai báo (G25, 0.5.159): kiểm `extra[<plugin id>][<khoá>]` theo `FieldDefinition::rules()`.
 * Khoá chưa khai báo vẫn chuyển tiếp cho plugin như trước (plugin tự kiểm bằng `vani.checkout.before_validate`).
 */
final class ExtraFieldsValidator implements CheckoutValidator
{
    public function __construct(private readonly PluginDirectory $plugins) {}

    public function code(): string
    {
        return 'extra_fields';
    }

    public function validate(CheckoutRequest $request, Totals $totals, bool $cartReady): array
    {
        $issues = [];
        foreach ($this->plugins->checkoutFields() as $pluginId => $fields) {
            $values = (array) ($request->extra[$pluginId] ?? []);
            foreach (CheckoutFieldPolicy::supported($fields) as $field) {
                $validator = Validator::make([$field->key => $values[$field->key] ?? null], [$field->key => $field->rules()], [], [$field->key => (string) __($field->label)]);
                foreach ($validator->errors()->get($field->key) as $message) {
                    $issues[] = new CheckoutIssue('extra_invalid', (string) $message, "extra.{$pluginId}.{$field->key}");
                }
            }
        }

        return $issues;
    }
}
