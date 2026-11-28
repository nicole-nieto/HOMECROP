<?php
require_once __DIR__ . '/Database.php';

class Conexion
{
    public static function Conectar(): PDO
    {
        return AppDatabase::connect(getenv('APP_DB_NAME') ?: 'crud_2019');
    }
}
