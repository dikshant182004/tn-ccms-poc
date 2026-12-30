<?php
declare(strict_types=1);

function getPdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = envVal('DB_HOST', '127.0.0.1');
    $port = envVal('DB_PORT', '5432');
    $name = envVal('DB_NAME', 'tn_ccms');
    $user = envVal('DB_USER', 'postgres');
    $pass = envVal('DB_PASS', 'postgres');

    $dsn = "pgsql:host={$host};port={$port};dbname={$name}";
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}
