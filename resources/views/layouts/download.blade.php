<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#14102A">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Photobooth')</title>
    @vite(['resources/css/download.css', 'resources/js/download.js'])
</head>
<body class="download-body">
    @yield('content')
</body>
</html>
