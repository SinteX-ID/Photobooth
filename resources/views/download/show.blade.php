@extends('layouts.download')

@section('title', 'Unduh foto · '.$businessName)

@section('content')
<main class="download-shell">
    <header class="download-brand">
        <span class="download-logo-dot" aria-hidden="true"></span>
        <span>{{ $businessName }}</span>
    </header>

    <section class="download-heading">
        <p class="download-eyebrow">Foto kamu siap</p>
        <h1 class="download-title">Unduh hasil fotomu</h1>
        <p class="download-subtitle">Simpan foto dan video sesi ini ke galeri ponselmu.</p>
    </section>

    <figure class="download-photo-card">
        <img src="{{ $photoPreviewUrl }}" alt="Foto hasil sesi photobooth">
    </figure>

    <div class="download-success" data-download-status hidden>
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M5 12.5l4.2 4.2L19 7" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
        <span>Unduhan foto dimulai otomatis</span>
    </div>

    <a class="btn btn-primary download-main-btn" href="{{ $photoUrl }}" download data-photo-download>
        Unduh Foto
    </a>

    <p class="download-ios-hint" data-ios-hint hidden>Tahan foto untuk menyimpan ke galeri.</p>

    <button type="button" class="btn btn-ghost download-share-btn" data-share hidden>
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M12 16V4m0 0l-4 4m4-4l4 4M6 13v5a2 2 0 002 2h8a2 2 0 002-2v-5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
        <span>Bagikan tautan</span>
    </button>

    @if($videoStatus !== 'none')
        <section class="download-video-card">
            <div class="download-video-head">
                <span class="download-video-icon" aria-hidden="true">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M8 5.5v13l11-6.5-11-6.5z"/>
                    </svg>
                </span>
                <div>
                    <p class="download-video-title">Video sesi</p>
                    <p class="download-video-meta">
                        @if($videoStatus === 'ready')
                            Siap diunduh
                        @elseif($videoStatus === 'pending')
                            Sedang diproses
                        @else
                            Video gagal diproses
                        @endif
                    </p>
                </div>
            </div>

            @if($videoStatus === 'ready')
                <a class="btn btn-secondary download-video-btn" href="{{ $videoUrl }}" download data-video-download>Unduh Video</a>
            @elseif($videoStatus === 'pending')
                <p class="download-video-note">Video sedang disiapkan. Muat ulang halaman ini beberapa saat lagi.</p>
            @else
                <p class="download-video-note">Video tidak bisa diproses, tetapi foto tetap bisa diunduh.</p>
            @endif
        </section>
    @endif

    <p class="download-expiry">Berlaku sampai <strong>{{ $expiresAt }}</strong></p>
    <p class="download-note">Simpan hasilmu sebelum tautan kedaluwarsa.</p>
</main>
@endsection
