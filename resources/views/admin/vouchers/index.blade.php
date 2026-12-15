@extends('layouts.admin')

@section('title', 'Voucher · Admin Photobooth')
@section('eyebrow', 'Akses sesi')
@section('heading', 'Voucher')

@section('content')
<div class="admin-section-stack">
    <section class="admin-card">
        <header class="admin-card-head">
            <div>
                <h2 class="admin-card-title">Buat kode voucher</h2>
                <p class="admin-help">Kode 8 karakter tanpa 0/O dan 1/I supaya mudah dibaca dari lembar cetak.
                    Voucher hanya dipakai kalau opsi “Wajibkan kode voucher” aktif di Pengaturan.</p>
            </div>
        </header>

        <form class="admin-toolbar" method="POST" action="{{ route('admin.vouchers.store') }}" novalidate>
            @csrf

            <label class="admin-field" for="count">
                <span class="admin-field-label">Jumlah kode</span>
                <input id="count" type="number" name="count" value="{{ old('count', 10) }}"
                       min="1" max="100" step="1" required
                       @error('count') aria-invalid="true" aria-describedby="count-error" @enderror>
                @error('count')
                    <span class="admin-field-error" id="count-error">{{ $message }}</span>
                @enderror
            </label>

            <div class="admin-toolbar-actions">
                <button type="submit" class="btn btn-primary btn-sm">Buat voucher</button>
                <a class="btn btn-secondary btn-sm"
                   href="{{ route('admin.vouchers.print', $printIds !== [] ? ['ids' => implode(',', $printIds)] : []) }}">
                    Cetak lembar
                </a>
            </div>
        </form>

        <p class="admin-help">
            {{ number_format($availableCount, 0, ',', '.') }} kode tersedia &middot;
            {{ number_format($usedCount, 0, ',', '.') }} terpakai &middot;
            {{ number_format($usedTodayCount, 0, ',', '.') }} terpakai hari ini.
        </p>

        @if ($printIds !== [])
            <p class="admin-flash" role="status">
                {{ count($printIds) }} kode baru siap dicetak.
                <a class="admin-link"
                   href="{{ route('admin.vouchers.print', ['ids' => implode(',', $printIds)]) }}">Buka lembar cetak</a>.
            </p>
        @endif
    </section>

    @if ($vouchers->isEmpty())
        <section class="admin-card">
            <p class="admin-empty">Belum ada voucher pada filter ini. Buat kode pertama di atas.</p>
        </section>
    @else
        <section class="admin-card">
            <header class="admin-card-head">
                <div>
                    <h2 class="admin-card-title">Daftar voucher</h2>
                    <p class="admin-help">Voucher terpakai tidak bisa dihapus agar riwayat sesi tetap utuh.</p>
                </div>

                <nav class="admin-filter-chips" aria-label="Filter status voucher">
                    @foreach (['all' => 'Semua', 'unused' => 'Tersedia', 'used' => 'Terpakai'] as $value => $label)
                        <a class="admin-chip {{ $status === $value ? 'admin-chip-success' : 'admin-chip-muted' }}"
                           href="{{ route('admin.vouchers.index', $value === 'all' ? [] : ['status' => $value]) }}"
                           @if ($status === $value) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </nav>
            </header>

            <form id="voucher-bulk-form" method="POST" action="{{ route('admin.vouchers.destroy-many') }}"
                  data-confirm="Hapus semua voucher tersedia yang dipilih? Voucher terpakai akan dilewati.">
                @csrf
                @method('DELETE')

                <div class="admin-toolbar">
                    <label class="admin-checkbox">
                        <input type="checkbox" data-bulk-select-all>
                        <span>Pilih semua di halaman ini</span>
                    </label>
                    <div class="admin-toolbar-actions">
                        <button type="submit" class="btn btn-danger btn-sm">Hapus terpilih</button>
                    </div>
                </div>

                <div class="admin-table-wrap">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th scope="col" class="admin-table-check"><span class="sr-only">Pilih</span></th>
                                <th scope="col">Kode</th>
                                <th scope="col">Status</th>
                                <th scope="col">Dibuat</th>
                                <th scope="col">Dipakai</th>
                                <th scope="col"><span class="sr-only">Aksi</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($vouchers as $voucher)
                                <tr>
                                    <td class="admin-table-check">
                                        <input type="checkbox" name="ids[]" value="{{ $voucher->id }}"
                                               data-bulk-checkbox
                                               aria-label="Pilih voucher {{ $voucher->code }}"
                                               @disabled($voucher->used_at !== null)>
                                    </td>
                                    <td><code class="admin-voucher-code">{{ $voucher->code }}</code></td>
                                    <td>
                                        @if ($voucher->used_at !== null)
                                            <span class="admin-chip admin-chip-success">Terpakai</span>
                                        @else
                                            <span class="admin-chip admin-chip-muted">Tersedia</span>
                                        @endif
                                    </td>
                                    <td>{{ $voucher->created_at?->translatedFormat('d M Y H:i') ?? '—' }}</td>
                                    <td>
                                        @if ($voucher->used_at !== null)
                                            {{ $voucher->used_at->translatedFormat('d M Y H:i') }}
                                            @if ($voucher->session_id)
                                                <a class="admin-link" href="{{ route('admin.gallery.show', $voucher->session_id) }}">Sesi</a>
                                            @endif
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="admin-table-actions">
                                        @if ($voucher->used_at === null)
                                            {{-- Buttons cannot nest forms: submit the sibling form below. --}}
                                            <button type="submit" form="voucher-delete-{{ $voucher->id }}"
                                                    class="btn btn-danger btn-sm">Hapus</button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </form>

            {{-- One delete form per unused voucher, kept outside the bulk form. --}}
            @foreach ($vouchers as $voucher)
                @if ($voucher->used_at === null)
                    <form id="voucher-delete-{{ $voucher->id }}" method="POST"
                          action="{{ route('admin.vouchers.destroy', $voucher) }}"
                          data-confirm="Hapus voucher {{ $voucher->code }}?" hidden>
                        @csrf
                        @method('DELETE')
                    </form>
                @endif
            @endforeach

            {{ $vouchers->links('admin.partials.pagination') }}
        </section>
    @endif
</div>
@endsection
