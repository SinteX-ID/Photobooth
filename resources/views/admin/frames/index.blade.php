@extends('layouts.admin')

@section('title', 'Frame · Admin Photobooth')
@section('eyebrow', 'Aset booth')
@section('heading', 'Frame')

@section('content')
<div class="admin-section-stack">
    <section class="admin-card">
        <header class="admin-card-head">
            <div>
                <h2 class="admin-card-title">Unggah overlay baru</h2>
                <p class="admin-help">PNG 1200x1800 dengan lubang transparan di tengah setiap slot. Frame baru
                    ditambahkan sebagai nonaktif: periksa posisi slot, lalu aktifkan.</p>
            </div>
        </header>

        <form class="admin-form admin-form-grid" method="POST" action="{{ route('admin.frames.store') }}"
              enctype="multipart/form-data" novalidate data-frame-upload>
            @csrf

            <label class="admin-field" for="name">
                <span class="admin-field-label">Nama frame</span>
                <input id="name" type="text" name="name" value="{{ old('name') }}" maxlength="60" required
                       @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                @error('name')
                    <span class="admin-field-error" id="name-error">{{ $message }}</span>
                @enderror
            </label>

            <label class="admin-field" for="photo_mode">
                <span class="admin-field-label">Mode foto</span>
                <select id="photo_mode" name="photo_mode" required
                        @error('photo_mode') aria-invalid="true" aria-describedby="photo_mode-error" @enderror>
                    <option value="both" @selected(old('photo_mode', 'both') === 'both')>4 dan 8 foto</option>
                    <option value="4" @selected(old('photo_mode') === '4')>Hanya 4 foto</option>
                    <option value="8" @selected(old('photo_mode') === '8')>Hanya 8 foto</option>
                </select>
                @error('photo_mode')
                    <span class="admin-field-error" id="photo_mode-error">{{ $message }}</span>
                @enderror
            </label>

            <label class="admin-field admin-field-wide" for="overlay">
                <span class="admin-field-label">Overlay (PNG 1200x1800)</span>
                <input id="overlay" type="file" name="overlay" accept="image/png" required
                       data-slot-input
                       @error('overlay') aria-invalid="true" aria-describedby="overlay-error" @enderror>
                @error('overlay')
                    <span class="admin-field-error" id="overlay-error">{{ $message }}</span>
                @enderror
            </label>

            <div class="admin-slot-checker" data-slot-checker hidden aria-live="polite">
                <p class="admin-field-label">Pemeriksaan slot</p>
                <canvas class="admin-slot-canvas" width="1200" height="1800" data-slot-canvas></canvas>
                <ul class="admin-slot-status" data-slot-status></ul>
                <p class="admin-help">Kotak bernomor adalah posisi slot standar. Titik tengah setiap slot harus
                    transparan dan isi foto harus terlihat di dalam kotak.</p>
            </div>

            <div class="admin-form-actions">
                <button type="submit" class="btn btn-primary admin-submit">Unggah frame</button>
            </div>
        </form>
    </section>

    <section class="admin-card">
        <header class="admin-card-head">
            <div>
                <h2 class="admin-card-title">Daftar frame</h2>
                <p class="admin-help">{{ $frames->count() }} frame &middot; {{ $activeCount }} aktif.
                    Geser kartu atau pakai tombol panah untuk mengubah urutan.</p>
            </div>
        </header>

        @if ($frames->isEmpty())
            <p class="admin-empty">Belum ada frame. Unggah overlay pertama di atas.</p>
        @else
            <ol class="admin-frame-list" data-frame-list
                data-reorder-url="{{ route('admin.frames.reorder') }}">
                @foreach ($frames as $frame)
                    <li class="admin-frame-row" draggable="true" data-frame-id="{{ $frame->id }}">
                        <div class="admin-frame-sort">
                            <span class="admin-drag-handle" aria-hidden="true" title="Geser untuk mengurutkan">⠿</span>
                            <div class="admin-frame-order">
                                <button type="button" class="admin-icon-btn" data-move="up"
                                        aria-label="Naikkan {{ $frame->name }}">&uarr;</button>
                                <button type="button" class="admin-icon-btn" data-move="down"
                                        aria-label="Turunkan {{ $frame->name }}">&darr;</button>
                            </div>
                        </div>

                        <div class="admin-frame-thumb">
                            <img src="{{ asset($frame->overlay_path) }}" alt="Pratinjau {{ $frame->name }}"
                                 loading="lazy" decoding="async">
                        </div>

                        <div class="admin-frame-meta">
                            <p class="admin-frame-name">{{ $frame->name }}</p>
                            <p class="admin-frame-sub">
                                <span class="admin-chip">{{ $frame->photo_mode === 'both' ? '4 & 8 foto' : $frame->photo_mode.' foto' }}</span>
                                <span class="admin-chip admin-chip-muted" data-frame-sort-label>Urutan {{ $frame->sort_order }}</span>
                                <span class="admin-chip {{ $frame->is_active ? 'admin-chip-success' : 'admin-chip-muted' }}">
                                    {{ $frame->is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </p>
                            <p class="admin-frame-file">{{ $frame->overlay_path }}</p>
                        </div>

                        <div class="admin-frame-actions">
                            <button type="button" class="btn btn-ghost btn-sm" data-check-frame
                                    data-overlay-src="{{ asset($frame->overlay_path) }}"
                                    data-frame-name="{{ $frame->name }}">Cek slot</button>

                            <form method="POST" action="{{ route('admin.frames.active', $frame) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="is_active" value="{{ $frame->is_active ? '0' : '1' }}">
                                <button type="submit" class="btn btn-secondary btn-sm">
                                    {{ $frame->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                </button>
                            </form>

                            <form method="POST" action="{{ route('admin.frames.destroy', $frame) }}"
                                  data-confirm="Hapus frame &quot;{{ $frame->name }}&quot;? File overlay ikut dihapus.">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                            </form>
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif
    </section>
</div>

<dialog class="admin-modal" data-slot-modal aria-labelledby="slot-modal-title">
    <header class="admin-modal-head">
        <h2 class="admin-modal-title" id="slot-modal-title" data-slot-modal-title>Pemeriksaan slot</h2>
        <button type="button" class="btn btn-ghost btn-sm" data-slot-close>Tutup</button>
    </header>
    <canvas class="admin-slot-canvas" width="1200" height="1800" data-slot-canvas></canvas>
    <ul class="admin-slot-status" data-slot-status></ul>
</dialog>

<script type="application/json" data-slot-layout>@json(['slots' => $slots, 'canvas' => ['width' => 1200, 'height' => 1800]])</script>
@endsection
