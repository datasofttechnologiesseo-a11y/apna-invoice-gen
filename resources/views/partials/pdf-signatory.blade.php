{{-- "For <business>", the signature (or room to sign by hand), then the
     signatory line: the usual order on an Indian business document. --}}
@php $pdfSig = \App\Support\BrandImage::fit($c->signature_path, 160, ($room ?? 52) - 4); @endphp
{{-- The signature stands on the signatory line (the image is cropped to the
     ink), centred under the business name, flush with the right margin. --}}
<table style="width: 200px; margin-left: auto; border-collapse: collapse;">
    <tr><td style="padding: 0; text-align: center; font-size: {{ $nameSize ?? '9px' }}; font-weight: bold; line-height: 1.3;">For {{ $c->name }}</td></tr>
    <tr><td style="padding: 0 0 2px; height: {{ $room ?? 52 }}px; vertical-align: bottom; text-align: center;">
        @if ($pdfSig)
            <img src="{{ $pdfSig['file'] }}" alt="Authorised signature" width="{{ $pdfSig['w'] }}" height="{{ $pdfSig['h'] }}" style="width: {{ $pdfSig['w'] }}px; height: {{ $pdfSig['h'] }}px;">
        @endif
    </td></tr>
    <tr><td style="padding: 3px 0 0; text-align: center; border-top: 1px solid {{ $line ?? '#9ca3af' }}; font-size: {{ $lineSize ?? '8px' }}; color: {{ $lineColor ?? '#4b5563' }};">Authorised signatory</td></tr>
</table>
