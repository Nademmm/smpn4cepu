<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Label Barcode Buku - Perpustakaan SMP Negeri 4 Cepu</title>
    <style>
        * {
            box-sizing: border-box;
        }
        body {
            margin: 0;
            padding: 20px;
            background: #f1f5f9;
            color: #0f172a;
            font-family: system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif;
        }
        .toolbar {
            max-width: 210mm;
            margin: 0 auto 16px auto;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 12px;
            padding: 14px 18px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .toolbar-info h1 {
            margin: 0;
            font-size: 16px;
            font-weight: 800;
            color: #0f172a;
        }
        .toolbar-info p {
            margin: 3px 0 0 0;
            font-size: 12px;
            color: #475569;
        }
        .toolbar-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 9px 14px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid transparent;
        }
        .btn-primary {
            background: #1d4ed8;
            color: #ffffff;
        }
        .btn-secondary {
            background: #ffffff;
            color: #0f172a;
            border-color: #cbd5e1;
        }
        .sheet {
            max-width: 210mm;
            margin: 0 auto;
            background: #ffffff;
            padding: 10mm;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(15, 23, 42, 0.08);
        }
        .grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 8px;
        }
        .label-card {
            border: 1px dashed #94a3b8;
            border-radius: 6px;
            padding: 8px 10px;
            background: #ffffff;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            break-inside: avoid;
            page-break-inside: avoid;
            min-height: 126px;
        }
        .label-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 4px;
            margin-bottom: 5px;
        }
        .school-tag {
            font-size: 9px;
            font-weight: 800;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: #1e293b;
        }
        .copy-badge {
            font-size: 9px;
            font-weight: 800;
            background: #e2e8f0;
            color: #0f172a;
            padding: 1px 6px;
            border-radius: 999px;
            white-space: nowrap;
        }
        .book-title {
            font-size: 11px;
            font-weight: 800;
            color: #0f172a;
            line-height: 1.25;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            margin: 0 0 2px 0;
        }
        .book-meta {
            font-size: 9.5px;
            color: #334155;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            margin: 0 0 6px 0;
        }
        .code-row {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
        }
        .barcode-wrap {
            flex: 1;
            min-width: 0;
        }
        .qr-wrap {
            width: 54px;
            height: 54px;
            flex-shrink: 0;
            border: 1px solid #e2e8f0;
            border-radius: 4px;
            padding: 2px;
        }
        .qr-wrap svg {
            width: 100%;
            height: 100%;
            display: block;
        }
        @page {
            size: A4 portrait;
            margin: 8mm;
        }
        @media print {
            body {
                background: #ffffff;
                padding: 0;
            }
            .no-print {
                display: none !important;
            }
            .sheet {
                box-shadow: none;
                border-radius: 0;
                padding: 0;
                max-width: none;
            }
        }
    </style>
</head>
<body>
    <div class="toolbar no-print">
        <div class="toolbar-info">
            <h1>Label Barcode Buku Perpustakaan</h1>
            <p>
                Total <strong>{{ count($labels) }} stiker</strong> siap cetak
                ({{ $booksCount }} judul buku)
                @if($isCapped)
                    (dibatasi maksimal 300 stiker per cetak)
                @endif
            </p>
        </div>
        <div class="toolbar-actions">
            <a href="{{ url('/admin/books') }}" class="btn btn-secondary">Kembali ke Katalog</a>
            <button type="button" onclick="window.print()" class="btn btn-primary">Cetak / Simpan PDF</button>
        </div>
    </div>

    <div class="sheet">
        @if(empty($labels))
            <p style="text-align: center; color: #334155; font-size: 13px; padding: 32px 0;">
                Tidak ada data buku terpilih untuk dicetak.
            </p>
        @else
            <div class="grid">
                @foreach($labels as $item)
                    <div class="label-card">
                        <div>
                            <div class="label-top">
                                <span class="school-tag">Perpus SMPN 4 Cepu</span>
                                @if(!empty($item['copy_label']))
                                    <span class="copy-badge">{{ $item['copy_label'] }}</span>
                                @else
                                    <span class="copy-badge">{{ $item['category'] }}</span>
                                @endif
                            </div>
                            <p class="book-title">{{ $item['title'] }}</p>
                            <p class="book-meta">{{ $item['author'] }}</p>
                        </div>

                        <div class="code-row">
                            <div class="barcode-wrap">
                                {!! $item['barcode_svg'] !!}
                            </div>
                            @if(!empty($item['qr_svg']))
                                <div class="qr-wrap">
                                    {!! $item['qr_svg'] !!}
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</body>
</html>
