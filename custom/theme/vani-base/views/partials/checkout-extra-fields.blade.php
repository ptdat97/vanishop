{{-- Trường checkout do plugin khai báo (G25, 0.5.159): $quote['extra_fields'], gửi trong extra[<plugin>][<key>]. --}}
@if (($quote['extra_fields'] ?? []) !== [])
    <fieldset class="grid gap-3" data-checkout-extra-fields>
        @foreach ($quote['extra_fields'] as $field)
            @php
                $key = "extra.{$field['plugin']}.{$field['key']}";
                $name = "extra[{$field['plugin']}][{$field['key']}]";
                $id = $key;
                $value = $values[$key] ?? '';
            @endphp
            @if ($field['type'] === 'bool')
                <x-theme::field :for="$id" :hint="$field['help']" variant="checkout">
                    <x-theme::checkbox :id="$id" :name="$name" value="1" :checked="! empty($value)" :aria-describedby="$field['help'] ? $id.'-hint' : null">{{ $field['label'] }}</x-theme::checkbox>
                </x-theme::field>
            @else
                <x-theme::field :for="$id" :label="$field['label']" :hint="$field['help']" :required="$field['required']" variant="checkout">
                    @if ($field['type'] === 'text')
                        <x-theme::textarea :id="$id" :name="$name" rows="2" :maxlength="$field['max']" :required="$field['required']">{{ $value }}</x-theme::textarea>
                    @elseif ($field['type'] === 'select')
                        <x-theme::select :id="$id" :name="$name" :required="$field['required']">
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
                            :maxlength="$field['type'] !== 'int' ? ($field['max'] ?: null) : null" />
                    @endif
                </x-theme::field>
            @endif
        @endforeach
    </fieldset>
@endif
