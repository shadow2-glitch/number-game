# Target Number Challenge

Online multiplayer mathematical game — **foundation, interface, server-side game engine, multiplayer rooms, scoring, accounts, computer play and voice signaling**. Laravel 12, PostgreSQL, migrations, responsive UI screens, and tested room/round/scoring flows are in place.

## Requirements

- PHP 8.2+ with the `pdo_pgsql` extension
- Composer 2.x
- PostgreSQL 16/17 (local service running)
- Node.js / npm are not required; CSS/JS are served directly from `public/`

### PHP on this machine

The default PHP on PATH (Herd Lite 8.3.11) is a static build without `pdo_pgsql`. Use the XAMPP PHP instead in each terminal session:

```powershell
$env:PATH = "C:\xampp\php;$env:PATH"
php --version
composer --version
```

Verify the driver with:

```powershell
php --ri pdo
# PDO drivers => mysql, pgsql, sqlite
```

## Local database

A development database and role already exist:

| Setting | Value |
| --- | --- |
| Host / port | `127.0.0.1:5432` |
| Database | `target_number_challenge` |
| Role | `tnc` |
| Password | stored in `.env` (`DB_PASSWORD`) |

The PostgreSQL service on Windows is `postgresql-x64-17`. Check it with:

```powershell
& 'C:\Program Files\PostgreSQL\17\bin\pg_isready.exe' -h 127.0.0.1 -p 5432
```

## Setup

1. Install PHP dependencies:

   ```powershell
   composer install
   ```

2. Create the environment file and generate an application key:

   ```powershell
   copy .env.example .env
   php artisan key:generate
   ```

3. Set the database values in `.env` (the committed example defaults to local PostgreSQL):

   ```dotenv
   DB_CONNECTION=pgsql
   DB_HOST=127.0.0.1
   DB_PORT=5432
   DB_DATABASE=target_number_challenge
   DB_USERNAME=tnc
   DB_PASSWORD=<local password>
   ```

4. Create the role and database if you are setting up a new machine (run as the `postgres` superuser):

   ```powershell
   $env:PGPASSWORD = '<postgres superuser password>'
   $psql = 'C:\Program Files\PostgreSQL\17\bin\psql.exe'
   & $psql -U postgres -h 127.0.0.1 -c "CREATE USER tnc WITH PASSWORD '<local password>';"
   & $psql -U postgres -h 127.0.0.1 -c 'CREATE DATABASE target_number_challenge OWNER tnc;'
   ```

5. Run migrations:

   ```powershell
   php artisan migrate
   ```

6. Start the development server:

   ```powershell
   php artisan serve
   ```

   Visit <http://127.0.0.1:8000> for the home screen. The earlier status page remains at `/status`.

## Screens

| Route | Screen |
| --- | --- |
| `/` | Home — rules panel plus Create Game, Join Game and Play Against Computer actions |
| `/create` | Create Game — host name; the server generates the room code |
| `/join` | Join Game — room code and player name |
| `/username` | Claim your permanent username (first visit) |
| `/computer` | Play Against Computer — solo game and general leaderboard |
| `/lobby?code=ABC123` | Waiting Lobby — room code, players, countdown and results |
| `/settings` | Game Settings — host configuration form saved in the browser |

Screens are HTML/CSS/vanilla JS with no framework and no front-end build step. Create/join/start/submit actions are sent by AJAX to Laravel and stored in PostgreSQL.

## Game engine (server-side)

The engine lives in `app/Games/` and is exposed through two JSON endpoints:

- `POST /api/game/round` — generate a solvable target and private numbers for 2–5 players.
- `POST /api/game/validate` — validate an expression against a player's numbers, the target and the game settings.

Example round request:

```json
{
  "difficulty": "balanced",
  "players": 3,
  "numbers": 4,
  "target_limit": 50,
  "time_limit": 30,
  "operations": ["+", "-", "*", "/"],
  "required_operations": "at_least_two",
  "win_condition": "rounds",
  "win_value": 5
}
```

