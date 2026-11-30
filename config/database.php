
<?php

// ==========================================
// SAMMS DATABASE CONNECTION
// ==========================================

// Load private database configuration.
$localConfigFile = __DIR__ . '/database.local.php';

if (file_exists($localConfigFile)) {
    $dbConfig = require $localConfigFile;
} else {
    // Fallback for environments using server environment variables.
    $dbConfig = [
        'host' => getenv('DB_HOST') ?: '',
        'dbname' => getenv('DB_NAME') ?: '',
        'username' => getenv('DB_USERNAME') ?: '',
        'password' => getenv('DB_PASSWORD') ?: '',
        'charset' => getenv('DB_CHARSET') ?: 'utf8mb4'
    ];
}

// Check that required settings are available.
$requiredSettings = ['host', 'dbname', 'username', 'password', 'charset'];

foreach ($requiredSettings as $setting) {
    if (!array_key_exists($setting, $dbConfig)) {
        error_log('SAMMS database configuration is missing: ' . $setting);
        die('Database configuration is incomplete.');
    }
}

$host = $dbConfig['host'];
$dbname = $dbConfig['dbname'];
$username = $dbConfig['username'];
$password = $dbConfig['password'];
$charset = $dbConfig['charset'];

// Database connection string.
$dsn = "mysql:host={$host};dbname={$dbname};charset={$charset}";

// PDO settings.
$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

// Establish database connection.
try {
    $pdo = new PDO(
        $dsn,
        $username,
        $password,
        $options
    );

} catch (PDOException $e) {

    // Keep technical errors in the server log.
    error_log($e->getMessage());

    // Show a safe message to visitors.
    die('Database connection failed. Please check your database settings.');
}
