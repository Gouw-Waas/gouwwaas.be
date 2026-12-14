<?php

/*
 * Writes the production .env from environment variables (GitHub secrets).
 * Usage: php .github/scripts/production-env.php <output-file>
 */

$output = $argv[1] ?? exit("Usage: php production-env.php <output-file>\n");

$required = ['APP_KEY', 'APP_URL', 'DB_HOST', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'];

foreach ($required as $name) {
    if (getenv($name) === false || getenv($name) === '') {
        fwrite(STDERR, "Missing required secret: $name\n");
        exit(1);
    }
}

$env = [
    'APP_NAME' => 'Gouw Waas',
    'APP_ENV' => 'production',
    'APP_DEBUG' => 'false',
    'APP_KEY' => getenv('APP_KEY'),
    'APP_URL' => getenv('APP_URL'),
    'APP_LOCALE' => 'nl',
    'APP_FALLBACK_LOCALE' => 'en',

    'LOG_CHANNEL' => 'daily',
    'LOG_LEVEL' => 'warning',

    'DB_CONNECTION' => getenv('DB_CONNECTION') ?: 'mysql',
    'DB_HOST' => getenv('DB_HOST'),
    'DB_PORT' => getenv('DB_PORT') ?: '3306',
    'DB_DATABASE' => getenv('DB_DATABASE'),
    'DB_USERNAME' => getenv('DB_USERNAME'),
    'DB_PASSWORD' => getenv('DB_PASSWORD'),

    'SESSION_DRIVER' => 'database',
    'SESSION_LIFETIME' => '120',
    'SESSION_ENCRYPT' => 'true',
    'SESSION_SECURE_COOKIE' => 'true',
    'CACHE_STORE' => 'database',
    'QUEUE_CONNECTION' => 'database',
    'FILESYSTEM_DISK' => 'local',

    // Without MAIL_HOST, e-mails (password resets) are only written to the log.
    'MAIL_MAILER' => getenv('MAIL_HOST') ? 'smtp' : 'log',
    'MAIL_HOST' => getenv('MAIL_HOST') ?: '127.0.0.1',
    'MAIL_PORT' => getenv('MAIL_PORT') ?: '587',
    'MAIL_USERNAME' => getenv('MAIL_USERNAME') ?: '',
    'MAIL_PASSWORD' => getenv('MAIL_PASSWORD') ?: '',
    'MAIL_FROM_ADDRESS' => getenv('MAIL_FROM_ADDRESS') ?: 'gouwbureau@gouwwaas.be',
    'MAIL_FROM_NAME' => 'Gouw Waas',

    // Online payments for activities (live_… key in production). Without it, paid
    // activities can't be paid for: the checkout shows an error.
    'MOLLIE_API_KEY' => getenv('MOLLIE_API_KEY') ?: '',

    // Logging in with the scouts account (Keycloak). Without the client id or the secret,
    // that login fails.
    'KEYCLOAK_CLIENT_ID' => getenv('KEYCLOAK_CLIENT_ID') ?: '',
    'KEYCLOAK_CLIENT_SECRET' => getenv('KEYCLOAK_CLIENT_SECRET') ?: '',
];

// Base URL and realm have defaults in config/services.php: only write them when set,
// since an empty value would override that default.
foreach (['KEYCLOAK_BASE_URL', 'KEYCLOAK_REALM'] as $name) {
    if (getenv($name) !== false && getenv($name) !== '') {
        $env[$name] = getenv($name);
    }
}

$lines = [];

foreach ($env as $name => $value) {
    if (preg_match('/[\r\n]/', $value)) {
        fwrite(STDERR, "Secret $name must not contain line breaks\n");
        exit(1);
    }

    // Double quotes with \, " and $ escaped survive phpdotenv parsing unchanged.
    $lines[] = $name . '="' . addcslashes($value, '\\"$') . '"';
}

umask(077);
file_put_contents($output, implode("\n", $lines) . "\n");