Example validation request:

```json
{
  "settings": {"numbers": 3, "operations": ["+", "-", "*", "/"], "required_operations": "any"},
  "numbers": [2, 3, 4],
  "target": 20,
  "expression": "(2 + 3) * 4"
}
```

Supported settings:

| Setting | Values |
| --- | --- |
| Difficulty | `easy`, `balanced`, `challenging`, `random` |
| Players | 2–5 |
| Numbers per player | 2–5 |
| Time limit | 10, 15, 30, 45, 60 seconds |
| Target limit | 10, 20, 50, 100 |
| Operations | any non-empty subset of `+`, `-`, `*`, `/` |
| Required operations | `any`, `all`, `at_least_two` |
| Win condition | `score` (5, 10, 15, 20) or `rounds` (3, 5, 10) |

Expressions are parsed by a safe recursive-descent parser — no `eval`. Each available number must be used exactly once; division must be exact. Invalid syntax, unauthorized numbers, disallowed operations, non-integer division and division by zero are rejected with error codes. In multiplayer, a valid calculation that does not equal the target is still accepted so it can compete as the closest answer.

## Multiplayer (polling-based)

Rooms and game state are stored in PostgreSQL. A host creates a room, receives a six-character code and an opaque player token, and shares only the code. Each joining player receives their own token. Tokens are kept in the browser's `sessionStorage` and sent in the `X-Player-Token` header. The state endpoint requires a valid player token; private numbers and in-progress submissions are returned only to the owning player. Write endpoints are throttled.

| Endpoint | Purpose |
| --- | --- |
| `POST /api/rooms` | Create a room (host becomes player 1) |
| `POST /api/rooms/{code}/join` | Join with a room code and name |
| `GET /api/rooms/{code}/state` | Poll players, status, countdown and your private data |
| `POST /api/rooms/{code}/start` | Host starts the game |
| `POST /api/rooms/{code}/submit` | Submit a locked answer |
| `POST /api/rooms/{code}/leave` | Leave a room |
| `POST /api/rooms/{code}/settings` | Host updates settings while waiting (locked during play) |
| `POST /api/rooms/{code}/cancel` | Host cancels the active round |
| `POST /api/rooms/{code}/end` | Host ends the game |
| `GET /api/rooms/{code}/history` | Completed/cancelled round history for room players |
| `POST /api/rooms/{code}/mic` | Turn your lobby microphone status on/off |
| `POST /api/rooms/{code}/signals` | Send a WebRTC voice signal to one room player |
| `GET /api/rooms/{code}/signals?after=0` | Poll voice signals addressed to you |

The UI polls every 2 seconds in the lobby and every 1 second during the game. The countdown is derived from the server's `endsAt` and `serverNow` values, so device clock differences do not change the time limit.

Lifecycle notes:
- A room holds 2–5 players and expires after 2 hours (30 minutes after the game finishes).
- A player is considered connected while polling within 30 seconds; a disconnected host is replaced after 2 minutes.
- At least two connected players are required to start; the game engine generates a solvable target and private numbers for the connected players.
- A submitted answer is locked; further submissions are rejected.
- When time expires, the best result(s) receive points: 2 points for an exact answer, otherwise 1 point for the closest valid answer. All other players receive 0.
- If nobody submits, the round is recorded as cancelled and replayed with the same round number.
- If the best performers tie, both groups receive their points and a tie-break round is played only by the tied players (up to three tie-break attempts; if still tied, they are announced as joint winners).
- The game ends when a player reaches the winning score or when the fixed number of rounds is completed; a highest-score tie after fixed rounds is announced as joint winners.
- Completed and cancelled rounds are saved in `game_rounds` with every player's expression, value, distance, outcome and points.
- After a scored round with no overall winner, a results popup shows every player’s numbers, answer and points. The next round starts only when every active player clicks **Ready** (the host Start button is also gated by all-ready); settings can be changed while waiting. Hosts can cancel/end from the lobby controls.
- Solving uses an expression builder: private number tiles are shown in order, tapping an operator cycles the sign between numbers, tapping two tiles swaps them, and bracket buttons toggle grouping. A live client-side preview mirrors the server calculation and turns red when the total exceeds the current target; the built expression is submitted to the server validator. Free-form typing is not required. A Quit button is available during play.

