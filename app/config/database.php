<?php
declare(strict_types=1);

function miawtip_database(): PDO
{
    static $connection = null;
    if ($connection instanceof PDO) {
        return $connection;
    }

    $host = getenv('MIAWTIP_DB_HOST') ?: '127.0.0.1';
    $port = getenv('MIAWTIP_DB_PORT') ?: '3306';
    $database = getenv('MIAWTIP_DB_NAME') ?: 'miawtip';
    $username = getenv('MIAWTIP_DB_USER') ?: 'root';
    $password = getenv('MIAWTIP_DB_PASSWORD');

    try {
        $connection = new PDO(
            "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
            $username,
            $password === false ? '' : $password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
    } catch (PDOException $error) {
        error_log('MiawTip MySQL connection failed: ' . $error->getMessage());
        throw $error;
    }

    return $connection;
}
