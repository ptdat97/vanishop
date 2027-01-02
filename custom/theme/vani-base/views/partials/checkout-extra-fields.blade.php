{{-- Trường checkout do plugin khai báo (G25, 0.5.159): $quote['extra_fields'], gửi trong extra[<tính năng>][<key>]. --}}
@if (($quote['extra_fields'] ?? []) !== [])
    <fieldset class="grid gap-3" data-checkout-extra-fields>
        @foreach ($quote['extra_fields'] as $field)
            @php
                $key = "extra.{$field['feature']}.{$field['key']}";
                $name = "extra[{$field['feature']}][{$field['key']}]";
                $id = $key;
                $value = $values[$key] ?? '';
                // Trường chỉ hiện khi khách tích một ô khác của cùng tính năng (checkout.js đổi khi khách tích / bỏ tích).
                $showWhen = $field['show_when'] === null ? null : "extra.{$field['feature']}.{$field['show_when']}";
                $hidden = $showWhen !== null && empty($values[$showWhen]);
                $missing = $field['required'] ? __('validation.required', ['attribute' => $field['label']]) : null;
            @endphp
            @if ($field['type'] === 'bool')
                <x-theme::field :for="$id" :hint="$field['help']" variant="checkout" :data-show-when="$showWhen" :hidden="$hidden">
                    <x-theme::checkbox :id="$id" :name="$name" value="1" :checked="! empty($value)" :aria-describedby="$field['help'] ? $id.'-hint' : null">{{ $field['label'] }}</x-theme::checkbox>
                </x-theme::field>
            @else
                <x-theme::field :for="$id" :label="$field['label']" :hint="$field['help']" :required="$field['required']" variant="checkout" :data-show-when="$showWhen" :hidden="$hidden">
                    @if ($field['type'] === 'text')
                        <x-theme::textarea :id="$id" :name="$name" rows="2" :maxlength="$field['max']" :data-required="$missing">{{ $value }}</x-theme::textarea>
                    @elseif ($field['type'] === 'select')
                        <x-theme::select :id="$id" :name="$name" :data-required="$missing">
                            <option value=""></option>
                            @foreach ($field['options'] as $option)
                                <option value="{{ $option['value'] }}" @selected((string) $value === $option['value'])>{{ $option['label'] }}</option>
                            @endforeach
                        </x-theme::select>
                    @else
                        <x-theme::input :id="$id" :name="$name" :type="['int' => 'number', 'date' => 'date'][$field['type']] ?? 'text'" :value="$value"
                            :inputmode="$field['type'] === 'int' ? 'numeric' : null"
                            :min="$field['type'] === 'int' ? ($field['min'] ?? null) : null"
                            :max="$field['type'] === 'int' ? ($field['max'] ?? null) : null"
                            :maxlength="$field['type'] !== 'int' ? ($field['max'] ?: null) : null"
                            :data-required="$missing" />
                    @endif
                </x-theme::field>
            @endif
        @endforeach
    </fieldset>
@endif
