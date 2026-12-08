@props([
    'name',
    'label',
    'type' => 'text',
    'value' => '',
    'placeholder' => '',
    'help' => null,
    'required' => false,
])

<div class="field">
    <label class="field__label" for="{{ $name }}">{{ $label }}</label>
    <input
        id="{{ $name }}"
        name="{{ $name }}"
        type="{{ $type }}"
        value="{{ $value }}"
        placeholder="{{ $placeholder }}"
        class="field__input"
        @if ($required) required @endif
        {{ $attributes }}
    >
    @if ($help)
        <p class="field__help">{{ $help }}</p>
    @endif
</div>
