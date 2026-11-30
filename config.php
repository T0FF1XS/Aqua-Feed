<?php
declare(strict_types=1);

/**
 * AquaFeed database connection (MySQLi Object-Oriented).
 * Default XAMPP settings connect to 'aquafeed_db' on 127.0.0.1.
 * Environment variables override any of the defaults.
 */

mysqli_report(MYSQLI_REPORT_OFF);

$dbHost = getenv('AQUAFEED_DB_HOST') ?: '127.0.0.1';
$dbPort = (int) (getenv('AQUAFEED_DB_PORT') ?: 3306);
$dbUser = getenv('AQUAFEED_DB_USER') ?: 'root';
$dbPass = getenv('AQUAFEED_DB_PASS');
$dbPass = $dbPass === false ? '' : $dbPass;
$dbName = getenv('AQUAFEED_DB_NAME') ?: 'aquafeed_db';

$conn = @new mysqli($dbHost, $dbUser, $dbPass, $dbName, $dbPort);
// Capture this before any fallback attempt; mysqli error state can be replaced
// by a later failed connection.
$dbError = $conn->connect_errno === 0
    ? ''
    : (string) ($conn->connect_error ?? 'Unknown MySQL connection error (' . $conn->connect_errno . ')');

// Backwards compatibility: older installs imported the database as smart_fish_feeder_db.
// Unknown database (1049) is the only case where a fallback is attempted.
if ($conn->connect_errno === 1049 && $dbName === 'aquafeed_db') {
    $legacyConn = @new mysqli($dbHost, $dbUser, $dbPass, 'smart_fish_feeder_db', $dbPort);
    if ($legacyConn->connect_errno === 0) {
        $conn = $legacyConn;
        $dbName = 'smart_fish_feeder_db';
        $dbError = '';
    }
}

if ($dbError === '') {
    $conn->set_charset('utf8mb4');
    $conn->query("SET time_zone = '+08:00'");
}

/**
 * Returns the object-oriented MySQLi connection instance.
 * Throws a RuntimeException if the connection is not active.
 */
function db(): mysqli
{
    global $conn, $dbError;
    if (!$conn instanceof mysqli || $dbError !== '') {
        throw new RuntimeException('Database Connection Failed: ' . ($dbError !== '' ? $dbError : 'not initialized'));
    }
    return $conn;
}

/**
 * Creates the feed-command queue on first use. This is additive only and never
 * changes existing tables, so the original schema can be imported unchanged.
 */
function ensure_device_commands_table(mysqli $conn): void
{
    $sql = 'CREATE TABLE IF NOT EXISTS device_commands (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        device_id INT UNSIGNED NOT NULL,
        user_id INT UNSIGNED NOT NULL,
        command VARCHAR(32) NOT NULL DEFAULT \'feed\',
        food_amount DECIMAL(6,2) NOT NULL DEFAULT 0.00,
        status VARCHAR(16) NOT NULL DEFAULT \'pending\',
        created_at DATETIME NOT NULL,
        sent_at DATETIME NULL DEFAULT NULL,
        completed_at DATETIME NULL DEFAULT NULL,
        PRIMARY KEY (id),
        KEY idx_device_commands_device_status (device_id, status, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    if (!$conn->query($sql)) {
        throw new RuntimeException('Unable to prepare the command queue: ' . $conn->error);
    }
}
