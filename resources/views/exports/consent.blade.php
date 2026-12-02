{{-- Consent records as a PDF. One paragraph per record rather than a table
     row: dompdf lays out a table cell by cell and needs about 0.6 MB per
     15-column row, a paragraph about 0.05 MB, which keeps a full export
     inside a shared host's memory limit. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 16mm 14mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 7.5pt; color: #1f2430; }
        h1 { font-size: 13pt; margin: 0 0 2mm; }
        p.meta { margin: 0 0 5mm; font-size: 7pt; color: #6b7280; }
        p.record { margin: 0 0 1.8mm; line-height: 1.4; page-break-inside: avoid; }
        span.quiet { color: #4b5563; }
    </style>
</head>
<body>
<h1>{{ $title }}</h1>
<p class="meta">{{ $printedAt }} &middot; {{ count($rows) }}</p>
@foreach ($rows as $row)
    <p class="record">
        <b>{{ $row[0] }} UTC</b> &nbsp; {{ $row[1] }} &nbsp; {{ $row[2] }} &middot; {{ $columns['version'] }} {{ $row[3] }}<br>
        <span class="quiet">{{ $row[4] }}@if ($row[5] !== ''), {{ $row[5] }}@endif, {{ $columns['gpc'] }} {{ $row[6] }}
        &middot; {{ $columns['accepted'] }}: {{ $row[7] !== '' ? $row[7] : '–' }}
        &middot; {{ $columns['rejected'] }}: {{ $row[8] !== '' ? $row[8] : '–' }}
        @if ($row[14] !== '')&middot; {{ $columns['services'] }}: {{ $row[14] }}@endif
        @if ($row[9] !== '')&middot; {{ $columns['tcString'] }}: {{ $row[9] }}@endif
        @if ($row[10] !== '')&middot; {{ $columns['acString'] }}: {{ $row[10] }}@endif
        &middot; {{ $row[11] !== '' ? $row[11] : '–' }} &middot; {{ $row[12] }}
        @if ($row[13] !== '')&middot; {{ $columns['variant'] }} {{ $row[13] }}@endif</span>
    </p>
@endforeach
</body>
</html>
