<?php
/**
 * Configuración compartida de conexiones PDO y zona horaria de la aplicación.
 */
final class AppDatabase
{
    public static function connect(string $database): PDO
    {
        date_default_timezone_set('America/Bogota');

        $host = getenv('DB_HOST') ?: 'homecrop-db';
        $user = getenv('DB_USER');
        $password = getenv('DB_PASSWORD');
        if ($user === false || $user === '' || $password === false) {
            throw new RuntimeException('Falta configurar DB_USER o DB_PASSWORD.');
        }

        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $host, $database);
        $connection = new PDO($dsn, $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4',
        ]);
        $connection->exec("SET time_zone = '-05:00'");
        return $connection;
    }
}
