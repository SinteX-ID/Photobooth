<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Lembar voucher · {{ $businessName }}</title>
    @vite(['resources/css/admin.css', 'resources/js/admin.js'])
    <style>
        .voucher-sheet-body {
            margin: 0;
            padding: 24px;
            background: #FFFFFF;
            color: #14102A;
            font-family: var(--font-family);
        }

        .voucher-sheet-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 18px;
            padding: 14px 18px;
            border-radius: 16px;
            background: var(--surface);
            color: var(--text);
            border: 1px solid var(--border);
        }

        .voucher-sheet-title {
            font-size: 18px;
            font-weight: 600;
        }

        .voucher-sheet-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
        }

        .voucher-slip {
            display: flex;
            flex-direction: column;
            gap: 6px;
            padding: 14px 16px;
            border: 2px dashed #4A3F7A;
            border-radius: 12px;
            break-inside: avoid;
            page-break-inside: avoid;
        }

        .voucher-slip-brand {
            font-size: 11px;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            color: #6B5F96;
        }

        .voucher-slip-code {
            font-family: 'Courier New', monospace;
            font-size: 26px;
            font-weight: 700;
            letter-spacing: 0.14em;
        }

        .voucher-slip-meta {
            font-size: 12px;
            color: #4A3F7A;
        }

        @media print {
            @page { margin: 12mm; }

            .voucher-sheet-body { padding: 0; }
            .voucher-sheet-toolbar { display: none; }
            .voucher-slip { border-color: #9A8FC4; }
        }
    </style>
</head>
<body class="voucher-sheet-body">
    <div class="voucher-sheet-toolbar">
        <p class="voucher-sheet-title">{{ $vouchers->count() }} kode voucher &middot; {{ $businessName }}</p>
        <div class="admin-toolbar-actions">
            <a class="btn btn-ghost btn-sm" href="{{ route('admin.vouchers.index') }}">Kembali</a>
            <button type="button" class="btn btn-primary btn-sm" data-print-now>Cetak</button>
        </div>
    </div>

    @if ($vouchers->isEmpty())
        <p>Tidak ada voucher untuk dicetak.</p>
    @else
        <div class="voucher-sheet-grid">
            @foreach ($vouchers as $voucher)
                <article class="voucher-slip">
                    <p class="voucher-slip-brand">{{ $businessName }}</p>
                    <p class="voucher-slip-code">{{ $voucher->code }}</p>
                    <p class="voucher-slip-meta">1 sesi foto &middot; masukkan kode di layar booth</p>
                </article>
            @endforeach
        </div>
    @endif
</body>
</html>
