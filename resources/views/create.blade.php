@extends('layouts.app')

@section('title', 'Create Game — '.config('app.name'))

@section('content')
    <section class="card">
        <header class="card__header">
            <h1 class="card__title">Create Game</h1>
            <p class="card__subtitle">Choose a name — a unique room code is generated for you.</p>
        </header>

        <form id="create-form" class="form" action="{{ route('lobby') }}" method="GET">
            <x-form-field
                name="host"
                label="Your name"
                type="text"
                placeholder="e.g. Alex"
                help="This is how players will see you in the lobby."
                required
                maxlength="50"
                autocomplete="nickname"
            />

            <x-avatar-picker />

            <div class="card__actions">
                <button type="submit" class="btn btn--primary">Create room</button>
                <a class="btn btn--secondary" href="{{ route('home') }}">Back</a>
            </div>
        </form>

        <div id="multiplayer-error" class="notice notice--error" role="alert" hidden></div>
        <p class="card__note">Your saved game settings will be applied to this room.</p>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('js/multiplayer.js') }}" defer></script>
@endpush
