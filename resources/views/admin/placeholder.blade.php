@extends('layouts.admin')

@section('title', $title.' · Admin Photobooth')
@section('eyebrow', 'Admin')
@section('heading', $title)

@section('content')
<section class="admin-placeholder-card">
    <h2 class="admin-placeholder-title">{{ $title }}</h2>
    <p class="admin-placeholder-text">{{ $description }}</p>
    <p class="admin-muted">Halaman ini akan diaktifkan pada fase pengembangan berikutnya.</p>

    <a class="btn btn-secondary btn-sm" href="{{ route('admin.dashboard') }}">Kembali ke dashboard</a>
</section>
@endsection
