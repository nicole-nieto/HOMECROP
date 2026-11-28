<?php
require_once __DIR__ . '/Database.php';

/**
 * Conexión a la base de datos de login (login_2019). Se separa esta
 * conexión de la conexión principal para facilitar el mantenimiento de
 * credenciales y esquemas independientes.
 */
class ConexionLogin {
    public static function Conectar(): PDO {
        return AppDatabase::connect(getenv('DB_NAME') ?: 'login_2019');
    }
}
