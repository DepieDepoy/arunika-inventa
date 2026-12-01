{{-- BAST siap cetak (A4). Simpan sebagai PDF lewat dialog cetak browser. --}}
@php
    $conditions = ['new' => 'Baru', 'used' => 'Bekas'];
    $intro = [
        'assign' => 'menyerahkan aset berikut kepada PIHAK KEDUA untuk digunakan dalam menunjang pekerjaan',
        'transfer' => 'mengalihkan aset berikut kepada PIHAK KEDUA untuk digunakan dalam menunjang pekerjaan',
        'return' => 'mengembalikan aset berikut kepada PIHAK KEDUA selaku perwakilan perusahaan',
        'branch_transfer' => 'menyerahkan aset berikut kepada PIHAK KEDUA dalam rangka mutasi antar-cabang',
    ][$doc->type] ?? 'menyerahkan aset berikut kepada PIHAK KEDUA';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $doc->document_no }}</title>
<link rel="stylesheet" href="{{ asset('assets/vendor/fonts/plus-jakarta-sans/plus-jakarta-sans.css') }}">
<style>
    @page { size: A4 portrait; margin: 16mm 16mm 18mm; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: "Plus Jakarta Sans", system-ui, sans-serif; font-size: 10.5pt; color: #111827; background: #e9eef6; line-height: 1.5; }
    .bar { display: flex; justify-content: center; gap: 8px; padding: 12px; }
    .bar button { font: inherit; font-weight: 700; padding: 9px 18px; border-radius: 10px; border: 0; background: #1f5fbf; color: #fff; cursor: pointer; }
    .page { width: 210mm; min-height: 297mm; margin: 0 auto 24px; background: #fff; padding: 16mm; }
    .kop { display: flex; align-items: center; gap: 14px; border-bottom: 3px double #111827; padding-bottom: 10px; }
    .kop img { max-height: 18mm; max-width: 40mm; object-fit: contain; }
    .kop .name { font-size: 15pt; font-weight: 800; }
    .kop .sub { color: #4b5563; font-size: 9.5pt; }
    h1 { text-align: center; font-size: 13pt; margin: 16px 0 2px; text-decoration: underline; letter-spacing: .03em; }
    .no { text-align: center; margin-bottom: 14px; }
    table.parties td { padding: 2px 6px 2px 0; vertical-align: top; }
    table.items { width: 100%; border-collapse: collapse; margin: 10px 0; font-size: 9.5pt; }
    table.items th, table.items td { border: 1px solid #9ca3af; padding: 5px 6px; text-align: left; vertical-align: top; }
    table.items th { background: #f3f4f6; }
    .sign { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-top: 26px; text-align: center; }
    .sign .space { height: 22mm; display: flex; align-items: center; justify-content: center; }
    .stamp { border: 2px solid #16a34a; color: #16a34a; border-radius: 8px; padding: 4px 10px; font-size: 8.5pt; font-weight: 700; line-height: 1.3; }
    .stamp.wait { border-color: #d97706; color: #d97706; }
    .muted { color: #6b7280; font-size: 8.5pt; }
    .note { margin-top: 8px; }
    @media print { body { background: #fff; } .bar { display: none; } .page { margin: 0; width: auto; min-height: auto; padding: 0; } }
</style>
</head>
<body>
<div class="bar"><button onclick="window.print()">{{ __('Cetak / simpan PDF') }}</button></div>

<div class="page">
    <div class="kop">
        @if($logoUrl)<img src="{{ $logoUrl }}" alt="">@endif
        <div>
            <div class="name">{{ $doc->entity_name }}</div>
            <div class="sub">{{ $doc->branch_name }}@if($doc->branch?->address) · {{ $doc->branch->address }}@endif</div>
        </div>
    </div>

    <h1>BERITA ACARA SERAH TERIMA ASET</h1>
    <div class="no">{{ __('Nomor') }}: <b>{{ $doc->document_no }}</b> · {{ $doc->typeLabel() }}</div>

    <p>{{ __('Pada hari ini, :p1, yang bertanda tangan di bawah ini:', ['p1' => $doc->handed_at->translatedFormat('l, d F Y')]) }}</p>

    <table class="parties">
        <tr><td>1.</td><td style="width:28mm">{{ __('Nama') }}</td><td>: <b>{{ $doc->first_party_name ?? '—' }}</b></td></tr>
        <tr><td></td><td>{{ __('Jabatan') }}</td><td>: {{ $doc->first_party_title ?? '—' }}</td></tr>
        <tr><td></td><td colspan="2">{{ __('selanjutnya disebut') }} <b>PIHAK PERTAMA</b>.</td></tr>
        <tr><td>2.</td><td>{{ __('Nama') }}</td><td>: <b>{{ $doc->second_party_name ?? '—' }}</b></td></tr>
        <tr><td></td><td>{{ __('Jabatan') }}</td><td>: {{ $doc->second_party_title ?? '—' }}</td></tr>
        <tr><td></td><td colspan="2">{{ __('selanjutnya disebut') }} <b>PIHAK KEDUA</b>.</td></tr>
    </table>

    <p>PIHAK PERTAMA {{ $intro }}:</p>

    <table class="items">
        <thead>
            <tr>
                <th style="width:8mm">No</th>
                <th>{{ __('Kode aset') }}</th>
                <th>{{ __('Nama aset') }}</th>
                <th>{{ __('Merek / tipe') }}</th>
                <th>{{ __('No. seri') }}</th>
                <th>{{ __('Kondisi') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($doc->items as $i => $item)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $item['code'] }}</td>
                    <td>{{ $item['name'] }}@if(!empty($item['category']))<div class="muted">{{ $item['category'] }}</div>@endif</td>
                    <td>{{ $item['brand'] ?? '—' }}</td>
                    <td>{{ $item['serial_number'] ?? '—' }}</td>
                    <td>{{ __($conditions[$item['condition'] ?? ''] ?? ($item['condition'] ?? '—')) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if($doc->notes)<div class="note"><b>{{ __('Keterangan') }}:</b> {{ $doc->notes }}</div>@endif
    @if($doc->confirm_note)<div class="note"><b>{{ __('Catatan penerima') }}:</b> {{ $doc->confirm_note }}</div>@endif

    <p>{{ __('Sejak berita acara ini ditandatangani / dikonfirmasi, tanggung jawab atas aset tersebut beralih kepada PIHAK KEDUA. Demikian berita acara ini dibuat untuk dipergunakan sebagaimana mestinya.') }}</p>

    <div class="sign">
        <div>
            <div>PIHAK PERTAMA</div>
            <div class="space"><span class="stamp">{{ __('Dicatat di sistem') }}<br>{{ $doc->created_at->translatedFormat('d M Y H:i') }}</span></div>
            <div><b>{{ $doc->first_party_name ?? '—' }}</b></div>
        </div>
        <div>
            <div>PIHAK KEDUA</div>
            <div class="space">
                @if($doc->isPending())
                    <span class="stamp wait">{{ __('Menunggu konfirmasi') }}</span>
                @else
                    <span class="stamp">{{ __('Dikonfirmasi digital') }}<br>{{ $doc->confirmed_at?->translatedFormat('d M Y H:i') }}</span>
                @endif
            </div>
            <div><b>{{ $doc->second_party_name ?? '—' }}</b></div>
        </div>
    </div>

    <p class="muted" style="margin-top:22px">{{ __('Dokumen ini dibuat otomatis oleh Vasetra. Konfirmasi digital tercatat atas nama akun penerima beserta waktunya, dan berlaku sebagai pengganti tanda tangan.') }}</p>
</div>
</body>
</html>
