@extends('layouts.app')

@section('title', 'Game Settings — '.config('app.name'))

@section('content')
    <section class="card card--wide">
        <header class="card__header">
            <h1 class="card__title">Game Settings</h1>
            <p class="card__subtitle">Host controls — configure before a round starts. Settings lock during play.</p>
        </header>

        <form id="settings-form" class="form" action="{{ route('settings') }}" method="GET">
            <div class="settings-grid">
                <x-select-field name="difficulty" label="Difficulty" :value="'balanced'" :options="['easy' => 'Easy', 'balanced' => 'Medium', 'challenging' => 'Hard', 'random' => 'Random']" />
                <x-select-field name="players" label="Players" :value="3" :options="[2 => 2, 3 => 3, 4 => 4, 5 => 5]" />
                <x-select-field name="numbers" label="Numbers per player" :value="3" :options="[2 => 2, 3 => 3, 4 => 4, 5 => 5]" />
                <x-select-field name="time_limit" label="Time limit (seconds)" :value="30" :options="[10 => 10, 15 => 15, 30 => 30, 45 => 45, 60 => 60]" />
                <x-select-field name="target_limit" label="Target limit" :value="20" :options="[10 => 10, 20 => 20, 50 => 50, 100 => 100]" />
                <x-select-field name="required_operations" label="Required operations" :value="'at_least_two'" :options="['any' => 'Any selected', 'all' => 'All selected', 'at_least_two' => 'At least two different']" />
                <x-select-field name="win_condition" label="Win condition" :value="'score'" :options="['score' => 'Winning score', 'rounds' => 'Fixed rounds']" />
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

            <div class="actions-row">
                <button type="submit" class="btn btn--primary">Save settings</button>
                <a class="btn btn--secondary" href="{{ route('lobby', ['code' => $code, 'host' => $host]) }}">Back to lobby</a>
            </div>

            <div id="settings-saved" class="notice" role="status">Settings saved. Create a room to use them.</div>
        </form>

        <p class="card__note">When opened from a lobby, settings save to that room only while waiting. They are locked during an active round.</p>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('js/multiplayer.js') }}" defer></script>
@endpush