## Accounts, computer play, leaderboard and voice

- Players may claim a permanent username from the header/`/username` page. Usernames are unique (case-insensitive), 3–20 letters/numbers/underscores, and cannot be changed after claiming. The browser stores an opaque account token in `localStorage`; PostgreSQL stores only its hash.
- Guests can play multiplayer without claiming an account by entering a display name and choosing an avatar colour. Duplicate display names/accounts in the same room are rejected. When an account token is present, the claimed username is used and linked to the room player.
- Browser game settings are used for new rooms. From a lobby, the host can update room settings through `POST /api/rooms/{code}/settings` only while waiting; the server rejects changes during an active round with `settings_locked`.
- Hosts can cancel the active round (`POST /api/rooms/{code}/cancel`) or end the game (`POST /api/rooms/{code}/end`). Completed/cancelled rounds are available to room players at `GET /api/rooms/{code}/history`.
- Friend search on Home (`GET /api/accounts/search?q=`) requires a claimed account and shows matching usernames, computer score, online/in-room status, and a Join button when the friend is waiting in a room.
- Computer play (`/computer`) is a continuous server-side match (`POST /api/computer/matches`) for a claimed account. The player chooses the rules: difficulty (Easy/Medium/Hard/Random), 1–4 computer opponents (human + computers ≤ 5), numbers per player, time limit, target limit, allowed/required operations, and winning score (default 10) or fixed rounds. Each computer’s value and answer time are generated on the server but hidden until it answers/finishes. After each round a results popup shows everyone’s numbers/answers; the player presses **Continue** for the next round (or Quit to abandon the match), and rounds continue until the winning score/rounds complete the match. Exact answers score 2 per round; otherwise beating every computer’s distance scores 1. Finished rounds update the account’s general leaderboard totals.
- Leaderboard: the Home screen has a **Leaderboard** button showing the Top 10 ranked claimed players. `GET /api/leaderboard?limit=10` orders by total general score (computer + multiplayer points for claimed accounts), then total wins, then username. Points are added whenever a claimed player scores in a computer or multiplayer round.
- Voice: the lobby has a compact Mic on/off button. Enabling it requests microphone permission, publishes mic status in room state, and exchanges WebRTC offer/answer/ICE signals through authenticated room endpoints. Voice requires a secure context (HTTPS or localhost) and browser microphone permission.
- Sound effects are generated with WebAudio (no audio files), are off by default, and can be enabled with the header Sound toggle.
- Research records are written for multiplayer and computer rounds in `game_research_records` (game/round IDs, settings JSON, player type/name/avatar, expression, submitted value, distance, exact/best flags, points and outcome). Export requires the `RESEARCH_EXPORT_TOKEN` environment variable and returns CSV from `GET /api/research/records.csv` with header `X-Research-Token`. Records contain no account/player tokens or IP addresses.

## Deployment on Render (prepared, not deployed)

The repository includes a Dockerfile, Apache vhost/entrypoint, `render.yaml`, and `.env.production.example`. No deployment has been performed.

### Required production environment variables

| Variable | Value / source |
| --- | --- |
| `APP_NAME` | `Target Number Challenge` |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_KEY` | Generate locally with `php artisan key:generate --show`; paste only into the Render dashboard. Never commit it |
| `APP_URL` | Your Render service URL, for example `https://target-number-challenge.onrender.com` |
| `LOG_CHANNEL` | `stderr` |
| `LOG_LEVEL` | `warning` |
| `DB_CONNECTION` | `pgsql` |
| `DB_URL` | Supplied by the Blueprint from the managed Render PostgreSQL connection string |
| `DB_SSLMODE` | `require` |
| `SESSION_DRIVER` / `CACHE_STORE` / `QUEUE_CONNECTION` | `database` |
| `SESSION_SECURE_COOKIE` | `true` |
| `RESEARCH_EXPORT_TOKEN` | Optional; set only in Render dashboard to enable CSV research export |

