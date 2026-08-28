<?php

// FRONTEND_URLS (pluriel, séparé par des virgules) prend le dessus s'il est renseigné, sinon on
// retombe sur FRONTEND_URL seul. Avant ce correctif, seule FRONTEND_URL était lue : une valeur
// définie dans FRONTEND_URLS en .env était silencieusement ignorée et n'autorisait donc pas les
// origines supplémentaires qu'on pensait avoir déclarées.
//
// On teste chaque source successivement plutôt que d'utiliser le 2e argument de env() : une
// variable présente mais VIDE (`FRONTEND_URLS=`) renvoie une chaîne vide et non null, ce qui
// aboutirait à une liste d'origines vide — donc à un blocage CORS total de l'API.
$splitOrigins = fn (?string $value) => array_values(array_filter(array_map('trim', explode(',', (string) $value))));

$frontendOrigins = $splitOrigins(env('FRONTEND_URLS'));

if (empty($frontendOrigins)) {
    $frontendOrigins = $splitOrigins(env('FRONTEND_URL'));
}

if (empty($frontendOrigins)) {
    $frontendOrigins = ['http://localhost:5173'];
}

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['*'],
    // Jamais de wildcard '*' ici : uniquement les origines explicitement déclarées ci-dessus.
    'allowed_origins' => $frontendOrigins,
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => false,
];
