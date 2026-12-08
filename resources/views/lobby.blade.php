@extends('layouts.app')

@section('title', 'Waiting Lobby — '.config('app.name'))

@section('content')
    <section id="lobby" class="card" data-code="{{ $code }}">
        <header class="card__header">
            <h1 class="card__title">Waiting Lobby</h1>
            <p class="card__subtitle">Share the code with friends. The host starts the game when everyone is ready.</p>
        </header>

        <x-room-code :code="$code" />

        <div id="winner-banner" class="winner-banner" hidden>
            <span class="winner-banner__label">Winner</span>
            <strong id="winner-name"></strong>
            <span id="winner-reason"></span>
        </div>

        <div id="lobby-status" class="notice notice--info" role="status" hidden></div>
        <div id="lobby-players"><x-player-list :players="$players" /></div>

        <div class="voice-controls">
            <button id="mic-button" type="button" class="btn btn--small btn--ghost voice-btn" aria-pressed="false">Mic off</button>
            <span id="mic-status" class="voice-status">Voice chat</span>
        </div>
        <div id="voice-audio" class="voice-audio" aria-hidden="true"></div>

        <div id="scoreboard" class="scoreboard" hidden>
            <h2 class="players-title">Scoreboard</h2>
            <ol id="scoreboard-list" class="scoreboard__list"></ol>
        </div>

        <div id="round-results" class="game-panel" hidden>
            <h2 class="players-title">Last round</h2>
            <p id="round-summary" class="card__subtitle"></p>
            <ul id="round-results-list" class="result-list"></ul>
        </div>

        <div id="round-popup" class="round-popup" role="dialog" aria-modal="true" aria-labelledby="round-popup-title" hidden>
            <div class="round-popup__panel">
                <p class="round-popup__eyebrow">Round results</p>
                <h2 id="round-popup-title">Everyone’s answers</h2>
                <p id="round-popup-summary" class="card__subtitle"></p>
                <div id="round-popup-results" class="round-popup__results"></div>
                <p class="card__note">Take a moment to prepare. The next round starts when every player is ready.</p>
                <div class="actions-row">
                    <button id="popup-ready-button" type="button" class="btn btn--primary">Ready</button>
                    <button id="popup-close-button" type="button" class="btn btn--secondary">View lobby</button>
                </div>
                <p id="popup-ready-status" class="card__note"></p>
            </div>
        </div>

        <div id="countdown" class="countdown" hidden>
            <span class="countdown__label">Time remaining</span>
            <span id="countdown-value" class="countdown__value">00:00</span>
        </div>

        <div id="game-panel" class="game-panel" hidden>
            <p class="game-panel__target">Target: <strong id="target-number">—</strong></p>
            <p class="players-title">Your numbers</p>
            <div id="private-numbers" class="number-chips"></div>
            <p id="expression-preview" class="expression-preview">Result: —</p>
            <p class="builder-hint">Tap a sign to change it. Tap two numbers to swap them. Tap () for brackets.</p>
            <form id="answer-form" class="form">
                <div class="answer-row">
                    <x-form-field name="expression" label="Your expression" type="text" placeholder="e.g. (2 + 3) * 4" required autocomplete="off" />
                    <button type="submit" class="btn btn--primary">Submit</button>
                </div>
            </form>
            <div id="answer-result" class="notice" role="status" hidden></div>
            <p class="settings-lock-note">Settings locked during this round</p>
            <button id="quit-button" type="button" class="btn btn--secondary quit-btn">Quit game</button>
        </div>

        <div id="host-game-controls" class="actions-row" hidden>
            <button id="cancel-button" type="button" class="btn btn--secondary">Cancel round</button>
            <button id="end-button" type="button" class="btn btn--primary">End game</button>
        </div>

        <div id="ready-controls" class="actions-row" hidden>
            <button id="ready-button" type="button" class="btn btn--primary" aria-pressed="false">Ready for next round</button>
        </div>

        <div class="history-panel">
            <button id="history-button" type="button" class="btn btn--small btn--ghost history-toggle">View game history</button>
            <div id="history-list" class="history-list" hidden></div>
        </div>

        <div id="host-controls" class="actions-row" hidden>
            <button id="start-button" type="button" class="btn btn--blue">Start game</button>
            <a id="settings-link" class="btn btn--secondary" href="{{ route('settings', ['code' => $code, 'host' => $host]) }}">Game settings</a>
        </div>

        <div class="actions-row">
            <button id="leave-button" type="button" class="btn btn--secondary">Leave room</button>
        </div>

        <div id="multiplayer-error" class="notice notice--error" role="alert" hidden></div>
        <p class="card__note">Waiting for the host to start. Up to five players can join.</p>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('js/expression-builder.js') }}" defer></script>
    <script src="{{ asset('js/multiplayer.js') }}" defer></script>
    <script src="{{ asset('js/voice.js') }}" defer></script>
@endpush
