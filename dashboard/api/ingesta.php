<?php
declare(strict_types=1);

require_once __DIR__ . '/../bd/api.php';
require_once __DIR__ . '/../bd/conexion.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    api_json(['ok' => false, 'error' => 'Método no permitido; use POST'], 405);
}

$msg = trim((string)($_POST['msg'] ?? ''));
if ($msg === '') {
    api_json(['ok' => false, 'error' => 'Falta el parámetro msg'], 400);
}
if (strlen($msg) > 2048) {
    api_json(['ok' => false, 'error' => 'El mensaje supera el tamaño permitido'], 413);
}

try {
    $db = Conexion::Conectar();
    require_ingest_token($db);

    $mapping = [
        'temperatura' => 'temperatura', 'temp' => 'temperatura', 't' => 'temperatura',
        'n_temp' => 'n_temp', 'nt' => 'n_temp', 'num_t' => 'n_temp', 'numero_t' => 'n_temp',
        'humedad' => 'humedad', 'hum' => 'humedad', 'h' => 'humedad',
        'n_hum' => 'n_hum', 'nh' => 'n_hum', 'num_h' => 'n_hum', 'numero_h' => 'n_hum',
    ];
    $values = ['temperatura' => null, 'n_temp' => null, 'humedad' => null, 'n_hum' => null];
    $pairs = preg_split('/[,;\s]+/', $msg, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    foreach ($pairs as $pair) {
        $parts = preg_split('/[=:]/', $pair, 2);
        if (count($parts) !== 2) {
            continue;
        }
        [$key, $value] = array_map('trim', $parts);
        $key = strtolower($key);
        if (isset($mapping[$key]) && $value !== '') {
            $values[$mapping[$key]] = $value;
        }
    }

    $errors = [];
    if ($values['temperatura'] === null && $values['humedad'] === null) {
        $errors[] = 'El mensaje debe incluir temperatura o humedad';
    }
    foreach (['temperatura' => [-50, 125], 'humedad' => [0, 100]] as $field => [$minimum, $maximum]) {
        $value = $values[$field];
        if ($value === null) {
            continue;
        }
        if (!is_numeric($value)) {
            $errors[] = "$field debe ser un número (se recibió '$value')";
        } elseif ((float)$value < $minimum || (float)$value > $maximum) {
            $errors[] = "$field fuera del rango permitido ($minimum a $maximum), se recibió $value";
        }
    }
    foreach (['n_temp', 'n_hum'] as $field) {
        if ($values[$field] !== null && filter_var($values[$field], FILTER_VALIDATE_INT) === false) {
            $errors[] = "$field debe ser un número entero (se recibió '{$values[$field]}')";
        }
    }
    if ($errors !== []) {
        api_json(['ok' => false, 'error' => 'Datos inválidos', 'detalles' => $errors], 400);
    }

    $now = new DateTimeImmutable('now', new DateTimeZone('America/Bogota'));
    $date = $now->format('Y-m-d');
    $timestamp = $now->format('Y-m-d H:i:s');

    $insert = $db->prepare('INSERT INTO lecturas_eventos
        (fecha, ocurrio_el, temperatura, n_temp, humedad, n_hum) VALUES (?, ?, ?, ?, ?, ?)');
    $insert->execute([
        $date,
        $timestamp,
        $values['temperatura'],
        $values['n_temp'],
        $values['humedad'],
        $values['n_hum'],
    ]);
    $eventId = (int)$db->lastInsertId();

    try {
        $settings = $db->query('SELECT min_temp, max_temp, min_hum, max_hum
            FROM alert_settings ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
        if ($settings) {
            $temperature = is_numeric($values['temperatura']) ? (float)$values['temperatura'] : null;
            $humidity = is_numeric($values['humedad']) ? (float)$values['humedad'] : null;
            $outOfRange = ($temperature !== null && (
                ($settings['min_temp'] !== null && $temperature < (float)$settings['min_temp']) ||
                ($settings['max_temp'] !== null && $temperature > (float)$settings['max_temp'])
            )) || ($humidity !== null && (
                ($settings['min_hum'] !== null && $humidity < (float)$settings['min_hum']) ||
                ($settings['max_hum'] !== null && $humidity > (float)$settings['max_hum'])
            ));

            if ($outOfRange) {
                require_once __DIR__ . '/../bd/logs.php';
                $details = [];
                if ($temperature !== null) $details[] = 'T=' . $temperature . '°C';
                if ($humidity !== null) $details[] = 'H=' . $humidity . '%';
                log_event('ALERTA', 'lecturas_eventos', $eventId,
                    'Lectura fuera de rango: ' . implode(', ', $details), 'api');
            }
        }
    } catch (Throwable $error) {
        error_log('No se pudo evaluar la alerta de telemetría: ' . $error->getMessage());
    }

    $upsert = $db->prepare('INSERT INTO lecturas_diarias
        (fecha, temperatura, n_temp, humedad, n_hum, updated_at, first_at)
        VALUES (:fecha, :temperatura, :n_temp, :humedad, :n_hum, :updated_at, :first_at)
        ON DUPLICATE KEY UPDATE
            temperatura = COALESCE(:temperatura_up, temperatura),
            n_temp = COALESCE(:n_temp_up, n_temp),
            humedad = COALESCE(:humedad_up, humedad),
            n_hum = COALESCE(:n_hum_up, n_hum),
            updated_at = :updated_at_dup,
            first_at = IF(first_at IS NULL, :first_at_dup, first_at)');
    foreach (['fecha' => $date, 'temperatura' => $values['temperatura'], 'n_temp' => $values['n_temp'],
        'humedad' => $values['humedad'], 'n_hum' => $values['n_hum'], 'updated_at' => $timestamp,
        'first_at' => $timestamp, 'temperatura_up' => $values['temperatura'], 'n_temp_up' => $values['n_temp'],
        'humedad_up' => $values['humedad'], 'n_hum_up' => $values['n_hum'], 'updated_at_dup' => $timestamp,
        'first_at_dup' => $timestamp] as $parameter => $value) {
        $upsert->bindValue(':' . $parameter, $value);
    }
    $upsert->execute();

    api_json([
        'ok' => true,
        'fecha' => $date,
        'registrado_en' => $timestamp,
        'zona_horaria' => 'America/Bogota',
        'valores' => $values,
    ]);
} catch (Throwable $error) {
    error_log('ingesta.php: ' . $error->getMessage());
    api_json(['ok' => false, 'error' => 'Error al guardar en la base de datos'], 500);
}
