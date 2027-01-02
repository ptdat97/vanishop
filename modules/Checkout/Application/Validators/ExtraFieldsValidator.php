<?php

declare(strict_types=1);

namespace Modules\Checkout\Application\Validators;

use Illuminate\Support\Facades\Validator;
use Modules\Checkout\Contracts\CheckoutFields;
use Modules\Checkout\Contracts\CheckoutValidator;
use Modules\Checkout\Contracts\Data\CheckoutIssue;
use Modules\Checkout\Contracts\Data\CheckoutRequest;
use Modules\Checkout\Contracts\Data\Totals;
use Modules\Extension\Contracts\PluginDirectory;

/**
 * Trường checkout plugin đã khai báo (G25, 0.5.159): kiểm `extra[<plugin id>][<khoá>]` theo `FieldDefinition::rules()`;
 * lỗi trỏ tới tên trường client gửi, `extra.<tính năng>.<khoá>` (ADR-065).
 * Khoá chưa khai báo vẫn chuyển tiếp cho plugin như trước (plugin tự kiểm bằng `vani.checkout.before_validate`). Trường tính
 * theo ngữ cảnh (0.5.203) dùng cùng `CheckoutFields::for($totals)` với quote — trường bị ẩn ở lần này không được kiểm;
 * trường theo ô tích (`FieldDefinition::onlyWhen()`) chỉ được kiểm khi ô đó được tích.
 */
final class ExtraFieldsValidator implements CheckoutValidator
{
    public function __construct(private readonly CheckoutFields $fields, private readonly PluginDirectory $plugins) {}

    public function code(): string
    {
        return 'extra_fields';
    }

    public function validate(CheckoutRequest $request, Totals $totals, bool $cartReady): array
    {
        $issues = [];
        foreach ($this->fields->for($totals) as $pluginId => $fields) {
            $values = (array) ($request->extra[$pluginId] ?? []);
            foreach ($fields as $field) {
                if ($field->showWhen !== null && ! filter_var($values[$field->showWhen] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    continue;
                }
                $validator = Validator::make([$field->key => $values[$field->key] ?? null], [$field->key => $field->rules()], [], [$field->key => (string) __($field->label)]);
                foreach ($validator->errors()->get($field->key) as $message) {
                    $issues[] = new CheckoutIssue('extra_invalid', (string) $message, "extra.{$this->plugins->featureOf($pluginId)}.{$field->key}");
                }
            }
        }

        return $issues;
    }
}
