@extends('layouts.admin')

@section('title', 'Sesi '.$session->code.' · Admin Photobooth')
@section('eyebrow', 'Detail sesi')
@section('heading', 'Sesi '.$session->code)

@section('content')
<div class="admin-section-stack">
    <p class="admin-muted">
        <a class="admin-link" href="{{ route('admin.gallery.index') }}">&larr; Kembali ke galeri</a>
    </p>

    <div class="admin-detail-grid">
        <section class="admin-card">
            <header class="admin-card-head">
                <h2 class="admin-card-title">Hasil foto</h2>
                @if ($expired)
                    <span class="admin-chip admin-chip-danger">Kedaluwarsa</span>
                @endif
            </header>

            @if ($hasPhoto)
                <a class="admin-detail-photo" href="{{ route('admin.gallery.photo', $session) }}"
                   target="_blank" rel="noopener">
                    <img src="{{ route('admin.gallery.photo', $session) }}" alt="Hasil foto sesi {{ $session->code }}"
                         decoding="async">
                </a>
            @else
                <p class="admin-empty">File foto tidak ditemukan di penyimpanan.</p>
            @endif

            @if ($hasVideo)
                <div class="admin-detail-video">
                    <p class="admin-field-label">Video sesi</p>
                    <video controls preload="metadata"
                           src="{{ route('admin.gallery.video', $session) }}"></video>
                </div>
            @endif
        </section>

        <section class="admin-card">
            <header class="admin-card-head">
                <h2 class="admin-card-title">Rincian</h2>
            </header>

            <dl class="admin-detail-list">
                <div>
                    <dt>Kode</dt>
                    <dd>{{ $session->code }}</dd>
                </div>
                <div>
                    <dt>Dibuat</dt>
                    <dd>{{ $session->created_at?->translatedFormat('d M Y H:i:s') ?? '—' }}</dd>
                </div>
                <div>
                    <dt>Kedaluwarsa</dt>
                    <dd>{{ $session->expires_at?->translatedFormat('d M Y H:i') ?? '—' }}</dd>
                </div>
                <div>
                    <dt>Mode foto</dt>
                    <dd>{{ $session->photo_mode }} foto</dd>
                </div>
                <div>
                    <dt>Frame</dt>
                    <dd>{{ $session->frame?->name ?? 'Frame sudah dihapus' }}</dd>
                </div>
                <div>
                    <dt>Perangkat</dt>
                    <dd>{{ $session->device_id ?: '—' }}</dd>
                </div>
                <div>
                    <dt>Unduhan pengunjung</dt>
                    <dd>{{ $session->photo_downloads }} foto / {{ $session->video_downloads }} video</dd>
                </div>
                <div>
                    <dt>Cetak</dt>
                    <dd>{{ $session->print_count }} lembar</dd>
                </div>
            </dl>

            <div class="admin-detail-actions">
                @if ($hasPhoto)
                    <a class="btn btn-secondary btn-sm"
                       href="{{ route('admin.gallery.download', ['session' => $session, 'type' => 'photo']) }}">Unduh foto</a>
                @endif

                @if ($hasVideo)
                    <a class="btn btn-secondary btn-sm"
                       href="{{ route('admin.gallery.download', ['session' => $session, 'type' => 'video']) }}">Unduh video</a>
                @endif
            </div>

            <form class="admin-detail-actions" method="POST" action="{{ route('admin.gallery.destroy', $session) }}"
                  data-confirm="Hapus sesi {{ $session->code }}? Foto dan video ikut terhapus.">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-danger btn-sm">Hapus sesi</button>
            </form>
        </section>
    </div>
</div>
@endsection
