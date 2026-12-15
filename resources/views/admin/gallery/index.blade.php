@extends('layouts.admin')

@section('title', 'Galeri · Admin Photobooth')
@section('eyebrow', 'Arsip sesi')
@section('heading', 'Galeri')

@section('content')
<div class="admin-section-stack">
    <section class="admin-card">
        <form class="admin-toolbar" method="GET" action="{{ route('admin.gallery.index') }}" novalidate>
            <label class="admin-field" for="from">
                <span class="admin-field-label">Dari tanggal</span>
                <input id="from" type="date" name="from" value="{{ $from }}"
                       @error('from') aria-invalid="true" @enderror>
            </label>

            <label class="admin-field" for="to">
                <span class="admin-field-label">Sampai tanggal</span>
                <input id="to" type="date" name="to" value="{{ $to }}"
                       @error('to') aria-invalid="true" @enderror>
            </label>

            <div class="admin-toolbar-actions">
                <button type="submit" class="btn btn-secondary btn-sm">Terapkan filter</button>
                @if ($from || $to)
                    <a class="btn btn-ghost btn-sm" href="{{ route('admin.gallery.index') }}">Reset</a>
                @endif
            </div>
        </form>

        <p class="admin-help">{{ number_format($sessions->total(), 0, ',', '.') }} sesi tersimpan.
            Unduhan di bawah dihitung dari pengunjung, bukan dari panel ini.</p>
    </section>

    @if ($sessions->isEmpty())
        <section class="admin-card">
            <p class="admin-empty">Tidak ada sesi pada rentang tanggal ini.</p>
        </section>
    @else
        <form id="gallery-bulk-form" method="POST" action="{{ route('admin.gallery.destroy-many') }}"
              data-confirm="Hapus semua sesi yang dipilih? Foto dan video ikut terhapus.">
            @csrf
            @method('DELETE')
            <div class="admin-gallery-bar">
                <label class="admin-checkbox">
                    <input type="checkbox" data-gallery-select-all>
                    <span>Pilih semua di halaman ini</span>
                </label>
                <button type="submit" class="btn btn-danger btn-sm">Hapus terpilih</button>
            </div>

            <ul class="admin-gallery-grid">
                @foreach ($sessions as $session)
                    <li class="admin-gallery-card">
                        <label class="admin-gallery-check">
                            <input type="checkbox" name="ids[]" value="{{ $session->id }}"
                                   aria-label="Pilih sesi {{ $session->code }}" data-gallery-checkbox>
                        </label>

                        <a class="admin-gallery-thumb" href="{{ route('admin.gallery.show', $session) }}">
                            <img src="{{ route('admin.gallery.thumbnail', $session) }}"
                                 alt="Sesi {{ $session->code }}" loading="lazy" decoding="async">
                        </a>

                        <div class="admin-gallery-body">
                            <p class="admin-gallery-code">{{ $session->code }}</p>
                            <p class="admin-gallery-time">{{ $session->created_at?->translatedFormat('d M Y H:i') ?? '—' }}</p>
                            <p class="admin-gallery-chips">
                                <span class="admin-chip">{{ $session->photo_mode }} foto</span>
                                @if ($session->frame)
                                    <span class="admin-chip admin-chip-muted">{{ $session->frame->name }}</span>
                                @endif
                                @if ($session->expires_at !== null && $session->expires_at->isPast())
                                    <span class="admin-chip admin-chip-danger">Kedaluwarsa</span>
                                @endif
                            </p>
                            <dl class="admin-gallery-stats">
                                <div>
                                    <dt>Unduhan</dt>
                                    <dd>{{ $session->photo_downloads }} foto / {{ $session->video_downloads }} video</dd>
                                </div>
                                <div>
                                    <dt>Cetak</dt>
                                    <dd>{{ $session->print_count }} lembar</dd>
                                </div>
                                <div>
                                    <dt>Kedaluwarsa</dt>
                                    <dd>{{ $session->expires_at?->translatedFormat('d M Y H:i') ?? '—' }}</dd>
                                </div>
                            </dl>
                            @if ($session->device_id)
                                <p class="admin-gallery-device">Perangkat: {{ $session->device_id }}</p>
                            @endif
                        </div>

                        <div class="admin-gallery-actions">
                            <a class="btn btn-secondary btn-sm" href="{{ route('admin.gallery.show', $session) }}">Lihat</a>
                        </div>
                    </li>
                @endforeach
            </ul>
        </form>

        {{ $sessions->links('admin.partials.pagination') }}
    @endif
</div>
@endsection
