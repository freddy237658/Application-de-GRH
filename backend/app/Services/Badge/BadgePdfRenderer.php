<?php

namespace App\Services\Badge;

use App\Models\EmployeeBadge;
use App\Models\Organization;
use Com\Tecnick\Barcode\Barcode;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * PDF des badges au format carte CR80 (54 × 85,6 mm, portrait).
 * « card » : une carte par page, pour une imprimante à cartes.
 * « a4 » : 9 cartes par feuille A4 avec traits de coupe, pour une imprimante de bureau.
 */
class BadgePdfRenderer
{
    public const FORMATS = ['card', 'a4'];

    public function __construct(private readonly BadgeTokenService $tokens) {}

    /** @param  Collection<int, EmployeeBadge>  $badges */
    public function render(Organization $organization, Collection $badges, string $format = 'card'): string
    {
        $cards = $badges->map(fn (EmployeeBadge $badge) => [
            'badge' => $badge,
            'employee' => $badge->employee,
            'qr' => $this->qrDataUri($this->tokens->printableToken($badge)),
            'photo' => $this->photoDataUri($badge->employee->photo_path),
            'initials' => mb_strtoupper(mb_substr($badge->employee->first_name, 0, 1).mb_substr($badge->employee->last_name, 0, 1)),
        ])->all();

        $html = view('badges.sheet', [
            'organization' => $organization,
            'logo' => $this->photoDataUri($organization->logo_path),
            'cards' => $cards,
            'format' => $format,
            'pages' => $format === 'a4' ? array_chunk($cards, 9) : array_map(fn ($c) => [$c], $cards),
        ])->render();

        $options = new Options;
        $options->setIsRemoteEnabled(false); // aucune ressource externe : images en data URI uniquement
        $options->setDefaultFont('DejaVu Sans');
        $options->setChroot([resource_path('views/badges')]);

        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper($format === 'a4' ? 'A4' : [0, 0, 153.07, 242.65], 'portrait');
        $pdf->render();

        return (string) $pdf->output();
    }

    private function qrDataUri(string $token): string
    {
        // Correction d'erreur « M » : lisible même si la carte est un peu abîmée.
        $qr = (new Barcode)->getBarcodeObj('QRCODE,M', $token, -8, -8, 'black', [-2, -2, -2, -2])->setBackgroundColor('white');

        return 'data:image/png;base64,'.base64_encode($qr->getPngData(false));
    }

    private function photoDataUri(?string $path): ?string
    {
        if (! $path || ! Storage::disk('local')->exists($path)) {
            return null;
        }
        $mime = Storage::disk('local')->mimeType($path) ?: 'image/jpeg';
        if (! in_array($mime, ['image/jpeg', 'image/png'], true)) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode((string) Storage::disk('local')->get($path));
    }
}
