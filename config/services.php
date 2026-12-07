<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'authentik' => [
        'base_url' => env('AUTHENTIK_BASE_URL'),
        'client_id' => env('AUTHENTIK_CLIENT_ID'),
        'client_secret' => env('AUTHENTIK_CLIENT_SECRET'),
        'redirect' => env('AUTHENTIK_REDIRECT_URI', 'http://localhost:8000/auth/authentik/callback'),

        // Cuenta de servicio (repository-sync): ver y crear usuarios, y
        // agregar o sacar miembros del grupo de Documenta. Sin token o sin
        // grupo la app sigue funcionando: el aprovisionamiento no se intenta.
        'api_token' => env('AUTHENTIK_API_TOKEN'),

        // DOC-35: cuenta de servicio documenta-cambio-contrasena, con un solo permiso
        // (reset_user_password + view_user). Solo cambia la contraseña de quien tiene
        // la sesión abierta. Sin token, «Cambiar contraseña» no se ofrece.
        'password_token' => env('AUTHENTIK_PASSWORD_TOKEN'),

        // UUID (no el nombre) del grupo de acceso de este entorno:
        // «Documenta Local», «Documenta Pruebas» o «Documenta» (DOC-22).
        'grupo_id' => env('AUTHENTIK_GRUPO_ID'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
