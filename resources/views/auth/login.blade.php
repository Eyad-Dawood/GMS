<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name', 'Laravel') }} - Sign In</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 1.5rem;
            font-family: ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: #f8fafc;
            color: #0f172a;
        }
        .card {
            width: 100%;
            max-width: 24rem;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 0.75rem;
            padding: 2rem;
            box-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.08);
        }
        h1 {
            margin: 0 0 0.25rem;
            font-size: 1.25rem;
            font-weight: 600;
        }
        .subtitle {
            margin: 0 0 1.5rem;
            font-size: 0.875rem;
            color: #64748b;
        }
        .field {
            margin-bottom: 1rem;
        }
        label {
            display: block;
            margin-bottom: 0.375rem;
            font-size: 0.875rem;
            font-weight: 500;
            color: #334155;
        }
        input[type="email"],
        input[type="password"] {
            width: 100%;
            padding: 0.625rem 0.75rem;
            border: 1px solid #cbd5e1;
            border-radius: 0.5rem;
            font-size: 0.875rem;
            color: #0f172a;
            background: #ffffff;
        }
        input[type="email"]:focus,
        input[type="password"]:focus {
            outline: 2px solid #6366f1;
            outline-offset: -1px;
            border-color: #6366f1;
        }
        .checkbox-row {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 1.25rem;
            font-size: 0.875rem;
            color: #475569;
        }
        .checkbox-row label {
            margin: 0;
            font-weight: 400;
            cursor: pointer;
        }
        .error {
            margin-top: 0.375rem;
            font-size: 0.8125rem;
            color: #dc2626;
        }
        button {
            width: 100%;
            padding: 0.625rem 1rem;
            border: 0;
            border-radius: 0.5rem;
            background: #0f172a;
            color: #ffffff;
            font-size: 0.875rem;
            font-weight: 600;
            cursor: pointer;
        }
        button:hover {
            background: #1e293b;
        }
    </style>
</head>
<body>
    <main class="card">
        <h1>{{ config('app.name', 'Laravel') }}</h1>
        <p class="subtitle">Sign in to access the dashboard</p>

        <form method="POST" action="{{ route('login.attempt') }}">
            @csrf

            <div class="field">
                <label for="email">Email</label>
                <input
                    id="email"
                    name="email"
                    type="email"
                    value="{{ old('email') }}"
                    required
                    autofocus
                    autocomplete="email"
                >
                @error('email')
                    <div class="error">{{ $message }}</div>
                @enderror
            </div>

            <div class="field">
                <label for="password">Password</label>
                <input
                    id="password"
                    name="password"
                    type="password"
                    required
                    autocomplete="current-password"
                >
                @error('password')
                    <div class="error">{{ $message }}</div>
                @enderror
            </div>

            <div class="checkbox-row">
                <input id="remember" name="remember" type="checkbox" value="1" {{ old('remember') ? 'checked' : '' }}>
                <label for="remember">Remember me</label>
            </div>

            <button type="submit">Sign in</button>
        </form>
    </main>
</body>
</html>
