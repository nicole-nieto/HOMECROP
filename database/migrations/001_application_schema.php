<?php
declare(strict_types=1);

return static function (PDO $db): void {
    $tables = [
        "CREATE TABLE IF NOT EXISTS lecturas_eventos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            fecha DATE NOT NULL,
            ocurrio_el DATETIME NOT NULL,
            temperatura DECIMAL(10,2) NULL,
            n_temp INT NULL,
            humedad DECIMAL(10,2) NULL,
            n_hum INT NULL,
            INDEX idx_fecha (fecha),
            INDEX idx_ocurrio (ocurrio_el)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS lecturas_diarias (
            fecha DATE PRIMARY KEY,
            temperatura DECIMAL(10,2) NULL,
            n_temp INT NULL,
            humedad DECIMAL(10,2) NULL,
            n_hum INT NULL,
            updated_at DATETIME NOT NULL,
            first_at DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS alert_settings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            min_temp DECIMAL(10,2) NULL,
            max_temp DECIMAL(10,2) NULL,
            min_hum DECIMAL(10,2) NULL,
            max_hum DECIMAL(10,2) NULL,
            updated_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS reportes_diarios (
            fecha DATE PRIMARY KEY,
            ruta VARCHAR(255) NOT NULL,
            generado_el DATETIME NOT NULL,
            generado_por VARCHAR(50) NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS puntos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            nombre VARCHAR(100) NOT NULL,
            usuario VARCHAR(50) NULL,
            n_temp INT NULL,
            n_hum INT NULL,
            descripcion VARCHAR(255) NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS user_settings (
            usuario VARCHAR(255) NOT NULL PRIMARY KEY,
            show_popups TINYINT(1) NOT NULL DEFAULT 1
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS messages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            sender VARCHAR(255) NOT NULL,
            recipient VARCHAR(255) DEFAULT NULL,
            message TEXT NOT NULL,
            created_at DATETIME NOT NULL,
            is_read TINYINT(1) NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS audit_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            tipo ENUM('CREATE','UPDATE','DELETE','ALERTA') NOT NULL,
            tabla_afectada VARCHAR(64) NOT NULL,
            registro_id INT NULL,
            descripcion VARCHAR(255) NOT NULL,
            ocurrido_el DATETIME NOT NULL,
            usuario VARCHAR(50) NOT NULL,
            INDEX idx_audit_ocurrido (ocurrido_el)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS api_tokens (
            id INT AUTO_INCREMENT PRIMARY KEY,
            token_hash CHAR(64) NOT NULL,
            token_prefix VARCHAR(12) NOT NULL,
            descripcion VARCHAR(255) NULL,
            activo TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_api_tokens_hash (token_hash)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];

    foreach ($tables as $sql) {
        $db->exec($sql);
    }

    $columns = $db->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'api_tokens'")->fetchAll(PDO::FETCH_COLUMN);
    $columns = array_fill_keys($columns, true);

    if (isset($columns['token']) && !isset($columns['token_hash'])) {
        $db->exec('ALTER TABLE api_tokens ADD COLUMN token_hash CHAR(64) NULL AFTER id');
        $db->exec('ALTER TABLE api_tokens ADD COLUMN token_prefix VARCHAR(12) NULL AFTER token_hash');
        $columns['token_hash'] = true;
        $columns['token_prefix'] = true;
    } elseif (isset($columns['token']) && !isset($columns['token_prefix'])) {
        $db->exec('ALTER TABLE api_tokens ADD COLUMN token_prefix VARCHAR(12) NULL AFTER token_hash');
        $columns['token_prefix'] = true;
    }

    if (isset($columns['token'])) {
        $db->exec("UPDATE api_tokens SET
            token_hash = COALESCE(token_hash, SHA2(token, 256)),
            token_prefix = COALESCE(token_prefix, LEFT(token, 12))");
        $db->exec('ALTER TABLE api_tokens MODIFY token_hash CHAR(64) NOT NULL');
        $db->exec('ALTER TABLE api_tokens MODIFY token_prefix VARCHAR(12) NOT NULL');
        $db->exec('ALTER TABLE api_tokens DROP COLUMN token');
    }

    $indexes = $db->query("SELECT INDEX_NAME FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'api_tokens'")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('uq_api_tokens_hash', $indexes, true)) {
        $db->exec('CREATE UNIQUE INDEX uq_api_tokens_hash ON api_tokens (token_hash)');
    }
};
