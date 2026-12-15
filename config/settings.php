<?php

/*
|--------------------------------------------------------------------------
| Setări gestionate din /admin/settings
|--------------------------------------------------------------------------
|
| Valorile se scriu în ./secrets/resume.env (SECRETS_ENV_FILE). O valoare care
| există deja (în mediu, .env, docker-compose sau în fișier) este blocată și
| mascată; din interfață se pot completa doar valorile lipsă sau goale.
|
| type: text | secret | url | email | integer | select
|
*/

return [
    'groups' => [
        'application' => [
            'label' => 'Application',
            'keys' => [
                'APP_NAME' => ['type' => 'text', 'label' => 'Application name'],
                'APP_URL' => ['type' => 'url', 'label' => 'Public URL'],
            ],
        ],
        'mail' => [
            'label' => 'Email sending',
            'keys' => [
                'MAIL_MAILER' => ['type' => 'select', 'label' => 'Mailer', 'options' => ['smtp', 'sendmail', 'postmark', 'resend', 'ses', 'log']],
                'MAIL_HOST' => ['type' => 'text', 'label' => 'SMTP host'],
                'MAIL_PORT' => ['type' => 'integer', 'label' => 'SMTP port'],
                'MAIL_SCHEME' => ['type' => 'select', 'label' => 'SMTP scheme', 'options' => ['smtp', 'smtps']],
                'MAIL_USERNAME' => ['type' => 'text', 'label' => 'SMTP username'],
                'MAIL_PASSWORD' => ['type' => 'secret', 'label' => 'SMTP password'],
                'MAIL_FROM_ADDRESS' => ['type' => 'email', 'label' => 'Sender address'],
                'MAIL_FROM_NAME' => ['type' => 'text', 'label' => 'Sender name'],
                'POSTMARK_API_KEY' => ['type' => 'secret', 'label' => 'Postmark API key'],
                'RESEND_API_KEY' => ['type' => 'secret', 'label' => 'Resend API key'],
            ],
        ],
        'ai' => [
            'label' => 'CV import with AI',
            'keys' => [
                'CV_IMPORT_AI_DRIVER' => ['type' => 'select', 'label' => 'AI provider', 'options' => ['anthropic', 'openai', 'ollama']],
                'CV_IMPORT_AI_MODEL' => ['type' => 'text', 'label' => 'Model'],
                'ANTHROPIC_API_KEY' => ['type' => 'secret', 'label' => 'Anthropic API key'],
                'OPENAI_API_KEY' => ['type' => 'secret', 'label' => 'OpenAI API key'],
                'OLLAMA_URL' => ['type' => 'url', 'label' => 'Ollama URL'],
            ],
        ],
        'captcha' => [
            'label' => 'Anti-bot protection (captcha)',
            'keys' => [
                'CAPTCHA_PROVIDER' => ['type' => 'select', 'label' => 'Captcha provider (if both are set)', 'options' => ['turnstile', 'recaptcha']],
                'TURNSTILE_SITE_KEY' => ['type' => 'text', 'label' => 'Turnstile site key'],
                'TURNSTILE_SECRET' => ['type' => 'secret', 'label' => 'Turnstile secret key'],
                'RECAPTCHA_SITE_KEY' => ['type' => 'text', 'label' => 'reCAPTCHA site key'],
                'RECAPTCHA_SECRET' => ['type' => 'secret', 'label' => 'reCAPTCHA secret key'],
            ],
        ],
        'notifications' => [
            'label' => 'Notification log',
            'keys' => [
                'NOTIFICATION_LOG_RETENTION_DAYS' => ['type' => 'integer', 'label' => 'Keep sent notifications (days)'],
            ],
        ],
    ],
];
