@props(['code'])

<div class="room-code">
    <span class="room-code__label">Room code</span>
    <output class="room-code__value">{{ $code }}</output>
    <button type="button" class="btn btn--small btn--ghost" data-copy-code data-code="{{ $code }}">Copy code</button>
</div>
