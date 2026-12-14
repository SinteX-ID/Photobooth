<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#14102A">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Admin Photobooth')</title>
    @vite(['resources/css/admin.css', 'resources/js/admin.js'])
</head>
<body class="admin-body">
    <div class="admin-shell">
        <aside class="admin-sidebar">
            <a class="admin-brand" href="{{ route('admin.dashboard') }}">
                <span class="admin-logo-dot" aria-hidden="true"></span>
                <span>Photobooth Admin</span>
            </a>

            <nav class="admin-nav" aria-label="Navigasi admin">
                <a class="admin-nav-link {{ request()->routeIs('admin.dashboard') ? 'is-active' : '' }}"
                   href="{{ route('admin.dashboard') }}"
                   @if (request()->routeIs('admin.dashboard')) aria-current="page" @endif>Dashboard</a>
                <a class="admin-nav-link {{ request()->routeIs('admin.frames.*') ? 'is-active' : '' }}"
                   href="{{ route('admin.frames.index') }}"
                   @if (request()->routeIs('admin.frames.*')) aria-current="page" @endif>Frame</a>
                <a class="admin-nav-link {{ request()->routeIs('admin.gallery.*') ? 'is-active' : '' }}"
                   href="{{ route('admin.gallery.index') }}"
                   @if (request()->routeIs('admin.gallery.*')) aria-current="page" @endif>Galeri</a>
                <a class="admin-nav-link {{ request()->routeIs('admin.vouchers.*') ? 'is-active' : '' }}"
                   href="{{ route('admin.vouchers.index') }}"
                   @if (request()->routeIs('admin.vouchers.*')) aria-current="page" @endif>Voucher</a>
                <a class="admin-nav-link {{ request()->routeIs('admin.settings.*') ? 'is-active' : '' }}"
                   href="{{ route('admin.settings.index') }}"
                   @if (request()->routeIs('admin.settings.*')) aria-current="page" @endif>Pengaturan</a>
            </nav>

            <div class="admin-sidebar-footer">
                <p class="admin-user-email" title="{{ auth()->user()->email }}">{{ auth()->user()->email }}</p>
                <form method="POST" action="{{ route('admin.logout') }}">
                    @csrf
                    <button type="submit" class="btn btn-ghost btn-sm admin-logout-btn">Keluar</button>
                </form>
            </div>
        </aside>

        <div class="admin-main">
            <header class="admin-topbar">
                <div>
                    <p class="admin-eyebrow">@yield('eyebrow', 'Admin')</p>
                    <h1 class="admin-page-title">@yield('heading', 'Dashboard')</h1>
                </div>
                <a class="btn btn-secondary btn-sm admin-booth-link"
                   href="{{ route('booth.welcome') }}" target="_blank" rel="noopener">Buka booth</a>
            </header>

            @if (session('status'))
                <p class="admin-flash" role="status">{{ session('status') }}</p>
            @endif

            @yield('content')
        </div>
    </div>
</body>
</html>
