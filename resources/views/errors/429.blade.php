@extends('layouts.admin-auth')

@section('title', 'Terlalu banyak percobaan · Admin Photobooth')

@php
    $retryAfter = isset($exception) && method_exists($exception, 'getHeaders')
        ? ($exception->getHeaders()['Retry-After'] ?? null)
        : null;
@endphp

@section('content')
<section class="admin-auth-card admin-auth-card-error">
    <p class="admin-eyebrow">429</p>
    <h1 class="admin-auth-title">Terlalu banyak percobaan</h1>
    <p class="admin-auth-subtitle">
        Percobaan masuk dibatasi 5 kali per menit. Mohon tunggu
        @if ($retryAfter !== null)
            {{ $retryAfter }} detik
        @else
            sebentar
        @endif
        lalu coba lagi.
    </p>

    <a class="btn btn-primary admin-submit" href="{{ route('admin.login') }}">Kembali ke halaman masuk</a>
</section>
@endsection
