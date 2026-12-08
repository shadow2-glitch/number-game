@extends('layouts.app')

@section('title', 'Play Against Computer — '.config('app.name'))

@section('content')
    <section class="card card--wide" id="computer-game">
        <header class="card__header">
            <h1 class="card__title">Play Against Computer</h1>
            <p class="card__subtitle">Race the computer to the target. Your points count on the general leaderboard.</p>
        </header>

        <div id="computer-account" class="notice notice--info" role="status">Signed in player</div>
        <div id="computer-error" class="notice notice--error" role="alert" hidden></div>

        <div id="computer-setup">
            <div class="settings-grid">
                <x-select-field name="difficulty" label="Difficulty" :value="'balanced'" :options="['easy' => 'Easy', 'balanced' => 'Medium', 'challenging' => 'Hard', 'random' => 'Random']" />
                <x-select-field name="computers" label="Computer opponents" :value="1" :options="[1 => '1 computer', 2 => '2 computers', 3 => '3 computers', 4 => '4 computers']" />
                <x-select-field name="numbers" label="Numbers per player" :value="3" :options="[2 => 2, 3 => 3, 4 => 4, 5 => 5]" />
                <x-select-field name="time_limit" label="Time limit (seconds)" :value="30" :options="[10 => 10, 15 => 15, 30 => 30, 45 => 45, 60 => 60]" />
                <x-select-field name="target_limit" label="Target limit" :value="20" :options="[10 => 10, 20 => 20, 50 => 50, 100 => 100]" />
                <x-select-field name="required_operations" label="Required operations" :value="'any'" :options="['any' => 'Any selected', 'all' => 'All selected', 'at_least_two' => 'At least two different']" />
                <x-select-field name="win_condition" label="Match ends at" :value="'score'" :options="['score' => 'Winning score', 'rounds' => 'Fixed rounds']" />
                <x-select-field name="win_value" label="Winning score / rounds" :value="10" :options="[3 => '3', 5 => '5', 10 => '10', 15 => '15', 20 => '20']" />
            </div>

            <fieldset class="field">
                <legend class="field__label">Allowed operations</legend>
                <div class="check-group">
                    <label class="check"><input type="checkbox" name="operations[]" value="+" checked> Addition (+)</label>
                    <label class="check"><input type="checkbox" name="operations[]" value="-" checked> Subtraction (&minus;)</label>
                    <label class="check"><input type="checkbox" name="operations[]" value="*" checked> Multiplication (&times;)</label>
                    <label class="check"><input type="checkbox" name="operations[]" value="/"> Division (&divide;)</label>
                </div>
            </fieldset>

            <button id="computer-start" type="button" class="btn btn--primary">Start match</button>
            <p class="card__note">Rounds continue automatically until someone reaches the winning score (default 10) or the fixed rounds finish. Exact answer = 2 points; closest valid answer = 1 point if you beat every computer’s distance.</p>
        </div>

        <div id="computer-panel" hidden>
            <div class="countdown">
                <span class="countdown__label">Time remaining</span>
                <span id="computer-countdown" class="countdown__value">00:00</span>
            </div>

            <div class="game-panel">
                <p class="game-panel__target">Target: <strong id="computer-target">—</strong></p>
                <p class="players-title">Your numbers</p>
                <div id="computer-numbers" class="number-chips"></div>
                <div id="computer-opponents" class="opponent-list"></div>
                <p id="expression-preview" class="expression-preview">Result: —</p>
                <p class="builder-hint">Tap a sign to change it. Tap two numbers to swap them. Tap () for brackets.</p>
                <form id="computer-answer-form" class="form">
                    <div class="answer-row">
                        <x-form-field name="expression" label="Your expression" type="text" placeholder="e.g. (2 + 3) * 4" required autocomplete="off" />
                        <button id="computer-submit" type="submit" class="btn btn--primary">Submit</button>
                    </div>
                </form>
                <div id="computer-result" class="notice" role="status" hidden></div>
                <button id="computer-quit" type="button" class="btn btn--secondary quit-btn">Quit game</button>
            </div>
        </div>

        <div id="computer-popup" class="round-popup" role="dialog" aria-modal="true" aria-labelledby="computer-popup-title" hidden>
            <div class="round-popup__panel">
                <p class="round-popup__eyebrow">Round results</p>
                <h2 id="computer-popup-title">Everyone’s answers</h2>
                <p id="computer-popup-summary" class="card__subtitle"></p>
                <div id="computer-popup-results" class="round-popup__results"></div>
                <p class="card__note">Take a moment to prepare, then continue when you are ready.</p>
                <div class="actions-row">
                    <button id="computer-continue" type="button" class="btn btn--primary">Continue</button>
                    <button id="computer-popup-quit" type="button" class="btn btn--secondary">Quit game</button>
                </div>
            </div>
        </div>

        <div id="leaderboard" class="scoreboard">
            <h2 class="players-title">General leaderboard</h2>
            <ol id="leaderboard-list" class="scoreboard__list">
                <li class="scoreboard__item"><span>Loading…</span></li>
            </ol>
        </div>

        <div class="actions-row">
            <a class="btn btn--secondary" href="{{ route('create') }}">Multiplayer room</a>
            <a class="btn btn--secondary" href="{{ route('home') }}">Back home</a>
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('js/expression-builder.js') }}" defer></script>
    <script src="{{ asset('js/computer.js') }}" defer></script>
@endpush
