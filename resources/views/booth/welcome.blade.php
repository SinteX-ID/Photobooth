@extends('layouts.booth')

@section('content')
<div class="screen welcome-screen">
    <div class="welcome-brand">
        <div class="welcome-logo">
            <span class="welcome-logo-dot" aria-hidden="true"></span>
            <span>Photobooth</span>
        </div>

        <p class="welcome-subtitle">Abadikan momen seru kamu</p>
        <h1 class="display">Photobooth siap</h1>
        <p class="body-l text-muted">Sentuh tombol di bawah untuk mulai.</p>
    </div>

    <div class="welcome-actions">
        <button type="button" class="btn btn-primary" aria-label="Mulai">
            Mulai
        </button>

        <div class="step-dots" aria-label="Langkah 1 dari 5">
            <span class="step-dot is-active"></span>
            <span class="step-dot"></span>
            <span class="step-dot"></span>
            <span class="step-dot"></span>
            <span class="step-dot"></span>
        </div>

        <p class="welcome-note">Layar sentuh siap digunakan.</p>
    </div>
</div>
@endsection
