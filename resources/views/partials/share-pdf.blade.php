{{--
    "Share PDF" button, shown next to Print on printable pages.
    @include('partials.share-pdf', ['target' => '.invoice', 'filename' => 'Invoice JOB-00001', 'phone' => '7771234', 'title' => 'Invoice'])
--}}
@php
    $shareFilename = trim(preg_replace('/[^A-Za-z0-9 ._()-]+/', '', (string) ($filename ?? 'document'))) ?: 'document';
    $shareFilename = \Illuminate\Support\Str::limit($shareFilename, 80, '') . '.pdf';
    $sharePhone = preg_replace('/[^0-9+]/', '', (string) ($phone ?? ''));
@endphp
<button type="button"
        data-share-pdf
        data-target="{{ $target ?? '.invoice' }}"
        data-filename="{{ $shareFilename }}"
        data-title="{{ $title ?? $shareFilename }}"
        data-phone="{{ $sharePhone }}"
        style="background:#16a34a; color:#fff; border:0; border-radius:6px; padding:6px 12px; font-weight:600; cursor:pointer; margin-left:6px;">
    <span data-share-label>Share PDF</span>
</button>
<div data-share-status style="font-size:11px; color:#374151; margin-top:4px; min-height:14px;"></div>
@vite('resources/js/share-pdf.js')
