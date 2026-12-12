@extends('layouts.download')

@section('title', $title.' · '.$businessName)

@section('content')
<main class="download-shell download-shell-error">
    <header class="download-brand">
        <span class="download-logo-dot" aria-hidden="true"></span>
        <span>{{ $businessName }}</span>
    </header>

    <section class="download-error-card">
        <span class="download-error-icon" aria-hidden="true">!</span>
        <p class="download-error-code">{{ $status }}</p>
        <h1 class="download-title">{{ $title }}</h1>
        <p class="download-subtitle">{{ $message }}</p>
        <a class="btn btn-primary download-main-btn" href="{{ url('/') }}">Kembali ke awal</a>
    </section>

    <p class="download-note">Butuh bantuan? Hubungi operator photobooth.</p>
</main>
@endsection
