{{--
    Shared error page. Styles are inline and nothing here needs the database or
    the built assets, so it still renders when one of those is what failed.
--}}
@php
    // Portal visitors go home to the portal, everyone else to the app root
    $homeUrl = request()->segment(2) === 'portal' ? url(request()->segment(1) . '/portal') : url('/');

    try {
        $themeKey = 'darkMode:user:' . (auth()->id() ?? 'guest');
    } catch (\Throwable) {
        $themeKey = 'darkMode:user:guest';
    }
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }} · {{ config('app.name') }}</title>
    <style>
        :root { --bg: #f9fafb; --card: #ffffff; --line: #e5e7eb; --text: #111827; --muted: #6b7280; --hover: #f3f4f6; }
        :root.dark { --bg: #030712; --card: #111827; --line: #1f2937; --text: #f9fafb; --muted: #9ca3af; --hover: #1f2937; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            min-height: 100vh; display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 24px;
            background: var(--bg); color: var(--text);
            font-family: Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; line-height: 1.5;
        }
        main { width: 100%; max-width: 440px; background: var(--card); border: 1px solid var(--line); border-radius: 12px; padding: 32px; }
        .code { font-size: 13px; font-weight: 600; color: var(--muted); font-variant-numeric: tabular-nums; }
        h1 { margin-top: 8px; font-size: 20px; font-weight: 600; }
        p { margin-top: 8px; font-size: 14px; color: var(--muted); }
        .actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 24px; }
        .button {
            display: inline-block; padding: 9px 16px; border: 1px solid var(--line); border-radius: 8px;
            background: transparent; color: var(--text); font: inherit; font-size: 14px; font-weight: 500; text-decoration: none; cursor: pointer;
        }
        .button:hover { background: var(--hover); }
        .button.primary { background: #059669; border-color: #059669; color: #fff; }
        .button.primary:hover { background: #047857; }
        .button:focus-visible { outline: 2px solid #10b981; outline-offset: 2px; }
        footer { margin-top: 16px; font-size: 12px; color: var(--muted); }
    </style>
    <script>
        try {
            if (localStorage.getItem(@json($themeKey)) === 'true') document.documentElement.classList.add('dark');
        } catch (e) {}
    </script>
</head>
<body>
    <main>
        <div class="code">Error {{ $code }}</div>
        <h1>{{ $title }}</h1>
        <p>{{ $message }}</p>

        <div class="actions">
            @if(! empty($retry))
                <button type="button" class="button primary" onclick="window.location.reload()">Try again</button>
                <a href="{{ $homeUrl }}" class="button" data-back>Go back</a>
            @else
                <a href="{{ $homeUrl }}" class="button primary" data-back @if(! empty($fresh)) data-fresh @endif>Go back</a>
                <a href="{{ $homeUrl }}" class="button">Go to home</a>
            @endif
        </div>
    </main>
    <footer>{{ config('app.name') }}</footer>

    <script>
        // Without a previous page (a typed or bookmarked address) the link leads home
        document.querySelector('[data-back]').addEventListener('click', function (event) {
            var sameSite = document.referrer.indexOf(window.location.origin + '/') === 0;

            // An expired page must be loaded again, not restored from history with its old token
            if (this.hasAttribute('data-fresh')) {
                if (sameSite) { event.preventDefault(); window.location.assign(document.referrer); }
                return;
            }

            if (window.history.length > 1) { event.preventDefault(); window.history.back(); }
        });
    </script>
</body>
</html>
