<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#14102A">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Admin Photobooth')</title>
    @vite(['resources/css/admin.css'])
</head>
<body class="admin-body admin-body-auth">
    <main class="admin-auth-shell">
        <header class="admin-auth-brand">
            <span class="admin-logo-dot" aria-hidden="true"></span>
            <span>Photobooth Admin</span>
        </header>

        @yield('content')
    </main>
</body>
</html>
