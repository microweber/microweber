<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Callback URL Builder
    |--------------------------------------------------------------------------
    |
    | A callable that receives the provider name and returns the full
    | OAuth callback URL. When null the package uses:
    |   url('api/social_login_process?provider=' . $provider)
    |
    */
    'callback_url_builder' => null,

    /*
    |--------------------------------------------------------------------------
    | Providers
    |--------------------------------------------------------------------------
    |
    | Each key is a provider name (facebook, google, github, twitter,
    | linkedin, microweber). Credentials are read from the environment so a
    | deployment only needs to drop the keys into its .env — no code change:
    |
    |   GOOGLE_CLIENT_ID=...        GOOGLE_CLIENT_SECRET=...
    |   FACEBOOK_CLIENT_ID=...      FACEBOOK_CLIENT_SECRET=...
    |   GITHUB_CLIENT_ID=...        GITHUB_CLIENT_SECRET=...
    |   TWITTER_CLIENT_ID=...       TWITTER_CLIENT_SECRET=...
    |   LINKEDIN_CLIENT_ID=...      LINKEDIN_CLIENT_SECRET=...
    |   MW_LOGIN_CLIENT_ID=...      MW_LOGIN_CLIENT_SECRET=...
    |
    | A provider turns on automatically once its *_CLIENT_ID is present. To
    | force it off while keys are set, add <PROVIDER>_LOGIN_ENABLED=false.
    | (The login button also requires the keys to be non-empty, so an enabled
    | provider with blank credentials still stays hidden.)
    |
    */
    'providers' => [

        'facebook' => [
            'enabled'       => env('FACEBOOK_LOGIN_ENABLED', filled(env('FACEBOOK_CLIENT_ID'))),
            'client_id'     => env('FACEBOOK_CLIENT_ID', ''),
            'client_secret' => env('FACEBOOK_CLIENT_SECRET', ''),
        ],

        'google' => [
            'enabled'       => env('GOOGLE_LOGIN_ENABLED', filled(env('GOOGLE_CLIENT_ID'))),
            'client_id'     => env('GOOGLE_CLIENT_ID', ''),
            'client_secret' => env('GOOGLE_CLIENT_SECRET', ''),
        ],

        'github' => [
            'enabled'       => env('GITHUB_LOGIN_ENABLED', filled(env('GITHUB_CLIENT_ID'))),
            'client_id'     => env('GITHUB_CLIENT_ID', ''),
            'client_secret' => env('GITHUB_CLIENT_SECRET', ''),
        ],

        'twitter' => [
            'enabled'       => env('TWITTER_LOGIN_ENABLED', filled(env('TWITTER_CLIENT_ID'))),
            'client_id'     => env('TWITTER_CLIENT_ID', ''),
            'client_secret' => env('TWITTER_CLIENT_SECRET', ''),
        ],

        'linkedin' => [
            'enabled'       => env('LINKEDIN_LOGIN_ENABLED', filled(env('LINKEDIN_CLIENT_ID'))),
            'client_id'     => env('LINKEDIN_CLIENT_ID', ''),
            'client_secret' => env('LINKEDIN_CLIENT_SECRET', ''),
        ],

        'microweber' => [
            'enabled'       => env('MW_LOGIN_ENABLED', filled(env('MW_LOGIN_CLIENT_ID'))),
            'client_id'     => env('MW_LOGIN_CLIENT_ID', ''),
            'client_secret' => env('MW_LOGIN_CLIENT_SECRET', ''),
            'server_url'    => env('MW_LOGIN_SERVER_URL', 'https://mwlogin.com'),
        ],
    ],
];