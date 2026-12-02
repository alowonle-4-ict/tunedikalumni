<?php
/**
 * TUNEDIK — Database Configuration
 * Edit only the four constants below to match your hosting credentials.
 */

define('DB_HOST', 'localhost');
define('DB_PORT', '3306');             // MySQL is on 3307 (not default 3306)
define('DB_USER', 'your_db_user');     // created by start-local.bat
define('DB_PASS', 'your_db_password'); // created by start-local.bat
define('DB_NAME', 'your_db_name');       // created by start-local.bat

/**
 * Returns a shared PDO instance (singleton).
 */
function getDB(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        try {
            $pdo = new PDO(
                'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
        } catch (PDOException $e) {
            // In production, log this instead of echoing.
            error_log('DB connection failed: ' . $e->getMessage());
            die('<h3 style="font-family:sans-serif;color:#c00">Database connection error. Please contact the administrator.</h3>');
        }
    }

    return $pdo;
}
