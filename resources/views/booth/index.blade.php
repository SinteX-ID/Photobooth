@extends('layouts.booth')

@section('content')
<div class="app-root" id="boothApp">
    {{-- Screen 1: Welcome --}}
    <section class="screen screen-welcome is-active" data-screen="welcome">
        <div class="welcome-hero">
            <div class="welcome-brandmark">
                <span class="welcome-logo-dot" aria-hidden="true"></span>
                <img class="welcome-logo-img" data-bind="logo" alt="" hidden decoding="async">
                <span class="welcome-logo-text">PHOTOBOOTH</span>
            </div>
            <p class="welcome-kicker">Abadikan momen seru kamu</p>
            <h1 class="display welcome-title"><span data-bind="business-name">Nama Usaha</span></h1>
            <p class="body-l text-muted welcome-tagline">Pilih gaya, ambil foto, dan bawa pulang hasilnya.</p>
            <div class="welcome-actions">
                <x-btn variant="primary" data-action="start">Mulai</x-btn>
                <p class="welcome-note">Sentuh layar untuk memulai</p>
            </div>
        </div>
        <div class="welcome-strips" aria-hidden="true">
            <div class="mini-strip mini-strip-a"></div>
            <div class="mini-strip mini-strip-b"></div>
            <div class="mini-strip mini-strip-c"></div>
        </div>
    </section>

    {{-- Screen 2: Pilih jumlah --}}
    <section class="screen screen-count" data-screen="count" hidden>
        <div class="screen-header">
            <x-btn variant="ghost" class="btn-back" data-action="back-to-welcome">Kembali</x-btn>
            <div class="screen-header-center">
                <p class="eyebrow">Pilih jumlah foto</p>
                <h2 class="screen-title">Mau berapa gaya?</h2>
            </div>
            <div class="screen-header-spacer"></div>
        </div>

        <div class="count-grid">
            <x-card class="count-card" data-mode="4" :selected="false">
                <div class="count-preview count-preview-4" aria-hidden="true">
                    <div class="sheet-mock sheet-mock-4">
                        <span></span><span></span><span></span><span></span>
                    </div>
                </div>
                <div class="count-card-body">
                    <span class="badge">4 FOTO</span>
                    <h3 class="card-title">Strip Kembar</h3>
                    <p class="card-desc">4 pose, hasil dicetak 2 strip kembar.</p>
                </div>
            </x-card>

            <x-card class="count-card" data-mode="8" :selected="false">
                <div class="count-preview count-preview-8" aria-hidden="true">
                    <div class="sheet-mock sheet-mock-8">
                        <span></span><span></span><span></span><span></span><span></span><span></span><span></span><span></span>
                    </div>
                </div>
                <div class="count-card-body">
                    <span class="badge badge-info">8 FOTO</span>
                    <h3 class="card-title">8 Pose Unik</h3>
                    <p class="card-desc">8 pose berbeda dalam satu lembar foto.</p>
                </div>
            </x-card>
        </div>

        <div class="screen-footer">
            <x-step-dots :current="1" :total="4" />
            <x-btn variant="primary" data-action="to-frame" disabled>Lanjut</x-btn>
        </div>
    </section>

    {{-- Screen 3: Pilih frame --}}
    <section class="screen screen-frame" data-screen="frame" hidden>
        <div class="screen-header">
            <x-btn variant="ghost" class="btn-back" data-action="back-to-count">Kembali</x-btn>
            <div class="screen-header-center">
                <p class="eyebrow">Pilih frame</p>
                <h2 class="screen-title">Pilih gaya bingkai</h2>
            </div>
            <div class="screen-header-spacer"></div>
        </div>

        <div class="frame-grid" id="frameGrid" aria-live="polite">
            <div class="frame-loading text-muted">Memuat frame...</div>
        </div>

        <div class="screen-footer">
            <x-step-dots :current="2" :total="4" />
            <x-btn variant="primary" data-action="to-camera" disabled>Mulai Foto</x-btn>
        </div>
    </section>

    {{-- Screen 4a / 4b: Camera + Review --}}
    <section class="screen screen-camera" data-screen="camera" hidden>
        <div class="screen-header screen-header-compact">
            <x-btn variant="ghost" class="btn-back" data-action="back-to-frame">Kembali</x-btn>
            <div class="screen-header-center">
                <p class="eyebrow">Ambil foto</p>
                <h2 class="screen-title">Siap bergaya</h2>
            </div>
            <div class="camera-operator">
                <button type="button" class="btn-icon" data-action="toggle-operator" aria-label="Menu operator" title="Menu operator">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 8.5a3.5 3.5 0 100 7 3.5 3.5 0 000-7zm8 3.5l-1.8-.7a6.8 6.8 0 00-.7-1.7l.8-1.8-1.4-1.4-1.8.8c-.5-.3-1.1-.5-1.7-.7L13 4h-2l-.4 1.8c-.6.2-1.2.4-1.7.7l-1.8-.8-1.4 1.4.8 1.8c-.3.5-.5 1.1-.7 1.7L4 11v2l1.8.4c.2.6.4 1.2.7 1.7l-.8 1.8 1.4 1.4 1.8-.8c.5.3 1.1.5 1.7.7L11 20h2l.4-1.8c.6-.2 1.2-.4 1.7-.7l1.8.8 1.4-1.4-.8-1.8c.3-.5.5-1.1.7-1.7L20 13v-2z" stroke="currentColor" stroke-width="1.5"/></svg>
                </button>
                <div class="camera-operator-panel" data-operator-panel hidden>
                    <label class="field-label" for="cameraSelect">Kamera</label>
                    <select id="cameraSelect" class="input camera-select" data-camera-select>
                        <option value="">Kamera otomatis</option>
                    </select>
                    <div class="video-debug" data-video-debug>
                        <p class="field-label">Video sesi (debug)</p>
                        <p class="video-debug-meta" data-video-debug-meta>Video: belum ada</p>
                        <video class="video-debug-preview" data-video-debug-preview controls playsinline muted hidden></video>
                    </div>
                </div>
            </div>
        </div>

        {{-- 4a camera --}}
        <div class="camera-stage" data-camera-stage>
            <div class="camera-layout">
                <div class="camera-preview-wrap" data-capture-area data-capture-state="idle">
                    <div class="camera-preview-frame">
                        <video class="camera-preview" data-camera-video autoplay playsinline muted></video>
                        <div class="camera-preview-overlay">
                            <div class="camera-topbar">
                                <span class="pill photo-pill" data-photo-pill>Foto 1 dari 4</span>
                            </div>

                            <div class="countdown-wrap" data-countdown-wrap hidden>
                                <svg class="countdown-ring" viewBox="0 0 120 120" aria-hidden="true">
                                    <circle class="countdown-ring-track" cx="60" cy="60" r="54"></circle>
                                    <circle class="countdown-ring-progress" cx="60" cy="60" r="54" data-countdown-ring></circle>
                                </svg>
                                <div class="countdown-number" data-countdown-number>3</div>
                            </div>

                            <div class="camera-error" data-camera-error hidden>
                                <div class="camera-error-card">
                                    <p class="camera-error-title" data-error-title>Kamera bermasalah</p>
                                    <p class="camera-error-message" data-error-message>Pesan error.</p>
                                    <x-btn variant="primary" class="btn-sm" data-action="retry-camera">Coba lagi</x-btn>
                                </div>
                            </div>
                        </div>
                        <div class="camera-flash" data-camera-flash aria-hidden="true"></div>
                    </div>
                    <p class="camera-hint" data-camera-hint>Ketuk layar untuk foto</p>
                </div>

                <div class="camera-side">
                    <div class="camera-slots" data-photo-slots aria-label="Slot foto"></div>
                    <div class="camera-actions">
                        <button type="button" class="shutter-btn" data-action="shutter" aria-label="Ambil foto">
                            <span class="shutter-btn-inner"></span>
                        </button>
                        <p class="camera-action-label">Ambil foto</p>
                    </div>
                </div>
            </div>
        </div>

        {{-- 4b review --}}
        <div class="review-stage" data-review-stage hidden>
            <div class="review-layout">
                <div class="review-main">
                    <p class="body-l text-muted review-subtitle">Ketuk foto untuk ambil ulang satu foto saja.</p>
                    <div class="filter-chips" data-filter-chips role="group" aria-label="Filter foto">
                        <button type="button" class="filter-chip is-active" data-filter="normal" aria-pressed="true">Normal</button>
                        <button type="button" class="filter-chip" data-filter="bw" aria-pressed="false">Hitam Putih</button>
                        <button type="button" class="filter-chip" data-filter="sepia" aria-pressed="false">Sepia</button>
                        <button type="button" class="filter-chip" data-filter="bright" aria-pressed="false">Cerah</button>
                        <button type="button" class="filter-chip" data-filter="warm" aria-pressed="false">Hangat</button>
                        <button type="button" class="filter-chip" data-filter="cool" aria-pressed="false">Dingin</button>
                    </div>
                    <div class="review-grid" data-review-grid></div>
                </div>
                <div class="review-side">
                    <div class="review-actions-card">
                        <h3 class="card-title">Hasil foto</h3>
                        <p class="card-desc">Kalau sudah cocok, lanjut ke langkah berikutnya.</p>
                        <div class="review-actions">
                            <x-btn variant="secondary" data-action="retake-all">Ulang semua</x-btn>
                            <x-btn variant="primary" data-action="next-after-review">Lanjut</x-btn>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- Screen 5: Result --}}
    <section class="screen screen-result" data-screen="next" hidden>
        <div class="screen-header screen-header-compact">
            <x-btn variant="ghost" class="btn-back" data-action="back-to-review">Kembali</x-btn>
            <div class="screen-header-center">
                <p class="eyebrow">Hasil sesi</p>
                <h2 class="screen-title">Hasil foto kamu</h2>
            </div>
            <div class="camera-operator">
                <button type="button" class="btn-icon" data-action="toggle-result-debug" aria-label="Menu operator" title="Menu operator">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 8.5a3.5 3.5 0 100 7 3.5 3.5 0 000-7zm8 3.5l-1.8-.7a6.8 6.8 0 00-.7-1.7l.8-1.8-1.4-1.4-1.8.8c-.5-.3-1.1-.5-1.7-.7L13 4h-2l-.4 1.8c-.6.2-1.2.4-1.7.7l-1.8-.8-1.4 1.4.8 1.8c-.3.5-.5 1.1-.7 1.7L4 11v2l1.8.4c.2.6.4 1.2.7 1.7l-.8 1.8 1.4 1.4 1.8-.8c.5.3 1.1.5 1.7.7L11 20h2l.4-1.8c.6-.2 1.2-.4 1.7-.7l1.8.8 1.4-1.4-.8-1.8c.3-.5.5-1.1.7-1.7L20 13v-2z" stroke="currentColor" stroke-width="1.5"/></svg>
                </button>
                <div class="camera-operator-panel result-operator-panel" data-result-panel hidden>
                    <p class="field-label">Debug komposisi</p>
                    <p class="video-debug-meta" data-result-status>Belum ada hasil.</p>
                    <div class="result-debug-actions">
                        <x-btn variant="secondary" class="btn-sm" data-action="dummy-4">Dummy 4</x-btn>
                        <x-btn variant="secondary" class="btn-sm" data-action="dummy-8">Dummy 8</x-btn>
                        <x-btn variant="secondary" class="btn-sm" data-action="compose-again">Susun ulang</x-btn>
                        <x-btn variant="secondary" class="btn-sm" data-action="check-frames">Cek 6 frame</x-btn>
                    </div>
                </div>
            </div>
        </div>

        <div class="result-layout">
            <div class="result-preview-wrap">
                <div class="result-preview" data-result-preview aria-live="polite">
                    <p class="result-loading" data-result-loading>Menyusun hasil...</p>
                </div>
            </div>

            <aside class="result-side">
                <div class="result-headline">
                    <p class="eyebrow">Selesai</p>
                    <h2 class="result-title">Foto kamu siap!</h2>
                    <p class="result-help">Pindai QR di bawah untuk mengunduh foto dan video ke ponsel.</p>
                </div>

                <div class="result-qr-card">
                    <div class="result-qr" data-result-qr aria-label="QR kode unduhan">
                        <span class="result-qr-placeholder" data-result-qr-placeholder>Menyiapkan QR...</span>
                    </div>
                    <div class="result-qr-info">
                        <p class="result-qr-kicker">Pindai untuk mengunduh</p>
                        <p class="result-qr-code">Kode <strong data-result-code>—</strong></p>
                        <div class="result-chips">
                            <span class="result-chip">Foto JPG</span>
                            <span class="result-chip" data-result-video-chip hidden>Video sesi</span>
                            <span class="result-chip">Aktif <span data-result-retention-days>7</span> hari</span>
                        </div>
                        <p class="result-qr-hint" data-result-qr-hint>Tautan aktif setelah foto tersimpan.</p>
                    </div>
                </div>

                <div class="upload-status" data-upload-status data-state="idle" aria-live="polite">
                    <p class="upload-status-text" data-upload-status-text>Menyiapkan hasil...</p>
                    <div class="upload-progress" role="progressbar" aria-label="Progres unggahan">
                        <span class="upload-progress-bar" data-upload-progress-bar></span>
                    </div>
                    <p class="upload-code" data-upload-code hidden></p>
                    <x-btn variant="secondary" class="btn-sm" data-action="retry-upload" hidden>Coba lagi</x-btn>
                </div>

                <div class="result-video" data-result-video-card hidden>
                    <button type="button" class="result-video-thumb" data-action="play-video" aria-label="Putar video sesi">
                        <img data-result-video-thumb alt="Pratinjau video sesi">
                        <span class="result-video-play" aria-hidden="true">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="currentColor"><path d="M8 5.5v13l11-6.5-11-6.5z"/></svg>
                        </span>
                    </button>
                    <div class="result-video-body">
                        <p class="result-video-title">Video sesi</p>
                        <p class="result-video-meta" data-result-video-meta>—</p>
                        <p class="result-video-status" data-result-video-status></p>
                    </div>
                </div>

                <div class="result-print">
                    <div class="result-print-head">
                        <p class="result-print-title">CETAK</p>
                        <p class="result-print-note" data-print-note>Lembar 4×6 tanpa margin.</p>
                    </div>
                    <div class="result-print-row">
                        <div class="result-copies">
                            <span class="result-copies-label">Salinan</span>
                            <div class="copies-stepper" role="group" aria-label="Jumlah salinan">
                                <button type="button" class="copies-btn" data-action="copies-minus" aria-label="Kurangi salinan">−</button>
                                <span class="copies-value" data-print-copies>1</span>
                                <button type="button" class="copies-btn" data-action="copies-plus" aria-label="Tambah salinan">+</button>
                            </div>
                        </div>
                        <x-btn variant="secondary" class="btn-sm result-print-btn" data-action="print" disabled>CETAK</x-btn>
                    </div>
                    <p class="result-print-status" data-print-status hidden></p>
                </div>

                <div class="result-actions">
                    <x-btn variant="secondary" data-action="result-retake" disabled>FOTO ULANG</x-btn>
                    <x-btn variant="primary" data-action="result-done" disabled>SELESAI</x-btn>
                </div>
            </aside>
        </div>

        <dialog class="result-video-modal" data-video-modal>
            <div class="result-video-modal-inner">
                <video data-video-player controls playsinline></video>
                <x-btn variant="secondary" class="btn-sm" data-action="close-video">Tutup</x-btn>
            </div>
        </dialog>

        <dialog class="result-print-modal" data-print-modal aria-labelledby="printModalTitle">
            <div class="result-print-modal-inner">
                <div class="result-print-preview" data-print-preview></div>
                <div class="result-print-modal-body">
                    <p class="eyebrow">Konfirmasi cetak</p>
                    <h3 class="heading-m" id="printModalTitle">
                        Cetak <span data-print-modal-copies>1</span> salinan?
                    </h3>
                    <p class="caption">Lembar 4×6 inci. Periksa hasil sebelum mencetak.</p>
                    <div class="result-print-modal-actions">
                        <x-btn variant="secondary" data-action="cancel-print">Batal</x-btn>
                        <x-btn variant="primary" data-action="confirm-print">Cetak sekarang</x-btn>
                    </div>
                </div>
            </div>
        </dialog>
    </section>
</div>
@endsection

@section('print_layer')
<div class="print-root" data-print-root></div>
@endsection
