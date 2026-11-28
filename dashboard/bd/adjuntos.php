<?php
/**
 * Backend para la gestión de archivos adjuntos.
 *
 * Este script maneja las operaciones de creación y eliminación
 * de entradas en la tabla `archivo_adjuntos` y almacena/borra los
 * archivos en un directorio local. Se accede únicamente mediante
 * métodos POST y sólo por usuarios administradores.
 */

header('Content-Type: application/json; charset=utf-8');
// Ocultar avisos/warnings para no mezclar con la salida JSON
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', '0');
// Iniciar sesión solo si no está activa.  Suprimir avisos de sesión para no romper JSON.
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
require_once 'conexion.php';
require_once 'auth.php';

if (!is_admin()) {
    http_response_code(403);
    echo json_encode(['error' => 'Acceso denegado']);
    exit;
}

$opcion = isset($_POST['opcion']) ? intval($_POST['opcion']) : 0;
$id     = isset($_POST['id']) ? intval($_POST['id']) : 0;
$archivo_id = isset($_POST['archivo_id']) ? intval($_POST['archivo_id']) : 0;

// Conexión a la BD principal (contenido)
$db = Conexion::Conectar();

try {
    switch ($opcion) {
        case 1: // Crear adjunto
            if ($archivo_id <= 0) {
                throw new Exception('ID de contenido inválido');
            }
            if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
                throw new Exception('No se recibió ningún archivo');
            }
            $file = $_FILES['file'];
            // Preparar datos
            $nombreOriginal = basename($file['name']);
            $mime = $file['type'] ?? '';
            $tamano = $file['size'] ?? 0;
            // Crear directorio si no existe
            $uploadDir = __DIR__ . '/../uploads_adjuntos';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }
            // Sanitizar nombre y generar ruta
            $safeName = preg_replace('/[^a-zA-Z0-9_\.-]+/', '_', $nombreOriginal);
            $unique = time() . '_' . bin2hex(random_bytes(4));
            $destName = $unique . '_' . $safeName;
            $destPath = $uploadDir . '/' . $destName;
            if (!move_uploaded_file($file['tmp_name'], $destPath)) {
                throw new Exception('Error al mover el archivo');
            }
            // Guardar en BD. Ruta relativa desde dashboard para enlaces
            $rutaRelativa = 'uploads_adjuntos/' . $destName;
            $subidoPor = isset($_SESSION['s_usuario']) ? $_SESSION['s_usuario'] : 'admin';
            $subidoEl = date('Y-m-d H:i:s');
            $sql = 'INSERT INTO archivo_adjuntos (archivo_id, nombre_original, ruta, mime, tamano, subido_por, subido_el) VALUES (?, ?, ?, ?, ?, ?, ?)';
            $stmt = $db->prepare($sql);
            $stmt->execute([$archivo_id, $nombreOriginal, $rutaRelativa, $mime, $tamano, $subidoPor, $subidoEl]);
            $newId = $db->lastInsertId();
            // Devolver la fila insertada
            $sel = $db->prepare('SELECT id, archivo_id, nombre_original, ruta, mime, tamano, subido_por, subido_el FROM archivo_adjuntos WHERE id = ?');
            $sel->execute([$newId]);
            $row = $sel->fetch(PDO::FETCH_ASSOC);
            echo json_encode([$row]);
            break;
        case 3: // Eliminar adjunto
            if ($id <= 0) {
                throw new Exception('ID inválido');
            }
            // Obtener ruta del archivo para borrarlo del disco
            $sel = $db->prepare('SELECT ruta FROM archivo_adjuntos WHERE id = ? LIMIT 1');
            $sel->execute([$id]);
            $r = $sel->fetch(PDO::FETCH_ASSOC);
            if (!$r) {
                throw new Exception('Adjunto no encontrado');
            }
            $ruta = $r['ruta'];
            // Borrar registro
            $del = $db->prepare('DELETE FROM archivo_adjuntos WHERE id = ?');
            $del->execute([$id]);
            // Borrar archivo del disco
            $filePath = __DIR__ . '/../' . $ruta;
            if (is_file($filePath)) {
                @unlink($filePath);
            }
            echo json_encode(['ok' => true]);
            break;
        default:
            throw new Exception('Opción no válida');
    }
} catch (Exception $e) {
    http_response_code(500);
    echo $e->getMessage();
}