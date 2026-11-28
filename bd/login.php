<?php
/**
 * Login seguro con soporte para:
 * - password_hash() / password_verify() (bcrypt/argon2)
 * - contraseñas en MD5 heredadas
 * - contraseñas en texto plano (solo para ambientes de prueba)
 */
session_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/conexion.php';
$objeto = new Conexion();
$conexion = $objeto->Conectar();

$usuario  = isset($_POST['usuario'])  ? trim($_POST['usuario'])  : '';
$password = isset($_POST['password']) ? (string) $_POST['password'] : '';

if ($usuario === '' || $password === '') {
    echo json_encode(['ok' => false, 'msg' => 'Usuario y contraseña son obligatorios']);
    exit;
}

try {
    // Buscar usuario
// Intentar obtener columnas adicionales como rol y estado si existen
// Primero se asume que la tabla posee las columnas rol y estado; si no existen se ignoran
$cols = ['id','usuario','password'];
try {
    $desc = $conexion->query("DESCRIBE usuarios")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($desc as $col) {
        $field = strtolower($col['Field']);
        if (in_array($field, ['rol','estado']) && !in_array($field, $cols)) {
            $cols[] = $field;
        }
    }
} catch (Exception $e) {
    // no se pudo describir la tabla, continuar con columnas básicas
}
// Construir lista de selección
$selectCols = implode(', ', $cols);
$consulta = "SELECT $selectCols FROM usuarios WHERE usuario = :usuario LIMIT 1";
try {
    $stmt = $conexion->prepare($consulta);
} catch (Exception $e) {
    // Si la preparación falla, retrocede a consulta básica
    $consulta = "SELECT id, usuario, password FROM usuarios WHERE usuario = :usuario LIMIT 1";
    $stmt = $conexion->prepare($consulta);
}
$stmt->bindParam(':usuario', $usuario, PDO::PARAM_STR);
$stmt->execute();
$row = $stmt->fetch(PDO::FETCH_ASSOC);

    $passOk = false;
    if ($row) {
        $stored = $row['password'];

        // 1) Si es hash de password_hash()
        if (preg_match('/^\$2y\$|^\$argon2/i', $stored)) {
            $passOk = password_verify($password, $stored);
        }
        // 2) Si parece MD5 (32 hex)
        elseif (preg_match('/^[a-f0-9]{32}$/i', $stored)) {
            $passOk = (strtolower(md5($password)) === strtolower($stored));
        }
        // 3) Texto plano (solo pruebas)
        else {
            $passOk = hash_equals($stored, $password);
        }
    }

if ($passOk) {
    $_SESSION['s_usuario'] = $row['usuario'];
    // Asignar rol y estado si existen
    if (isset($row['rol'])) {
        $_SESSION['s_rol'] = $row['rol'];
    } else {
        // Si no hay columna rol, considerar admin al usuario 'admin' y usuario regular al resto.
        $_SESSION['s_rol'] = (strtolower($row['usuario']) === 'admin') ? 'admin' : 'usuario';
    }
    if (isset($row['estado']) && strtolower($row['estado']) !== 'activo') {
        // Usuario inactivo no puede ingresar
        $_SESSION['s_usuario'] = null;
        $_SESSION['s_rol'] = null;
        echo json_encode(['ok' => false, 'msg' => 'Usuario deshabilitado']);
        exit;
    }
    echo json_encode(['ok' => true, 'msg' => 'Autenticación exitosa']);
} else {
    $_SESSION['s_usuario'] = null;
    $_SESSION['s_rol'] = null;
    echo json_encode(['ok' => false, 'msg' => 'Usuario o contraseña incorrectos']);
}
} catch (Exception $e) {
    $_SESSION['s_usuario'] = null;
    echo json_encode(['ok' => false, 'msg' => 'Error en el servidor']);
} finally {
    $conexion = null;
}
