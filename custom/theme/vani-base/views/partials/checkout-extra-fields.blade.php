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
            <div>
                @if ($field['type'] === 'bool')
                    <label class="flex items-start gap-2 text-sm">
                        <input id="{{ $id }}" type="checkbox" name="{{ $name }}" value="1" @checked(! empty($value)) class="mt-0.5">
                        <span>{{ $field['label'] }}</span>
                    </label>
                @else
                    <label for="{{ $id }}" class="vani-overline">{{ $field['label'] }}@if ($field['required']) <span aria-hidden="true">*</span>@endif</label>
                    @if ($field['type'] === 'text')
                        <textarea id="{{ $id }}" name="{{ $name }}" rows="2" maxlength="{{ $field['max'] }}" @required($field['required']) @error($key) aria-invalid="true" aria-describedby="{{ $id }}-error" @enderror class="mt-1 w-full rounded border border-slate-300 px-3 py-2">{{ $value }}</textarea>
                    @elseif ($field['type'] === 'select')
                        <select id="{{ $id }}" name="{{ $name }}" @required($field['required']) @error($key) aria-invalid="true" aria-describedby="{{ $id }}-error" @enderror class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
                            <option value=""></option>
                            @foreach ($field['options'] as $option)
                                <option value="{{ $option['value'] }}" @selected((string) $value === $option['value'])>{{ $option['label'] }}</option>
                            @endforeach
                        </select>
                    @else
                        <input id="{{ $id }}" name="{{ $name }}" type="{{ ['int' => 'number', 'date' => 'date'][$field['type']] ?? 'text' }}" value="{{ $value }}" @if ($field['type'] === 'int') inputmode="numeric" @isset($field['min']) min="{{ $field['min'] }}" @endisset @isset($field['max']) max="{{ $field['max'] }}" @endisset @elseif ($field['max']) maxlength="{{ $field['max'] }}" @endif @required($field['required']) @error($key) aria-invalid="true" aria-describedby="{{ $id }}-error" @enderror class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
                    @endif
                @endif
                @if ($field['help'])<p class="mt-1 text-xs text-slate-500">{{ $field['help'] }}</p>@endif
                @error($key)<p id="{{ $id }}-error" class="text-sm text-red-600">{{ $message }}</p>@enderror
            </div>
        @endforeach
    </fieldset>
@endif
