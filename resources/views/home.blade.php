@extends('layouts.app')

@section('title', config('app.name'))

@section('content')
    <section class="home-layout" aria-label="{{ config('app.name') }} home">
        <div class="home-decor" aria-hidden="true">
            <span>+</span><span>×</span><span>÷</span><span>=</span><span>7</span><span>24</span><span>∞</span><span>−</span>
            <svg class="home-decor__target" viewBox="0 0 120 120" focusable="false">
                <circle cx="60" cy="60" r="52" />
                <circle cx="60" cy="60" r="36" />
                <circle cx="60" cy="60" r="20" />
                <circle cx="60" cy="60" r="7" />
            </svg>
            <svg class="home-decor__timer" viewBox="0 0 96 96" fill="none" stroke="currentColor" stroke-width="5" stroke-linecap="round" focusable="false">
                <circle cx="48" cy="55" r="32" />
                <path d="M48 55V39M48 55l13 8M38 12h20M48 12v11" />
            </svg>
        </div>

        <div class="home-actions">
            <svg class="home-actions__mark" viewBox="0 0 64 64" aria-hidden="true" focusable="false">
                <circle cx="32" cy="32" r="29" fill="#1e6bff" />
                <circle cx="32" cy="32" r="20" fill="#ffffff" />
                <circle cx="32" cy="32" r="11" fill="#ffd429" />
                <circle cx="32" cy="32" r="4" fill="#0b1b3a" />
            </svg>

            <p class="home-actions__eyebrow">Online multiplayer math game</p>
            <h1 class="home-actions__title">{{ config('app.name') }}</h1>
            <p class="home-actions__slogan">Think <span>&bull;</span> Calculate <span>&bull;</span> Win</p>

            <nav class="game-actions" aria-label="Game options">
                <a class="game-btn game-btn--create" href="{{ route('create') }}">
                    <span class="game-btn__icon" aria-hidden="true">
                        <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M16 5v22M5 16h22" /></svg>
                    </span>
                    <span class="game-btn__copy">
                        <strong>CREATE GAME</strong>
                        <small>Start a room and invite friends</small>
                    </span>
                    <span class="game-btn__arrow" aria-hidden="true">›</span>
                </a>

                <a class="game-btn game-btn--join" href="{{ route('join') }}">
                    <span class="game-btn__icon" aria-hidden="true">
                        <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M13 8h8a3 3 0 0 1 3 3v10a3 3 0 0 1-3 3h-8M5 16h15M15 10l6 6-6 6" /></svg>
                    </span>
                    <span class="game-btn__copy">
                        <strong>JOIN GAME</strong>
                        <small>Enter a room code and play</small>
                    </span>
                    <span class="game-btn__arrow" aria-hidden="true">›</span>
                </a>

                <a class="game-btn game-btn--computer" href="{{ route('computer') }}">
                    <span class="game-btn__icon" aria-hidden="true">
                        <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="6" width="22" height="15" rx="3" /><path d="M12 26h8M16 21v5M10 11l4 3-4 3M17 17h4" /></svg>
                    </span>
                    <span class="game-btn__copy">
                        <strong>PLAY AGAINST COMPUTER</strong>
                        <small>Race the computer solo</small>
                    </span>
                    <span class="game-btn__arrow" aria-hidden="true">›</span>
                </a>

                <button id="home-leaderboard-toggle" type="button" class="game-btn game-btn--leaderboard" aria-expanded="false" aria-controls="home-leaderboard">
                    <span class="game-btn__icon" aria-hidden="true">
                        <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M10 5h12v5a6 6 0 0 1-12 0V5Z" /><path d="M10 7H6a4 4 0 0 0 4 5M22 7h4a4 4 0 0 1-4 5M16 16v4M9 27h14M16 20v7" /></svg>
                    </span>
                    <span class="game-btn__copy">
                        <strong>LEADERBOARD</strong>
                        <small>Top 10 players</small>
                    </span>
                    <span class="game-btn__arrow" aria-hidden="true">›</span>
                </button>
            </nav>

            <p class="home-actions__note">2–5 players &bull; Same server countdown &bull; Answers locked on submit</p>

            <form id="friend-search-form" class="friend-search">
                <label class="sr-only" for="friend-search">Search a friend by username</label>
                <input id="friend-search" class="field__input friend-search__input" type="search" placeholder="Search a friend by username" autocomplete="off" maxlength="20">
                <button class="btn btn--small btn--blue friend-search__btn" type="submit">Search</button>
            </form>
            <div id="friend-results" class="friend-results" hidden></div>

            <div id="home-leaderboard" class="home-leaderboard" hidden>
                <h2 class="home-leaderboard__title">Leaderboard</h2>
                <p class="home-leaderboard__note">Top 10 players · points are added whenever a player scores</p>
                <ol id="home-leaderboard-list" class="home-leaderboard__list"></ol>
            </div>
        </div>

        <aside class="rules-panel" aria-labelledby="how-to-play-title">
            <header class="rules-panel__header">
                <span class="rules-panel__icon" aria-hidden="true">
                    <svg viewBox="0 0 64 64" focusable="false">
                        <circle cx="32" cy="32" r="27" fill="#1e6bff" />
                        <circle cx="32" cy="32" r="18" fill="#ffffff" />
                        <circle cx="32" cy="32" r="9" fill="#ffd429" />
                        <circle cx="32" cy="32" r="3" fill="#0b1b3a" />
                    </svg>
                </span>
                <div>
                    <h2 id="how-to-play-title">HOW TO PLAY</h2>
                    <p>Reach the target before the countdown ends.</p>
                </div>
            </header>

            <ol class="rules-list">
                <li class="rule-item">
                    <span class="rule-icon rule-icon--target" aria-hidden="true">
                        <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="16" cy="16" r="11" /><circle cx="16" cy="16" r="6" /><circle cx="16" cy="16" r="1.6" fill="currentColor" stroke="none" /></svg>
                    </span>
                    <div>
                        <h3>Reach the target</h3>
                        <p>Everyone receives the same target, but each player gets private numbers. Use every number exactly once to build an expression that gets as close as possible — or spot-on.</p>
                        <p class="example-strip">Example: <strong>(8 × 2) − 9 = 7</strong></p>
                    </div>
                </li>

                <li class="rule-item">
                    <span class="rule-icon rule-icon--ops" aria-hidden="true">+−×÷</span>
                    <div>
                        <h3>Use the allowed operations</h3>
                        <p>The host selects the operations for the room:</p>
                        <p class="ops-row" aria-label="Operations: addition, subtraction, multiplication and division">
                            <span class="op-chip">+</span><span class="op-chip">−</span><span class="op-chip">×</span><span class="op-chip">÷</span>
                        </p>
                        <p>Division must be exact — no fractions and no dividing by zero.</p>
                    </div>
                </li>

                <li class="rule-item">
                    <span class="rule-icon rule-icon--timer" aria-hidden="true">
                        <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="16" cy="18" r="10" /><path d="M16 18v-6M11 4h10M16 4v4" /></svg>
                    </span>
                    <div>
                        <h3>Beat the countdown</h3>
                        <p>All players share the same server countdown. Submit your best expression before time reaches zero. Once submitted, your answer is locked and cannot be changed.</p>
                    </div>
                </li>

                <li class="rule-item">
                    <span class="rule-icon rule-icon--score" aria-hidden="true">★</span>
                    <div>
                        <h3>Scoring</h3>
                        <p><strong>Exact answer = 2 points.</strong> If nobody is exact, the closest valid answer scores 1 point. Only the best player or tied best players score. If the best result is tied, those players play a tie-break round.</p>
                    </div>
                </li>

                <li class="rule-item">
                    <span class="rule-icon rule-icon--win" aria-hidden="true">
                        <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M9 5h14v5a7 7 0 0 1-14 0V5Z" /><path d="M9 7H5a4 4 0 0 0 4 5M23 7h4a4 4 0 0 1-4 5M16 17v4M10 27h12M16 21v6" /></svg>
                    </span>
                    <div>
                        <h3>How you win</h3>
                        <p>Be the first player to reach the host’s winning score — or finish the fixed number of rounds with the highest score.</p>
                    </div>
                </li>
            </ol>

            <div class="mode-grid" aria-label="Game modes">
                <div class="mode-card">
                    <span class="mode-card__icon" aria-hidden="true">
                        <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round"><circle cx="11" cy="11" r="4" /><path d="M4 26c1-4 4-6 7-6s6 2 7 6M20 8a4 4 0 0 1 0 7M24 20c2 1 3 3 4 6" /></svg>
                    </span>
                    <div>
                        <h3>Human vs Human</h3>
                        <p>2–5 friends join one room with a code and race live.</p>
                    </div>
                </div>
                <div class="mode-card">
                    <span class="mode-card__icon" aria-hidden="true">
                        <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="6" width="22" height="15" rx="3" /><path d="M12 26h8M16 21v5" /></svg>
                    </span>
                    <div>
                        <h3>Human vs Computer</h3>
                        <p>Solo race against the computer using the same target, numbers and countdown.</p>
                    </div>
                </div>
            </div>
        </aside>
    </section>
@endsection
