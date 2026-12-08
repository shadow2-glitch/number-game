<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0b1b3a">
    <meta name="description" content="Target Number Challenge — think, calculate, win.">
    <title>@yield('title', config('app.name'))</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
    <div class="app">
        <div class="app__shell">
            <header class="app__header">
                <x-logo :compact="true" />
                <div class="header-tools">
                    <button id="sound-toggle" type="button" class="sound-btn" aria-pressed="false">Sound off</button>
                    <a class="app__tag" id="account-chip" href="{{ route('username.create') }}">Choose username</a>
                </div>
            </header>

            <main class="app__main">
                @yield('content')
            </main>

            <footer class="app__footer">Think &bull; Calculate &bull; Win</footer>
        </div>
    </div>

    <script src="{{ asset('js/app.js') }}" defer></script>
    <script src="{{ asset('js/account.js') }}" defer></script>
    <script src="{{ asset('js/sound.js') }}" defer></script>
    @stack('scripts')
</body>
</html>
