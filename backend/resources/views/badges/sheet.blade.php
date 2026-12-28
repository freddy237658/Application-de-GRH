@php
    // Dimensions en millimètres (carte CR80 portrait).
    $w = 54; $h = 85.6;
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: {{ $format === 'a4' ? '12mm 12mm' : '0' }}; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: 'DejaVu Sans', sans-serif; color: #14254a; }
    .page { page-break-after: always; }
    .page:last-child { page-break-after: auto; }
    table.grid { border-collapse: collapse; margin: 0 auto; }
    table.grid td { padding: 0; width: {{ $w + 4 }}mm; height: {{ $h + 4 }}mm; vertical-align: middle; text-align: center; }
    .card { position: relative; width: {{ $w }}mm; height: {{ $h }}mm; overflow: hidden; background: #fff; margin: 0 auto; text-align: center; }
    .a4 .card { border: 0.2mm dashed #b8c2d6; }
    .head { background: #123e6f; color: #fff; height: 11.6mm; padding-top: 2.4mm; }
    .slot { width: 9mm; height: 1.5mm; background: #d9e0ec; border-radius: 1mm; margin: 0 auto 1.2mm; }
    .org { font-size: 7.6pt; font-weight: bold; letter-spacing: 0.2pt; padding: 0 2mm; line-height: 1.15; }
    .sub { font-size: 4.6pt; letter-spacing: 0.6pt; color: #cfdcf0; margin-top: 0.8mm; }
    .logo { max-height: 7mm; max-width: 30mm; }
    .photo { width: 16mm; height: 16mm; margin: 2.6mm auto 0; border-radius: 2.4mm; overflow: hidden; background: #e8edf5; }
    .photo img { width: 16mm; height: 16mm; }
    .initials { font-size: 14pt; font-weight: bold; color: #123e6f; padding-top: 4.6mm; line-height: 1; }
    .name { font-size: 7.6pt; font-weight: bold; margin-top: 1.8mm; padding: 0 2mm; line-height: 1.15; text-transform: uppercase; }
    .job { font-size: 5.6pt; color: #5b6b86; margin-top: 0.8mm; padding: 0 2mm; }
    .num { font-size: 5.6pt; color: #5b6b86; margin-top: 0.6mm; letter-spacing: 0.3pt; }
    .qr { margin-top: 1.4mm; }
    .qr img { width: 23mm; height: 23mm; }
    .hint { font-size: 4.4pt; color: #5b6b86; margin-top: 0.4mm; }
    .foot { position: absolute; left: 0; right: 0; bottom: 0; height: 3.6mm; padding-top: 1.6mm; background: #123e6f; color: #fff; font-size: 4.6pt; line-height: 1; letter-spacing: 0.3pt; }
    .exp { font-size: 4.4pt; color: #a33; margin-top: 0.4mm; }
</style>
</head>
<body class="{{ $format }}">
@foreach ($pages as $page)
    <div class="page">
    @if ($format === 'a4')
        <table class="grid">
            @foreach (array_chunk($page, 3) as $row)
                <tr>
                    @foreach ($row as $card)
                        <td>@include('badges.card', ['card' => $card])</td>
                    @endforeach
                </tr>
            @endforeach
        </table>
    @else
        @include('badges.card', ['card' => $page[0]])
    @endif
    </div>
@endforeach
</body>
</html>
