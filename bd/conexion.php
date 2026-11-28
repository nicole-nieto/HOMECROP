<?php
require_once __DIR__ . '/../dashboard/bd/Database.php';

class Conexion
{
    public static function Conectar(): PDO
    {
        return AppDatabase::connect(getenv('DB_NAME') ?: 'login_2019');
    }
}
