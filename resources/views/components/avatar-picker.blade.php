@props(['selected' => 'blue'])

@php($avatars = [
    'blue' => ['label' => 'Blue', 'symbol' => '★'],
    'purple' => ['label' => 'Purple', 'symbol' => '◆'],
    'cyan' => ['label' => 'Cyan', 'symbol' => '●'],
    'yellow' => ['label' => 'Yellow', 'symbol' => '▲'],
    'green' => ['label' => 'Green', 'symbol' => '⬟'],
])
<fieldset class="avatar-picker">
    <legend class="field__label">Avatar</legend>
    <div class="avatar-options">
        @foreach ($avatars as $value => $avatar)
            <label class="avatar-option">
                <input type="radio" name="avatar" value="{{ $value }}" @checked($selected === $value)>
                <span class="avatar-swatch avatar-{{ $value }}" aria-hidden="true">{{ $avatar['symbol'] }}</span>
                <span>{{ $avatar['label'] }}</span>
            </label>
        @endforeach
    </div>
</fieldset>
