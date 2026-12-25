<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#153d35">
        @viteReactRefresh
        @vite('resources/js/app.tsx')
        @inertiaHead
    </head>
    <body>
        @if(app()->environment("demo"))
        <a href="/demo" style="display:block;text-align:center;padding:9px;background:#153d35;color:#fff9ed;font:14px system-ui">← Tur Villora · {{ session("day") }} Juli · Ganti peran</a>
        @endif
        @inertia
    </body>
</html>
