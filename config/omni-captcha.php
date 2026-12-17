<?php

$env = static function ($name, $default = null) {
    return $_ENV[$name] ?? (getenv($name) !== false ? getenv($name) : $default);
};

return [
    'provider' => $env('CAPTCHA_PROVIDER', 'recaptcha'),
    'enabled' => $env('CAPTCHA_ENABLED', $env('GOOGLE_RECAPTCHA_ENABLED', true)),
    'providers' => [
        'recaptcha' => [
            'site_key' => $env('GOOGLE_RECAPTCHA_SITE_KEY'),
            'secret_key' => $env('GOOGLE_RECAPTCHA_SECRET_KEY'),
            'mode' => $env('GOOGLE_RECAPTCHA_MODE', 'checkbox'),
            'action' => $env('GOOGLE_RECAPTCHA_ACTION'),
            'minimum_score' => $env('GOOGLE_RECAPTCHA_MINIMUM_SCORE'),
        ],
        'enterprise' => [
            'site_key' => $env('GOOGLE_RECAPTCHA_SITE_KEY'),
            'project_id' => $env('GOOGLE_CLOUD_PROJECT'),
            'mode' => $env('GOOGLE_RECAPTCHA_MODE', 'score'),
            'action' => $env('GOOGLE_RECAPTCHA_ACTION'),
            'minimum_score' => $env('GOOGLE_RECAPTCHA_MINIMUM_SCORE'),
        ],
        'turnstile' => [
            'site_key' => $env('TURNSTILE_SITE_KEY'),
            'secret_key' => $env('TURNSTILE_SECRET_KEY'),
        ],
    ],
];
