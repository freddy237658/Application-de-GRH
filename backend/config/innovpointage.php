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
];
