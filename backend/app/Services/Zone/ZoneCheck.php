<?php

namespace App\Services\Zone;

use App\Models\Device;
use App\Models\OrganizationSettings;

/**
 * Contrôle de la zone du kiosque (cahier §4.6 et §7 « Hors horaire / zone ») : la position mesurée
 * est celle de la tablette. Le résultat tient compte de la précision annoncée par le GPS, pour ne pas
 * accuser un pointage qu'une mesure imprécise place à tort hors zone.
 */
final class ZoneCheck
{
    /** Au-delà de cette précision (mètres), la mesure est jugée trop floue pour conclure. */
    public const MAX_USEFUL_ACCURACY_M = 500;

    /**
     * @return array{status: 'inside'|'outside'|'no_position'|'imprecise', distance: int|null}|null null : aucun contrôle (pas de zone, ou politique « off »)
     */
    public static function evaluate(Device $device, OrganizationSettings $settings, ?float $latitude, ?float $longitude, ?float $accuracy): ?array
    {
        if ($settings->geofence_policy === 'off' || ! $device->hasZone()) {
            return null;
        }
        if (! $settings->gps_enabled || $latitude === null || $longitude === null) {
            return ['status' => 'no_position', 'distance' => null];
        }
        $distance = (int) round(self::distance((float) $device->zone_latitude, (float) $device->zone_longitude, $latitude, $longitude));
        $radius = (int) $device->zone_radius_m;
        $margin = (float) ($accuracy ?? 0);

        if ($distance <= $radius) {
            return ['status' => 'inside', 'distance' => $distance];
        }
        // La zone reste possible compte tenu de l'erreur annoncée, ou la mesure est trop floue : on ne conclut pas.
        if ($distance - $margin <= $radius || $margin > self::MAX_USEFUL_ACCURACY_M) {
            return ['status' => 'imprecise', 'distance' => $distance];
        }

        return ['status' => 'outside', 'distance' => $distance];
    }

    /** Distance en mètres entre deux points (formule de haversine). */
    public static function distance(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $r = 6_371_000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($a)));
    }
}
