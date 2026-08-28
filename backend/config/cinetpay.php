<?php

return [
    // 'demo' = simulateur de paiement local (aucune vraie transaction).
    // 'cinetpay' = intégration réelle CinetPay.
    'mode' => env('PAYMENT_MODE', 'demo'),

    // Clés disponibles dans le BackOffice CinetPay (https://www.cinetpay.com)
    'api_key' => env('CINETPAY_API_KEY'),
    'site_id' => env('CINETPAY_SITE_ID'),

    // URL appelée par CinetPay en arrière-plan pour signaler un paiement (doit être publique/HTTPS en prod)
    'notify_url' => env('CINETPAY_NOTIFY_URL', env('APP_URL').'/api/payments/notify'),

    // URL de base du frontend (utilisée pour construire la page démo)
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),

    // URL vers laquelle on redirige l'utilisateur après paiement (page du frontend React)
    'return_url' => env('CINETPAY_RETURN_URL', env('FRONTEND_URL').'/paiement/retour'),
];
