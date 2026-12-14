@extends('layouts.admin')

@section('title', 'Dashboard · Admin Photobooth')
@section('eyebrow', 'Ringkasan')
@section('heading', 'Dashboard')

@section('content')
<div class="admin-stat-grid">
    <article class="admin-stat">
        <p class="admin-stat-label">Sesi hari ini</p>
        <p class="admin-stat-value" data-stat="sessions-today">{{ number_format($sessionsToday, 0, ',', '.') }}</p>
        <p class="admin-stat-hint">Sesi baru sejak 00:00 hari ini.</p>
    </article>

    <article class="admin-stat">
        <p class="admin-stat-label">Total sesi</p>
        <p class="admin-stat-value" data-stat="sessions-total">{{ number_format($sessionsTotal, 0, ',', '.') }}</p>
        <p class="admin-stat-hint">Seluruh sesi yang pernah tersimpan.</p>
    </article>

    <article class="admin-stat">
        <p class="admin-stat-label">Penyimpanan sesi</p>
        <p class="admin-stat-value" data-stat="disk-used">{{ $diskUsed }}</p>
        <p class="admin-stat-hint">Terpakai di <code>storage/app/private/sessions</code>.</p>
    </article>

    <article class="admin-stat">
        <p class="admin-stat-label">Total cetak</p>
        <p class="admin-stat-value" data-stat="total-prints">{{ number_format($totalPrints, 0, ',', '.') }}</p>
        <p class="admin-stat-hint">Lembar tercetak (bukan jumlah perintah cetak).</p>
    </article>

    <article class="admin-stat">
        <p class="admin-stat-label">Total unduhan</p>
        <p class="admin-stat-value" data-stat="total-downloads">{{ number_format($totalDownloads, 0, ',', '.') }}</p>
        <p class="admin-stat-hint">Unduhan foto dan video oleh pengunjung.</p>
    </article>

    <article class="admin-stat">
        <p class="admin-stat-label">Voucher terpakai hari ini</p>
        <p class="admin-stat-value" data-stat="vouchers-today">{{ number_format($vouchersToday, 0, ',', '.') }}</p>
        <p class="admin-stat-hint">Voucher yang dipakai sejak 00:00 hari ini.</p>
    </article>
</div>
@endsection
