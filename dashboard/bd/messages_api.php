<?php
/**
 * API para el centro de mensajes.
 *
 * Permite enviar nuevos mensajes y consultar el listado de mensajes de un
 * usuario. Los mensajes se almacenan en la tabla `messages`. Cada
 * registro guarda el remitente, el destinatario (opcional), el texto del
 * mensaje, la fecha de creación y un indicador de lectura. En esta
 * implementación simplificada todos los mensajes son visibles para los
 * usuarios autenticados y se asigna 'admin' como destinatario por
 * defecto cuando el remitente no es administrador.
 */

if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
// Evitar avisos en la salida
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', '0');

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/auth.php';

$fn = $_GET['fn'] ?? '';

try {
    $db = Conexion::Conectar();
    // Obtener usuario actual
    $currentUser = '';
    if (isset($_SESSION['s_usuario']) && is_array($_SESSION['s_usuario'])) {
        $currentUser = $_SESSION['s_usuario']['usuario'] ?? '';
    } else {
        $currentUser = $_SESSION['s_usuario'] ?? '';
    }

    if ($fn === 'send') {
        // Enviar un nuevo mensaje
        $msg = isset($_POST['message']) ? trim((string)$_POST['message']) : '';
        if ($msg === '') {
            http_response_code(400);
            echo json_encode(['ok' => false, 'msg' => 'Mensaje vacío']);
            exit;
        }
        // Determinar destinatario: si el remitente es admin, se envía a todos (null), de lo contrario al admin.
        // Para unificar comparación y evitar problemas de mayúsculas/minúsculas, guardamos
        // tanto el remitente como el destinatario en minúsculas en la base de datos.
        $senderLC = strtolower((string)$currentUser);
        $recipientLC = null;
        if (!is_admin()) {
            $recipientLC = 'admin';
        }
        $now = (new DateTime('now'))->format('Y-m-d H:i:s');
        $stmt = $db->prepare("INSERT INTO messages (sender, recipient, message, created_at) VALUES (?, ?, ?, ?)");
        $stmt->execute([$senderLC, $recipientLC, $msg, $now]);
        echo json_encode(['ok' => true]);
        exit;
    }
    if ($fn === 'get') {
        // Obtener mensajes: si es admin, obtener todos, de lo contrario los enviados por o dirigidos al usuario
        $userLC = strtolower((string)$currentUser);
        if (is_admin()) {
            $stmt = $db->prepare("SELECT id, sender, recipient, message, created_at FROM messages ORDER BY id ASC LIMIT 50");
            $stmt->execute();
        } else {
            // Mostrar mensajes del remitente, mensajes sin destinatario o mensajes dirigidos al usuario.
            // Comparamos todo en minúsculas para evitar problemas de case.
            $stmt = $db->prepare(
                "SELECT id, sender, recipient, message, created_at FROM messages "
                . "WHERE LOWER(sender) = ? OR recipient IS NULL OR LOWER(recipient) = ? ORDER BY id ASC LIMIT 50"
            );
            $stmt->execute([$userLC, $userLC]);
        }
        $msgs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode($msgs, JSON_UNESCAPED_UNICODE);
        exit;
    }
    // Función no reconocida
    http_response_code(400);
    echo json_encode(['ok' => false, 'msg' => 'fn inválida']);
    exit;
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    exit;
}
