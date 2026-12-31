<?php

return [
    /*
    | Inscription en libre-service d'une organisation (page /register).
    | Le cahier des charges prévoit un provisionnement par INNOVTECH : fermée par défaut,
    | INNOVTECH l'ouvre avec INNOV_SELF_REGISTRATION=true.
    */
    'self_registration' => (bool) env('INNOV_SELF_REGISTRATION', false),

    // Durée de validité des liens envoyés par e-mail.
    'invitation_ttl_hours' => (int) env('INNOV_INVITATION_TTL_HOURS', 168),
    'email_verification_ttl_hours' => (int) env('INNOV_EMAIL_VERIFICATION_TTL_HOURS', 48),

    /*
    | Secret qui dérive le jeton QR de chaque badge (HMAC-SHA256). La base ne garde que
    | l'empreinte du jeton ; ce secret permet de réimprimer un badge sans stocker le jeton.
    | Le changer invalide TOUS les badges imprimés : à définir une fois en production, hors du dépôt.
    | Vide : dérivé de APP_KEY (acceptable en local seulement).
    */
    'badge_secret' => env('INNOV_BADGE_SECRET'),

    /*
    | Site vitrine : adresse qui reçoit les demandes de démonstration.
    | Vide : les superadministrateurs INNOVTECH actifs les reçoivent.
    */
    'contact_email' => env('INNOV_CONTACT_EMAIL'),

    // Kiosques : durée de validité du code de jumelage.
    'pairing_code_ttl_minutes' => (int) env('INNOV_PAIRING_CODE_TTL_MINUTES', 5),
];
