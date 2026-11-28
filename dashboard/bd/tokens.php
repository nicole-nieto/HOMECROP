<?php
/**
 * Backend para gestión de tokens del API.
 *
 * Proporciona operaciones CRUD mediante solicitudes POST:
 *   - opcion = 1 -> Crear token
 *     Parámetros: descripcion (opcional), activo (1/0)
 *   - opcion = 2 -> Editar token existente
 *     Parámetros: id, descripcion, activo
 *   - opcion = 3 -> Eliminar token existente
 *     Parámetros: id
 *
 * Este script requiere sesión de administrador activa. Devuelve JSON con
 * los registros afectados o un mensaje de error en caso de problemas.
 */

header('Content-Type: application/json; charset=utf-8');
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', '0');

if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
require_once __DIR__ . '/auth.php';
if (!is_admin()) {
    http_response_code(403);
    echo json_encode(['error' => 'Acceso denegado']);
    exit;
}

require_once __DIR__ . '/conexion.php';
$db = Conexion::Conectar();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['error' => 'Método no permitido']);
    exit;
}
if (!isset($_SESSION['csrf_tokens'], $_POST['csrf_token']) ||
    !hash_equals((string)$_SESSION['csrf_tokens'], (string)$_POST['csrf_token'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Solicitud inválida; recargue la página']);
    exit;
}

// Obtener parámetros
$opcion = isset($_POST['opcion']) ? intval($_POST['opcion']) : 0;
$id      = isset($_POST['id']) ? intval($_POST['id']) : 0;
$descripcion = isset($_POST['descripcion']) ? trim($_POST['descripcion']) : '';
$activo  = isset($_POST['activo']) ? trim($_POST['activo']) : '1';

try {
    switch ($opcion) {
        case 1: // Crear nuevo token
            // Generar token aleatorio seguro (32 bytes -> 64 caracteres hex)
            $token = bin2hex(random_bytes(32));
            $stmt = $db->prepare('INSERT INTO api_tokens (token_hash, token_prefix, descripcion, activo) VALUES (?, ?, ?, ?)');
            $stmt->execute([hash('sha256', $token), substr($token, 0, 12), $descripcion ?: null, $activo === '1' ? 1 : 0]);
            $newId = $db->lastInsertId();
            $stmt = $db->prepare('SELECT id, token_prefix, descripcion, activo,
                DATE_FORMAT(created_at, "%Y-%m-%d %H:%i:%s") AS creado FROM api_tokens WHERE id = ?');
            $stmt->execute([$newId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $row['token'] = $token;
            echo json_encode([$row]);
            break;
        case 2: // Editar token
            if ($id <= 0) {
                throw new Exception('ID inválido');
            }
            if (!in_array($activo, ['0', '1'], true)) {
                throw new InvalidArgumentException('Estado inválido');
            }
            $stmt = $db->prepare('UPDATE api_tokens SET descripcion = ?, activo = ? WHERE id = ?');
            $stmt->execute([$descripcion ?: null, $activo === '1' ? 1 : 0, $id]);
            // Devolver registro actualizado
            $stmt = $db->prepare('SELECT id, token_prefix, descripcion, activo,
                DATE_FORMAT(created_at, "%Y-%m-%d %H:%i:%s") AS creado FROM api_tokens WHERE id = ?');
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                throw new RuntimeException('Token no encontrado');
            }
            echo json_encode([$row]);
            break;
        case 3: // Eliminar token
            if ($id <= 0) {
                throw new Exception('ID inválido');
            }
            $stmt = $db->prepare('DELETE FROM api_tokens WHERE id = ?');
            $stmt->execute([$id]);
            echo json_encode(['ok' => true]);
            break;
        default:
            throw new Exception('Opción no válida');
    }
} catch (Throwable $e) {
    http_response_code(500);
    error_log('tokens.php: ' . $e->getMessage());
    echo json_encode(['error' => 'No se pudo completar la operación']);
}
