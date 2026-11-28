<?php
/**
 * API para gestionar preferencias del usuario.
 *
 * Actualmente permite obtener y establecer la preferencia de mostrar
 * notificaciones emergentes (pop-ups). Cada usuario puede decidir si
 * quiere ver los toasts de alerta que aparecen en la esquina inferior.
 *
 * Rutas:
 *   ?fn=get   : devuelve { show_popups: 0|1 }
 *   ?fn=save  : guarda la preferencia enviada por POST (campo show_popups)
 */

if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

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
        $currentUser = strtolower((string)($_SESSION['s_usuario']['usuario'] ?? ''));
    } else {
        $currentUser = strtolower((string)($_SESSION['s_usuario'] ?? ''));
    }
    if ($currentUser === '') {
        http_response_code(403);
        echo json_encode(['ok' => false, 'msg' => 'Usuario no autenticado']);
        exit;
    }

    if ($fn === 'get') {
        $stmt = $db->prepare("SELECT show_popups FROM user_settings WHERE usuario = ?");
        $stmt->execute([$currentUser]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            // Por defecto mostrar pop-ups
            echo json_encode(['show_popups' => 1]);
        } else {
            echo json_encode(['show_popups' => (int)$row['show_popups']]);
        }
        exit;
    }
    if ($fn === 'save') {
        // Guardar la preferencia; aceptar 1 o 0 como cadena o entero
        $sp = isset($_POST['show_popups']) ? trim((string)$_POST['show_popups']) : '1';
        $val = ($sp === '0' || $sp === 'false') ? 0 : 1;
        $stmt = $db->prepare("INSERT INTO user_settings (usuario, show_popups) VALUES (?, ?) ON DUPLICATE KEY UPDATE show_popups = VALUES(show_popups)");
        $stmt->execute([$currentUser, $val]);
        echo json_encode(['ok' => true]);
        exit;
    }
    http_response_code(400);
    echo json_encode(['ok' => false, 'msg' => 'fn inválida']);
    exit;
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    exit;
}
