@extends('layouts.admin-auth')

@section('title', 'Masuk · Admin Photobooth')

@section('content')
<section class="admin-auth-card">
    <p class="admin-eyebrow">Panel admin</p>
    <h1 class="admin-auth-title">Masuk ke dashboard</h1>
    <p class="admin-auth-subtitle">Gunakan email dan kata sandi admin photobooth.</p>

    @if (session('status'))
        <p class="admin-flash" role="status">{{ session('status') }}</p>
    @endif

    <form class="admin-form" method="POST" action="{{ route('admin.login.store') }}" novalidate>
        @csrf

        <label class="admin-field" for="email">
            <span class="admin-field-label">Email</span>
            <input id="email" type="email" name="email" value="{{ old('email') }}"
                   autocomplete="username" inputmode="email" required autofocus
                   @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
            @error('email')
                <span class="admin-field-error" id="email-error">{{ $message }}</span>
            @enderror
        </label>

        <label class="admin-field" for="password">
            <span class="admin-field-label">Kata sandi</span>
            <input id="password" type="password" name="password"
                   autocomplete="current-password" required
                   @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
            @error('password')
                <span class="admin-field-error" id="password-error">{{ $message }}</span>
            @enderror
        </label>

        <button type="submit" class="btn btn-primary admin-submit">Masuk</button>
    </form>
</section>

<p class="admin-auth-note">Hanya untuk operator. Halaman booth tetap bisa diakses tanpa login.</p>
@endsection
