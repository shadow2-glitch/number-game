@extends('layouts.app')

@section('title', 'Choose your username — '.config('app.name'))

@section('content')
    <section class="card">
        <header class="card__header">
            <h1 class="card__title">Choose your username</h1>
            <p class="card__subtitle">This is your player name everywhere: rooms, scores, leaderboard and friend search.</p>
        </header>

        <div id="account-current" hidden>
            <div class="notice notice--info" role="status">
                Signed in as <strong id="account-current-name"></strong>.<br>
                Usernames are permanent and cannot be changed.
            </div>
            <div class="card__actions">
                <a id="account-continue" class="btn btn--primary" href="{{ route('home') }}">Continue</a>
            </div>
        </div>

        <form id="username-form" class="form">
            <x-form-field
                name="username"
                label="Username"
                type="text"
                placeholder="e.g. Alex_07"
                help="3–20 letters, numbers or underscores. This cannot be changed later."
                required
                minlength="3"
                maxlength="20"
                pattern="[A-Za-z0-9_]{3,20}"
                autocomplete="username"
            />

            <div class="card__actions">
                <button type="submit" class="btn btn--primary">Claim username</button>
            </div>
        </form>

        <div id="multiplayer-error" class="notice notice--error" role="alert" hidden></div>
        <p class="card__note">Keep this browser/device signed in to keep the same username and computer score.</p>
    </section>
@endsection
