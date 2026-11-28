<?php
/**
 * Backend para gestión de usuarios del panel de administrador.
 *
 * Permite crear, actualizar y eliminar usuarios en la tabla
 * login_2019.usuarios. Esta API espera recibir por POST los
 * parámetros:
 *   - opcion: 1 (crear), 2 (editar), 3 (eliminar)
 *   - id: identificador del usuario (para editar/eliminar)
 *   - usuario: nombre de usuario
 *   - password: contraseña (opcional al editar; si vacía no cambia)
 *   - nombre: nombre completo (si la columna existe)
 *   - rol: rol (admin/user) (si la columna existe)
 *   - estado: estado (activo/inactivo) (si la columna existe)
 *
 * Responde con JSON. En caso de éxito, devuelve un array con el
 * registro creado/actualizado. En caso de error, responde con
 * código HTTP 500 y descripción en texto plano.
 */

header('Content-Type: application/json; charset=utf-8');
// Ocultar avisos y warnings para no mezclarlos con la salida JSON
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', '0');
// Iniciar sesión únicamente si no está activa para evitar advertencias
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
require_once 'conexion_login.php';
require_once 'auth.php';

// Solo permitir acceso a administradores
if (!is_admin()) {
    http_response_code(403);
    echo json_encode(['error' => 'Acceso denegado']);
    exit;
}

$db = ConexionLogin::Conectar();

$opcion = isset($_POST['opcion']) ? intval($_POST['opcion']) : 0;
$id     = isset($_POST['id'])     ? intval($_POST['id']) : 0;
$usuario = isset($_POST['usuario']) ? trim($_POST['usuario']) : '';
$password = isset($_POST['password']) ? (string)$_POST['password'] : '';
$nombre  = isset($_POST['nombre']) ? trim($_POST['nombre']) : '';
$rol     = isset($_POST['rol']) ? trim($_POST['rol']) : '';
$estado  = isset($_POST['estado']) ? trim($_POST['estado']) : '';

// Detectar columnas disponibles en la tabla usuarios
try {
    $desc = $db->query("DESCRIBE usuarios")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $desc = [];
}
$hasNombre = false;
$hasRol    = false;
$hasEstado = false;
foreach ($desc as $c) {
    $f = strtolower($c['Field']);
    if ($f === 'nombre') $hasNombre = true;
    if ($f === 'rol')    $hasRol    = true;
    if ($f === 'estado') $hasEstado = true;
}

try {
    switch ($opcion) {
        case 1: // Crear usuario
            if ($usuario === '' || $password === '') {
                throw new Exception('Usuario y contraseña son obligatorios');
            }
            // Verificar si ya existe
            $check = $db->prepare('SELECT COUNT(*) FROM usuarios WHERE usuario = ?');
            $check->execute([$usuario]);
            if ($check->fetchColumn() > 0) {
                throw new Exception('El usuario ya existe');
            }
            $cols = ['usuario','password'];
            $vals = [$usuario, password_hash($password, PASSWORD_DEFAULT)];
            if ($hasNombre) { $cols[] = 'nombre'; $vals[] = $nombre; }
            if ($hasRol)    { $cols[] = 'rol';    $vals[] = ($rol ?: 'usuario'); }
            if ($hasEstado){ $cols[] = 'estado'; $vals[] = ($estado ?: 'activo'); }
            $sql = 'INSERT INTO usuarios (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
            $stmt = $db->prepare($sql);
            $stmt->execute($vals);
            $newId = $db->lastInsertId();
            // Obtener registro insertado
            $selCols = ['id', 'usuario'];
            if ($hasNombre) $selCols[] = 'nombre';
            if ($hasRol)    $selCols[] = 'rol';
            if ($hasEstado) $selCols[] = 'estado';
            $selSql = 'SELECT ' . implode(',', $selCols) . ' FROM usuarios WHERE id = ? LIMIT 1';
            $stmt = $db->prepare($selSql);
            $stmt->execute([$newId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            echo json_encode([$row]);
            break;
        case 2: // Editar usuario
            if ($id <= 0) {
                throw new Exception('ID inválido');
            }
            // No permitir que el administrador se elimine a sí mismo aquí (actualiza, no elimina). Puede actualizar su propio perfil.
            // Construir SET dinámicamente
            $set = [];
            $vals = [];
            // usuario siempre obligatorio
            if ($usuario !== '') {
                $set[] = 'usuario = ?';
                $vals[] = $usuario;
            }
            if ($hasNombre) {
                $set[] = 'nombre = ?';
                $vals[] = $nombre;
            }
            if ($hasRol) {
                $set[] = 'rol = ?';
                // Si no se proporciona un rol, por defecto se usa 'usuario'.
                $vals[] = ($rol ?: 'usuario');
            }
            if ($hasEstado) {
                $set[] = 'estado = ?';
                $vals[] = ($estado ?: 'activo');
            }
            if ($password !== '') {
                $set[] = 'password = ?';
                $vals[] = password_hash($password, PASSWORD_DEFAULT);
            }
            if (empty($set)) {
                throw new Exception('No hay datos para actualizar');
            }
            $sql = 'UPDATE usuarios SET ' . implode(', ', $set) . ' WHERE id = ?';
            $vals[] = $id;
            $stmt = $db->prepare($sql);
            $stmt->execute($vals);
            // Obtener registro actualizado
            $selCols = ['id','usuario'];
            if ($hasNombre) $selCols[] = 'nombre';
            if ($hasRol)    $selCols[] = 'rol';
            if ($hasEstado) $selCols[] = 'estado';
            $selSql = 'SELECT ' . implode(',', $selCols) . ' FROM usuarios WHERE id = ? LIMIT 1';
            $stmt = $db->prepare($selSql);
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            echo json_encode([$row]);
            break;
        case 3: // Eliminar usuario
            if ($id <= 0) {
                throw new Exception('ID inválido');
            }
            // Evitar eliminar al usuario admin predeterminado
            $stmt = $db->prepare('SELECT usuario FROM usuarios WHERE id = ?');
            $stmt->execute([$id]);
            $res = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($res && strtolower($res['usuario']) === 'admin') {
                throw new Exception('No se puede eliminar al usuario admin');
            }
            $del = $db->prepare('DELETE FROM usuarios WHERE id = ?');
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