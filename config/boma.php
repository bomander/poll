<?php

use App\Identity\EnkatIdentityEventHandler;
use App\Identity\EnkatSessionCheck;
use App\Identity\EnkatUserResolver;

/*
 * Enkätens avvikelser från bomander/boma-laravel
 * (vendor/bomander/boma-laravel/config/boma.php). Filen slås ihop rekursivt
 * med paketets; listor ersätts och null tar bort ett direktiv.
 *
 * Miljövariablerna är desamma som förut: BOMA_AUTH_ENABLED, BOMA_AUTH_ISSUER,
 * BOMA_AUTH_CLIENT_ID, BOMA_AUTH_CLIENT_SECRET, BOMA_AUTH_REDIRECT_URI,
 * BOMA_AUTH_RESOLVE_IP, BOMA_AUTH_EVENTS_ENABLED,
 * BOMA_AUTH_EVENT_SUBJECT_HASH_KEY och BOMA_AUTH_EVENT_RECEIPT_RETENTION_DAYS.
 */

$issuer = rtrim((string) env('BOMA_AUTH_ISSUER', 'https://auth.boma.nu'), '/');

return [
    'identity' => [
        // Konton kopplas på sub; konton från Basen-tiden länkas en gång via
        // verifierad e-post, och avstängda lärare (is_banned) nekas.
        'user_resolver' => EnkatUserResolver::class,
        'remember' => true,
        'home' => 'dashboard',
        // Fel skickas till startsidan; route('login') startar en ny inloggning.
        'login_route' => 'home',
        // Mellanlagret boma.identity-session loggar också ut avstängda lärare.
        // Den som loggas ut skickas till en ny inloggning, som förut.
        'session_check' => EnkatSessionCheck::class,
        'session_ended_route' => 'login',
    ],

    'identity_events' => [
        // Lärarens öppna omgångar stängs när identiteten spärras eller raderas.
        'handler' => EnkatIdentityEventHandler::class,
        'purge' => 'delete',
        // Sessionerna ligger i databasen; versionen räknas också upp.
        'session_revocation' => 'both',
        'route_middleware' => ['throttle:30,1'],
        // Schemaläggs i routes/console.php oavsett om mottagaren är påslagen.
        'schedule' => false,
    ],

    'security_headers' => [
        'referrer_policy' => 'same-origin',
        'csp' => [
            // auth.boma.nu levererar skriptet och ramen för inloggningsrutan.
            'add' => [
                'script-src' => [$issuer],
                'frame-src' => [$issuer],
            ],
        ],
    ],
];
