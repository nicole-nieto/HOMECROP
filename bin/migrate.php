<?php
declare(strict_types=1);

require_once __DIR__ . '/../dashboard/bd/Database.php';

try {
    $database = AppDatabase::connect(getenv('APP_DB_NAME') ?: 'crud_2019');

    $applicationUser = getenv('APP_DB_USER');
    $applicationPassword = getenv('APP_DB_PASSWORD');
    $loginDatabase = getenv('DB_NAME') ?: 'login_2019';
    $applicationDatabase = getenv('APP_DB_NAME') ?: 'crud_2019';
    foreach (['APP_DB_USER' => $applicationUser, 'DB_NAME' => $loginDatabase,
        'APP_DB_NAME' => $applicationDatabase] as $name => $identifier) {
        if (!is_string($identifier) || !preg_match('/^[A-Za-z0-9_]+$/', $identifier)) {
            throw new RuntimeException("El valor de configuración $name no es un identificador válido.");
        }
    }
    if (strlen($applicationUser) > 32 || strcasecmp($applicationUser, 'root') === 0) {
        throw new RuntimeException('APP_DB_USER debe ser una cuenta de aplicación y tener máximo 32 caracteres.');
    }
    if (!is_string($applicationPassword) || $applicationPassword === '') {
        throw new RuntimeException('Falta configurar APP_DB_PASSWORD para crear el usuario de la aplicación.');
    }

    $quotedUser = '`' . $applicationUser . '`@\'%\'';
    $quotedPassword = $database->quote($applicationPassword);
    $database->exec("CREATE USER IF NOT EXISTS $quotedUser IDENTIFIED BY $quotedPassword");
    $database->exec("ALTER USER $quotedUser IDENTIFIED BY $quotedPassword");
    foreach (array_unique([$loginDatabase, $applicationDatabase]) as $databaseName) {
        $database->exec("GRANT SELECT, INSERT, UPDATE, DELETE ON `$databaseName`.* TO $quotedUser");
    }

    $database->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
        version VARCHAR(190) NOT NULL PRIMARY KEY,
        applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $applied = $database->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
    $applied = array_fill_keys($applied, true);
    $files = glob(__DIR__ . '/../database/migrations/*.php') ?: [];
    sort($files, SORT_STRING);

    foreach ($files as $file) {
        $version = basename($file, '.php');
        if (isset($applied[$version])) {
            continue;
        }

        $migration = require $file;
        if (!is_callable($migration)) {
            throw new RuntimeException("La migración $version no devuelve una función.");
        }

        $migration($database);
        $statement = $database->prepare('INSERT INTO schema_migrations (version) VALUES (?)');
        $statement->execute([$version]);
        fwrite(STDOUT, "Migración aplicada: $version\n");
    }
} catch (Throwable $error) {
    fwrite(STDERR, "Error de migración: {$error->getMessage()}\n");
    exit(1);
}