### Deploy steps

1. Commit and push this project to a GitHub repository. Do not commit `.env`; `.gitignore` already excludes it.
2. In Render, create a new Blueprint from the repository and use `render.yaml`. The Blueprint defines one Docker web service and one PostgreSQL 17 database.
3. When prompted, set `APP_URL` and `APP_KEY` only in the Render dashboard.
4. Review the service plan/region in Render before confirming creation.
5. The Docker entrypoint runs `php artisan migrate --force` (with retries) and `php artisan config:cache` before starting Apache. If `APP_KEY` is missing/invalid, the entrypoint generates a temporary runtime key so the site can boot; still set a persistent `APP_KEY` in the Render dashboard for stable cookies/sessions. You can also run the same migration command from the Render Shell.
6. Check `/up`, then test a full two-browser game flow.

`autoDeployTrigger` is set to `off` in `render.yaml`, so review the first deployment manually and enable automatic deploys only when ready.

### Database backup and restore

Take manual backups regularly and store them encrypted outside Render. Set `DATABASE_URL` only in your current local shell from the Render dashboard; never print it, commit it, or paste it into source files.

```powershell
$env:DATABASE_URL = '<Render PostgreSQL connection string>'
& 'C:\Program Files\PostgreSQL\17\bin\pg_dump.exe' $env:DATABASE_URL -Fc -f "target-number-challenge-$(Get-Date -Format yyyyMMdd-HHmmss).dump"
```

Restore to a staging database first and verify it before any production restore:

```powershell
$env:DATABASE_URL = '<staging PostgreSQL connection string>'
& 'C:\Program Files\PostgreSQL\17\bin\pg_restore.exe' --clean --if-exists -d $env:DATABASE_URL 'target-number-challenge-YYYYMMDD-HHMMSS.dump'
```

Backups contain game data; protect and retain them according to your privacy needs.

## Useful checks

```powershell
php artisan about
php artisan db:show
php artisan migrate:status
php artisan route:list
php artisan test
```

## Folder structure

Standard Laravel layout, kept deliberately minimal:

- `app/Accounts/` — username accounts, friend search and leaderboard service
- `app/Games/` — game engine, computer-game service (settings, generation, solver, expression validator, round)
- `app/Multiplayer/` — room service, scoring service and room errors
- `app/Http/` — controllers, including `GameApiController`, `RoomController`, `AccountController` and `ComputerGameController`
- `app/Models/` — `Account`, `ComputerGame`, `Room`, `RoomPlayer`, `RoomSignal`, `GameRound`, `GameResearchRecord`, `User`
- `docker/`, `Dockerfile`, `render.yaml` — Render deployment configuration
- `bootstrap/` — framework bootstrap and cached files
- `config/` — configuration files (database connection is in `config/database.php`)
- `database/` — migrations, factories, seeders
- `public/` — web entry point (`index.php`), `css/app.css`, `js/app.js`, `js/account.js`, `js/sound.js`, `js/expression-builder.js`, `js/multiplayer.js`, `js/computer.js`, `js/voice.js`
- `resources/views/` — Blade views: `layouts/`, `components/`, game screens, username/computer screens, and `welcome.blade.php` (status page)
- `routes/` — `web.php`, `api.php`, `console.php`
- `storage/` — logs, cache, sessions, uploads
- `tests/` — feature and unit tests
- `vendor/` — Composer dependencies (not committed)

Room state, scores and completed round results are stored in PostgreSQL.

## Notes

- `.env` contains local credentials and must never be committed.
- No front-end packages are required; unused Vite/Tailwind skeleton files were removed.
- See `AGENTS.md` for development guidelines.
