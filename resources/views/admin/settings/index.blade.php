@extends('layouts.admin')

@section('title', 'Pengaturan · Admin Photobooth')
@section('eyebrow', 'Konfigurasi')
@section('heading', 'Pengaturan')

@section('content')
<form class="admin-section-stack" method="POST" action="{{ route('admin.settings.update') }}"
      enctype="multipart/form-data" novalidate>
    @csrf
    @method('PUT')

    <section class="admin-card">
        <header class="admin-card-head">
            <div>
                <h2 class="admin-card-title">Booth</h2>
                <p class="admin-help">Dipakai langsung oleh kiosk setelah halaman ini disimpan.</p>
            </div>
        </header>

        <div class="admin-form admin-form-grid">
            <label class="admin-field admin-field-wide" for="business_name">
                <span class="admin-field-label">Nama usaha</span>
                <input id="business_name" type="text" name="business_name" maxlength="80" required
                       value="{{ old('business_name', $values['business_name']) }}"
                       @error('business_name') aria-invalid="true" aria-describedby="business_name-error" @enderror>
                @error('business_name')
                    <span class="admin-field-error" id="business_name-error">{{ $message }}</span>
                @enderror
            </label>

            <label class="admin-field" for="countdown_seconds">
                <span class="admin-field-label">Hitung mundur (detik)</span>
                <input id="countdown_seconds" type="number" name="countdown_seconds" min="1" max="10" step="1" required
                       value="{{ old('countdown_seconds', $values['countdown_seconds']) }}"
                       @error('countdown_seconds') aria-invalid="true" aria-describedby="countdown_seconds-error" @enderror>
                <span class="admin-help">Antara 1 dan 10 detik.</span>
                @error('countdown_seconds')
                    <span class="admin-field-error" id="countdown_seconds-error">{{ $message }}</span>
                @enderror
            </label>

            <label class="admin-field" for="video_max_seconds">
                <span class="admin-field-label">Durasi video maksimal (detik)</span>
                <input id="video_max_seconds" type="number" name="video_max_seconds" min="1" max="15" step="1" required
                       value="{{ old('video_max_seconds', $values['video_max_seconds']) }}"
                       @error('video_max_seconds') aria-invalid="true" aria-describedby="video_max_seconds-error" @enderror>
                <span class="admin-help">Antara 1 dan 15 detik.</span>
                @error('video_max_seconds')
                    <span class="admin-field-error" id="video_max_seconds-error">{{ $message }}</span>
                @enderror
            </label>
        </div>

        <div class="admin-toggle-grid">
            <input type="hidden" name="video_enabled" value="0">
            <label class="admin-checkbox">
                <input type="checkbox" name="video_enabled" value="1"
                       @checked((bool) old('video_enabled', $values['video_enabled']))>
                <span>Rekam video sesi</span>
            </label>

            <input type="hidden" name="video_audio" value="0">
            <label class="admin-checkbox">
                <input type="checkbox" name="video_audio" value="1"
                       @checked((bool) old('video_audio', $values['video_audio']))>
                <span>Rekam audio bersama video</span>
            </label>

            <input type="hidden" name="review_before_print" value="0">
            <label class="admin-checkbox">
                <input type="checkbox" name="review_before_print" value="1"
                       @checked((bool) old('review_before_print', $values['review_before_print']))>
                <span>Tampilkan pratinjau sebelum cetak</span>
            </label>

            <input type="hidden" name="require_voucher" value="0">
            <label class="admin-checkbox">
                <input type="checkbox" name="require_voucher" value="1"
                       @checked((bool) old('require_voucher', $values['require_voucher']))>
                <span>Wajibkan kode voucher</span>
            </label>
        </div>
    </section>

    <section class="admin-card">
        <header class="admin-card-head">
            <div>
                <h2 class="admin-card-title">Cetak</h2>
                <p class="admin-help">Nilai awal untuk layar hasil.</p>
            </div>
        </header>

        <div class="admin-form admin-form-grid">
            <label class="admin-field" for="print_copies_default">
                <span class="admin-field-label">Jumlah salinan default</span>
                <input id="print_copies_default" type="number" name="print_copies_default" min="1" max="4" step="1" required
                       value="{{ old('print_copies_default', $values['print_copies_default']) }}"
                       @error('print_copies_default') aria-invalid="true" aria-describedby="print_copies_default-error" @enderror>
                <span class="admin-help">Antara 1 dan 4 salinan.</span>
                @error('print_copies_default')
                    <span class="admin-field-error" id="print_copies_default-error">{{ $message }}</span>
                @enderror
            </label>
        </div>

        <div class="admin-toggle-grid">
            <input type="hidden" name="print_two_up" value="0">
            <label class="admin-checkbox">
                <input type="checkbox" name="print_two_up" value="1"
                       @checked((bool) old('print_two_up', $values['print_two_up']))>
                <span>Cetak dua kolom dalam satu lembar</span>
            </label>
        </div>
    </section>

    <section class="admin-card">
        <header class="admin-card-head">
            <div>
                <h2 class="admin-card-title">Publik &amp; logo</h2>
                <p class="admin-help">Alamat publik dipakai untuk membuat tautan unduhan di layar hasil.</p>
            </div>
        </header>

        <div class="admin-form admin-form-grid">
            <label class="admin-field admin-field-wide" for="public_base_url">
                <span class="admin-field-label">Alamat publik booth (opsional)</span>
                <input id="public_base_url" type="url" name="public_base_url" maxlength="255"
                       placeholder="https://photobooth.contoh.id"
                       value="{{ old('public_base_url', $values['public_base_url']) }}"
                       @error('public_base_url') aria-invalid="true" aria-describedby="public_base_url-error" @enderror>
                <span class="admin-help">Kosongkan untuk memakai alamat host saat ini.</span>
                @error('public_base_url')
                    <span class="admin-field-error" id="public_base_url-error">{{ $message }}</span>
                @enderror
            </label>

            <div class="admin-field admin-field-wide">
                <label class="admin-field-label" for="logo">Logo usaha</label>

                @if ($logoUrl)
                    <div class="admin-logo-preview">
                        <img src="{{ $logoUrl }}" alt="Logo saat ini" decoding="async">
                    </div>
                @else
                    <p class="admin-help">Belum ada logo. Logo tampil di layar sambutan booth.</p>
                @endif

                <input id="logo" type="file" name="logo" accept="image/png,image/jpeg,image/webp"
                       @error('logo') aria-invalid="true" aria-describedby="logo-error" @enderror>
                <span class="admin-help">PNG, JPG, atau WebP maksimal 2 MB. Gambar diperkecil otomatis.</span>
                @error('logo')
                    <span class="admin-field-error" id="logo-error">{{ $message }}</span>
                @enderror

                @if ($logoUrl)
                    <input type="hidden" name="logo_remove" value="0">
                    <label class="admin-checkbox">
                        <input type="checkbox" name="logo_remove" value="1"
                               @checked((bool) old('logo_remove'))>
                        <span>Hapus logo saat menyimpan</span>
                    </label>
                @endif
            </div>
        </div>
    </section>

    <section class="admin-card">
        <header class="admin-card-head">
            <div>
                <h2 class="admin-card-title">PIN operator</h2>
                <p class="admin-help">Hanya disimpan sebagai hash. Kosongkan untuk mempertahankan PIN saat ini.</p>
            </div>
        </header>

        <p class="admin-chip {{ $hasPin ? 'admin-chip-success' : 'admin-chip-muted' }}">
            {{ $hasPin ? 'PIN sudah diatur' : 'PIN belum diatur' }}
        </p>

        <div class="admin-form admin-form-grid">
            <label class="admin-field" for="operator_pin">
                <span class="admin-field-label">PIN baru (4–8 angka)</span>
                <input id="operator_pin" type="password" name="operator_pin" inputmode="numeric"
                       autocomplete="new-password" minlength="4" maxlength="8" pattern="[0-9]*"
                       @error('operator_pin') aria-invalid="true" aria-describedby="operator_pin-error" @enderror>
                @error('operator_pin')
                    <span class="admin-field-error" id="operator_pin-error">{{ $message }}</span>
                @enderror
            </label>

            <label class="admin-field" for="operator_pin_confirmation">
                <span class="admin-field-label">Ulangi PIN baru</span>
                <input id="operator_pin_confirmation" type="password" name="operator_pin_confirmation"
                       inputmode="numeric" autocomplete="new-password" minlength="4" maxlength="8" pattern="[0-9]*">
            </label>
        </div>

        @if ($hasPin)
            <div class="admin-toggle-grid">
                <input type="hidden" name="operator_pin_remove" value="0">
                <label class="admin-checkbox">
                    <input type="checkbox" name="operator_pin_remove" value="1"
                           @checked((bool) old('operator_pin_remove'))>
                    <span>Hapus PIN operator saat menyimpan</span>
                </label>
            </div>
        @endif
    </section>

    <div class="admin-form-actions">
        <button type="submit" class="btn btn-primary admin-submit">Simpan pengaturan</button>
    </div>
</form>
@endsection
