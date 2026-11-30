<?php

// Loads private SMTP credentials. Keep mail.local.php out of public source control.
$localMailConfigPath = __DIR__ . '/mail.local.php';

if (!is_file($localMailConfigPath)) {
    throw new RuntimeException(
        'SAMMS mail configuration is missing. Create config/mail.local.php first.'
    );
}

$mailConfig = require $localMailConfigPath;

if (!is_array($mailConfig)) {
    throw new RuntimeException('SAMMS mail configuration must return an array.');
}

$requiredKeys = [
    'smtp_host',
    'smtp_port',
    'smtp_username',
    'smtp_password',
    'from_email',
    'from_name'
];

foreach ($requiredKeys as $key) {
    if (!array_key_exists($key, $mailConfig)) {
        throw new RuntimeException('Missing SAMMS mail configuration value: ' . $key);
    }
}

foreach (['smtp_host', 'smtp_username', 'smtp_password', 'from_email', 'from_name'] as $key) {
    if (!is_string($mailConfig[$key]) || trim($mailConfig[$key]) === '') {
        throw new RuntimeException('Invalid SAMMS mail configuration value: ' . $key);
    }
}

$port = filter_var($mailConfig['smtp_port'], FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => 65535]
]);

if ($port === false) {
    throw new RuntimeException('Invalid SAMMS SMTP port.');
}

if (!filter_var($mailConfig['smtp_username'], FILTER_VALIDATE_EMAIL)) {
    throw new RuntimeException('The SAMMS SMTP username must be a valid email address.');
}

if (!filter_var($mailConfig['from_email'], FILTER_VALIDATE_EMAIL)) {
    throw new RuntimeException('The SAMMS sender address must be a valid email address.');
}

$mailConfig['smtp_port'] = $port;

return $mailConfig;
