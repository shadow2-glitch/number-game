<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }}</title>
    <style>
        :root {
            color-scheme: light dark;
            font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif;
        }

        body {
            margin: 0;
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 2rem;
            background: #f5f5f4;
            color: #1c1917;
        }

        @media (prefers-color-scheme: dark) {
            body { background: #1c1917; color: #f5f5f4; }
        }

        .card {
            width: min(100%, 34rem);
            padding: 2.5rem;
            border: 1px solid #d6d3d1;
            border-radius: 1rem;
            background: #fff;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.06);
        }

        @media (prefers-color-scheme: dark) {
            .card { background: #292524; border-color: #44403c; }
        }

        h1 { margin: 0 0 0.5rem; font-size: 1.75rem; }
        p { margin: 0.35rem 0; line-height: 1.5; }
        .ok { color: #15803d; font-weight: 600; }
        .meta { margin-top: 1.5rem; font-size: 0.85rem; opacity: 0.7; }
    </style>
</head>
<body>
    <main class="card">
        <h1>{{ config('app.name') }}</h1>
        <p>The Laravel application is running.</p>
        <p>Status: <span class="ok">OK</span></p>
        <p class="meta">
            Environment: {{ app()->environment() }} &middot;
            Laravel {{ app()->version() }} &middot;
            PHP {{ PHP_VERSION }}
        </p>
    </main>
</body>
</html>
