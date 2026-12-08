@props(['compact' => false])

<a class="logo {{ $compact ? 'logo--compact' : 'logo--large' }}" href="{{ route('home') }}" aria-label="{{ config('app.name') }} home">
    <svg class="logo__mark" viewBox="0 0 64 64" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
        <circle cx="32" cy="32" r="29" fill="#1e6bff" />
        <circle cx="32" cy="32" r="20" fill="#ffffff" />
        <circle cx="32" cy="32" r="11" fill="#ffd429" />
        <circle cx="32" cy="32" r="4" fill="#0b1b3a" />
    </svg>
    <span class="logo__text">Target <strong>Number</strong> Challenge</span>
</a>
