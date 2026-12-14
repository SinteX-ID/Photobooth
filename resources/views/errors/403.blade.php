@extends('layouts.admin-auth')

@section('title', 'Akses ditolak · Admin Photobooth')

@section('content')
<section class="admin-auth-card admin-auth-card-error">
    <p class="admin-eyebrow">403</p>
    <h1 class="admin-auth-title">Akses ditolak</h1>
    <p class="admin-auth-subtitle">Akun Anda tidak memiliki akses ke panel admin. Hubungi pemilik photobooth bila ini keliru.</p>

    <a class="btn btn-primary admin-submit" href="{{ url('/') }}">Kembali ke booth</a>
</section>
@endsection
