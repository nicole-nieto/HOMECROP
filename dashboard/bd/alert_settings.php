<?php
/**
 * API para gestionar la configuración de alertas de temperatura y humedad.
 *
 * Este endpoint permite obtener y actualizar los rangos de alerta que se
 * utilizan para resaltar lecturas fuera de los límites establecidos. Los
 * rangos se almacenan en la tabla `alert_settings` con las columnas
 * `min_temp`, `max_temp`, `min_hum` y `max_hum`. Sólo los usuarios con
 * rol de administrador pueden actualizar los valores. Al consultar sin
 * haber configurado previamente, se devuelven valores nulos para cada
 * rango, lo que indica que no se aplican límites por defecto.
 *
 * Parámetros de entrada:
 *   - fn=get  : Devuelve el registro de configuración más reciente.
 *   - fn=save : Guarda un nuevo registro con los valores recibidos por POST.
 *               Requiere autenticación de administrador.
 */

// Iniciar la sesión si aún no está activa para poder leer el rol del usuario.
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

// Ocultar avisos y warnings para no romper la salida JSON
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', '0');

// Todas las respuestas serán JSON
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/auth.php';

$fn = isset($_GET['fn']) ? (string)$_GET['fn'] : '';

try {
    $db = Conexion::Conectar();
    if ($fn === 'get') {
        // Obtener la configuración más reciente. Si no existe, devolver nulos.
        $stmt = $db->query("SELECT min_temp, max_temp, min_hum, max_hum FROM alert_settings ORDER BY id DESC LIMIT 1");
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            $row = [
                'min_temp' => null,
                'max_temp' => null,
                'min_hum'  => null,
                'max_hum'  => null
            ];
        }
        echo json_encode($row, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($fn === 'save') {
        // Sólo los administradores pueden modificar los rangos
        if (!is_admin()) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msg' => 'Permiso denegado']);
            exit;
        }
        // Extraer valores del cuerpo de la petición POST
        $min_temp = isset($_POST['min_temp']) ? trim((string)$_POST['min_temp']) : null;
        $max_temp = isset($_POST['max_temp']) ? trim((string)$_POST['max_temp']) : null;
        $min_hum  = isset($_POST['min_hum'])  ? trim((string)$_POST['min_hum'])  : null;
        $max_hum  = isset($_POST['max_hum'])  ? trim((string)$_POST['max_hum'])  : null;
        // Convertir cadenas vacías a NULL
        foreach (['min_temp', 'max_temp', 'min_hum', 'max_hum'] as $k) {
            if ($$k === '') {
                $$k = null;
            }
        }
        $now = (new DateTime('now'))->format('Y-m-d H:i:s');
        $stmt = $db->prepare("INSERT INTO alert_settings (min_temp, max_temp, min_hum, max_hum, updated_at)
            VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$min_temp, $max_temp, $min_hum, $max_hum, $now]);
        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Si la función no se reconoce
    http_response_code(400);
    echo json_encode(['ok' => false, 'msg' => 'fn inválida']);
    exit;
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    exit;
}
