<?php

namespace App\Services\Badge;

use App\Models\EmployeeBadge;
use RuntimeException;

/**
 * Jeton QR d'un badge.
 *
 * Le jeton n'est jamais stocké : il est dérivé par HMAC-SHA256 de l'identifiant public du badge
 * (UUID aléatoire) avec un secret serveur. La base ne garde que son empreinte SHA-256, que le
 * kiosque recalcule après lecture du QR. Le QR ne contient aucune donnée personnelle.
 * Format : « IPB1. » suivi de 32 caractères base64url (192 bits).
 */
class BadgeTokenService
{
    public const PREFIX = 'IPB1.';

    public function tokenFor(EmployeeBadge $badge): string
    {
        $mac = hash_hmac('sha256', 'badge:'.$badge->public_id, $this->secret(), true);

        return self::PREFIX.substr(rtrim(strtr(base64_encode($mac), '+/', '-_'), '='), 0, 32);
    }

    public function hash(string $token): string
    {
        return hash('sha256', trim($token));
    }

    /** Jeton à imprimer, après vérification qu'il correspond toujours à l'empreinte en base. */
    public function printableToken(EmployeeBadge $badge): string
    {
        $token = $this->tokenFor($badge);
        if (! hash_equals($badge->token_hash, $this->hash($token))) {
            throw new RuntimeException('Le secret des badges a changé : ce badge doit être renouvelé.');
        }

        return $token;
    }

    public function looksLikeBadge(string $value): bool
    {
        return (bool) preg_match('/^IPB1\.[A-Za-z0-9_-]{32}$/', trim($value));
    }

    private function secret(): string
    {
        $secret = (string) config('innovpointage.badge_secret');

        return $secret !== '' ? $secret : hash_hmac('sha256', 'innovpointage-badge-secret', (string) config('app.key'));
    }
}
