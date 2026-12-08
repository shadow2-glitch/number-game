# Development Guidelines — Target Number Challenge

## Current phase

This project has a Laravel/PostgreSQL foundation, responsive UI screens, a server-side engine in `app/Games/`, polling-based multiplayer rooms in `app/Multiplayer/`, optional permanent usernames/accounts and guest display names/avatars in `app/Accounts/`, and solo computer games (1–4 opponents) feeding the general leaderboard. Room/player state, scores, completed round results and structured research records are stored in the database. Scoring is server-authoritative: exact answers earn 2 points, otherwise the closest valid answer(s) earn 1 point; empty rounds replay and tied best performers play tie-break rounds. Account tokens are stored by the browser in `localStorage` (only hashes are stored in PostgreSQL); room player tokens remain in `sessionStorage`. Never expose another player's private numbers or in-progress submissions. Keep all game calculations, validation and scoring on the server; never use `eval` for expressions.

## Environment

- Use PHP **8.2.12** from `C:\xampp\php` (it has `pdo_pgsql`). The default Herd PHP cannot connect to PostgreSQL.
- In every new PowerShell session, prepend:

  ```powershell
  $env:PATH = "C:\xampp\php;$env:PATH"
  ```

- PostgreSQL 17.12 runs as the Windows service `postgresql-x64-17` on `127.0.0.1:5432`.
- Database: `target_number_challenge`; role: `tnc`. Credentials are in `.env`.
- Render files (`Dockerfile`, `docker/`, `render.yaml`) are prepared but the app has **not** been deployed. Do not deploy without approval. Production secrets (`APP_KEY`, `DB_URL`) belong only in the Render dashboard/environment, never in source files.

## Working rules

1. **Inspect before changing.** Read existing files and current git status before editing. Never delete or overwrite unrelated work.
2. **Keep the structure clean.** Follow standard Laravel conventions:
   - routes → `routes/web.php`, `routes/api.php`
   - controllers → `app/Http/Controllers`
   - models → `app/Models`
   - validation → `app/Http/Requests`
   - schema changes → `database/migrations` (never edit an applied migration)
   - views → `resources/views`
   - tests → `tests/Feature` and `tests/Unit`
3. **No unnecessary packages.** Do not add Composer or npm dependencies without approval. The standard Laravel skeleton is enough for now.
4. **Configuration.** Read settings from `config/` and `.env`. Never hard-code credentials. Never commit `.env`; update `.env.example` when adding settings.
5. **Database.** Use migrations and Eloquent. Use transactions for multi-step writes. Test with `php artisan migrate` on the local PostgreSQL database.
6. **Security.** Validate all input, authorize actions, use parameterised Eloquent/query builder calls, and keep `APP_DEBUG=true` only in local development.
7. **Style.** Follow PSR-12 / Laravel conventions. `vendor/bin/pint` is available for formatting.
8. **Verify your work.** Run the relevant checks (`php artisan test`, `php artisan route:list`, `php artisan db:show`) and report what you changed and how you tested it.
9. **Scope.** Make the smallest change that satisfies the request. If a task is ambiguous or would change the project direction, ask first.

## Documentation

Keep `README.md` accurate when setup steps, database settings, or folder conventions change.
