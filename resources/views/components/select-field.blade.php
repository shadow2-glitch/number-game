@props([
    'name',
    'label',
    'options',
    'value' => null,
    'help' => null,
    'required' => false,
])

<div class="field">
    <label class="field__label" for="{{ $name }}">{{ $label }}</label>
    <select id="{{ $name }}" name="{{ $name }}" class="field__input" @if ($required) required @endif {{ $attributes }}>
        @foreach ($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected((string) $value === (string) $optionValue)>{{ $optionLabel }}</option>
        @endforeach
    </select>
    @if ($help)
        <p class="field__help">{{ $help }}</p>
    @endif
</div>
