<?php
/**
 * Backend para gestión de puntos de medición.
 *
 * Permite crear, actualizar y eliminar registros en la tabla
 * `puntos` de la base de datos del proyecto (crud_2019). Los parámetros
 * esperados por POST son:
 *   - opcion: 1 (crear), 2 (editar), 3 (eliminar)
 *   - id: identificador del punto (para editar/eliminar)
 *   - nombre: nombre del punto
 *   - usuario: nombre del usuario asociado (opcional)
 *   - n_temp: identificador del sensor de temperatura (opcional)
 *   - n_hum: identificador del sensor de humedad (opcional)
 *   - descripcion: descripción del punto (opcional)
 *
 * Responde con JSON. En caso de éxito, devuelve un array con el
 * registro creado/actualizado. En caso de error, responde con
 * código HTTP 500 y descripción en texto plano.
 */

header('Content-Type: application/json; charset=utf-8');
// Ocultar avisos y warnings para no mezclarlos con la salida JSON
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', '0');

if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

require_once 'auth.php';
require_once 'conexion.php';

// Solo permitir acceso a administradores
if (!is_admin()) {
    http_response_code(403);
    echo json_encode(['error' => 'Acceso denegado']);
    exit;
}

$db = Conexion::Conectar();

$opcion     = isset($_POST['opcion']) ? intval($_POST['opcion']) : 0;
$id         = isset($_POST['id'])     ? intval($_POST['id']) : 0;
$nombre     = isset($_POST['nombre']) ? trim($_POST['nombre']) : '';
$usuario    = isset($_POST['usuario']) ? trim($_POST['usuario']) : '';
$nTemp      = isset($_POST['n_temp']) ? trim($_POST['n_temp']) : null;
$nHum       = isset($_POST['n_hum'])  ? trim($_POST['n_hum'])  : null;
$descripcion= isset($_POST['descripcion']) ? trim($_POST['descripcion']) : '';

try {
    switch ($opcion) {
        case 1: // Crear punto
            if ($nombre === '') {
                throw new Exception('El nombre del punto es obligatorio');
            }
            $cols = ['nombre'];
            $vals = [$nombre];
            if ($usuario !== '') { $cols[] = 'usuario'; $vals[] = $usuario; }
            if ($nTemp !== '' && $nTemp !== null) { $cols[] = 'n_temp'; $vals[] = $nTemp; }
            if ($nHum !== ''  && $nHum !== null)  { $cols[] = 'n_hum';  $vals[] = $nHum;  }
            if ($descripcion !== '') { $cols[] = 'descripcion'; $vals[] = $descripcion; }
            $sql = 'INSERT INTO puntos (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
            $stmt = $db->prepare($sql);
            $stmt->execute($vals);
            $newId = $db->lastInsertId();
            // Obtener registro insertado
            $sel = $db->prepare('SELECT id, nombre, usuario, n_temp, n_hum, descripcion FROM puntos WHERE id = ? LIMIT 1');
            $sel->execute([$newId]);
            $row = $sel->fetch(PDO::FETCH_ASSOC);
            echo json_encode([$row]);
            break;
        case 2: // Editar punto
            if ($id <= 0) {
                throw new Exception('ID inválido');
            }
            $set  = [];
            $vals = [];
            if ($nombre !== '') { $set[] = 'nombre = ?'; $vals[] = $nombre; }
            // usuario puede ser cadena vacía para desasignar
            $set[] = 'usuario = ?'; $vals[] = ($usuario !== '' ? $usuario : null);
            // n_temp y n_hum pueden ser vacíos o null
            $set[] = 'n_temp = ?'; $vals[] = ($nTemp !== '' ? $nTemp : null);
            $set[] = 'n_hum  = ?'; $vals[] = ($nHum  !== '' ? $nHum  : null);
            $set[] = 'descripcion = ?'; $vals[] = ($descripcion !== '' ? $descripcion : null);
            $sql = 'UPDATE puntos SET ' . implode(', ', $set) . ' WHERE id = ?';
            $vals[] = $id;
            $stmt = $db->prepare($sql);
            $stmt->execute($vals);
            // Obtener registro actualizado
            $sel = $db->prepare('SELECT id, nombre, usuario, n_temp, n_hum, descripcion FROM puntos WHERE id = ? LIMIT 1');
            $sel->execute([$id]);
            $row = $sel->fetch(PDO::FETCH_ASSOC);
            echo json_encode([$row]);
            break;
        case 3: // Eliminar punto
            if ($id <= 0) {
                throw new Exception('ID inválido');
            }
            $del = $db->prepare('DELETE FROM puntos WHERE id = ?');
            $del->execute([$id]);
            echo json_encode(['ok' => true]);
            break;
        default:
            throw new Exception('Opción no válida');
    }
} catch (Exception $e) {
    http_response_code(500);
    echo $e->getMessage();
}
