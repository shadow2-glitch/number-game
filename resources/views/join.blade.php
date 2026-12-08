@extends('layouts.app')

@section('title', 'Join Game — '.config('app.name'))

@section('content')
    <section class="card">
        <header class="card__header">
            <h1 class="card__title">Join Game</h1>
            <p class="card__subtitle">Enter the code shared by the host.</p>
        </header>

        <form id="join-form" class="form" action="{{ route('lobby') }}" method="GET">
            <x-form-field
                name="code"
                label="Room code"
                type="text"
                placeholder="ABC123"
                help="Six letters or numbers. Spaces are ignored."
                required
                maxlength="6"
                pattern="[A-Za-z0-9]{4,6}"
                inputmode="text"
                autocapitalize="characters"
                autocomplete="off"
            />

            <x-form-field
                name="player"
                label="Your name"
                type="text"
                placeholder="e.g. Sam"
                required
                maxlength="50"
                autocomplete="nickname"
            />

            <x-avatar-picker />

            <div class="card__actions">
                <button type="submit" class="btn btn--primary">Join room</button>
                <a class="btn btn--secondary" href="{{ route('home') }}">Back</a>
            </div>
        </form>

        <div id="multiplayer-error" class="notice notice--error" role="alert" hidden></div>
        <p class="card__note">Your place in the room is kept on this device.</p>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('js/multiplayer.js') }}" defer></script>
@endpush
