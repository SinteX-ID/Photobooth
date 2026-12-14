<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#14102A">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <title>{{ $title ?? 'Photobooth' }}</title>
    @vite(['resources/css/app.css', 'resources/js/booth/app.js'])
</head>
<body class="booth-body">
    <div class="kiosk-viewport">
        <main class="kiosk-stage" data-kiosk-stage>
            @yield('content')
        </main>
    </div>

    {{-- Kept outside the scaled stage: print sizing must not inherit the kiosk transform. --}}
    @yield('print_layer')
</body>
</html>
