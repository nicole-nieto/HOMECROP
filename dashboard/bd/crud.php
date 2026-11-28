<?php
/**
 * Controlador CRUD para la tabla archivos. Recibe peticiones POST
 * desde el frontend (AJAX) e inserta, actualiza o elimina registros en
 * la tabla `archivos`. También registra cada operación en la tabla
 * audit_logs mediante la función log_event.
 */
    header('Content-Type: application/json; charset=utf-8');
    // Asegurar que la sesión solo se inicie si no está iniciada.  En algunos entornos
    // (por ejemplo, XAMPP) session_status() puede devolver un estado inconsistente
    // cuando ya se ha llamado a session_start() desde otro archivo (como
    // parte_superior.php).  Para evitar la advertencia "session_start(): session
    // already active", envolvemos la llamada en un operador de silencio (@).
    if (session_status() !== PHP_SESSION_ACTIVE) {
        @session_start();
    }
    // Ocultar avisos y warnings de PHP para no romper las respuestas JSON
    error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
    ini_set('display_errors', '0');

    require_once __DIR__ . '/conexion.php';
    require_once __DIR__ . '/logs.php';
    require_once __DIR__ . '/auth.php';

/**
 * Obtiene el nombre de usuario actual de la sesión. Si la variable
 * de sesión tiene un array con clave 'usuario', la utiliza; de lo
 * contrario, devuelve el valor de s_usuario directamente.
 *
 * @return string Nombre de usuario.
 */
function current_username(): string {
    if (isset($_SESSION['s_usuario']) && is_array($_SESSION['s_usuario'])) {
        return $_SESSION['s_usuario']['usuario'] ?? 'desconocido';
    }
    return $_SESSION['s_usuario'] ?? 'desconocido';
}

/**
 * Convierte un valor de datetime-local (YYYY-MM-DDTHH:MM o con segundos)
 * a formato MySQL (YYYY-MM-DD HH:MM:SS). Si la cadena es vacía, devuelve null.
 *
 * @param string $v Valor recibido del formulario.
 * @return string|null Valor normalizado o null.
 */
function normalize_dt($v) {
    $v = trim($v);
    if ($v === '') {
        return null;
    }
    $v = str_replace('T', ' ', $v);
    // Si no incluye segundos, añade :00
    if (strlen($v) === 16) {
        $v .= ':00';
    }
    return $v;
}

try {
    $db = Conexion::Conectar();
    // Recoge parámetros
    $opcion = isset($_POST['opcion']) ? (int)$_POST['opcion'] : 0;
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $subido_por = isset($_POST['subido_por']) ? trim($_POST['subido_por']) : '';
    $descripcion = isset($_POST['descripcion']) ? trim($_POST['descripcion']) : '';
    $subido_el = normalize_dt(isset($_POST['subido_el']) ? $_POST['subido_el'] : '');
    // Nombre del actor: siempre el usuario actual
    $actor = current_username();
    $es_admin = is_admin();

    $data = [];
    if ($opcion === 1) {
        // Alta
        // Para usuarios no admin, forzar que subido_por sea su nombre
        if (!$es_admin) {
            $subido_por = $actor;
        } else {
            if ($subido_por === '') {
                // Si el admin no especifica, usar su nombre
                $subido_por = $actor;
            }
        }
        if (!$subido_el) {
            $subido_el = date('Y-m-d H:i:s');
        }
        $stmt = $db->prepare("INSERT INTO archivos (subido_por, descripcion, subido_el) VALUES (:sp, :ds, :se)");
        $stmt->execute([
            ':sp' => $subido_por,
            ':ds' => $descripcion,
            ':se' => $subido_el
        ]);
        $newId = (int)$db->lastInsertId();
        // Recupera el registro insertado
        $sel = $db->prepare("SELECT id, subido_por, descripcion, subido_el FROM archivos WHERE id = :id");
        $sel->execute([':id' => $newId]);
        $data = $sel->fetchAll();
        // Auditar
        log_event('CREATE', 'archivos', $newId, 'Alta de registro', $actor);
    } elseif ($opcion === 2) {
        // Modificación
        // Comprobar permisos: no admin solo puede modificar lo que creó
        if (!$es_admin) {
            // Verificar dueño
            $chk = $db->prepare("SELECT COUNT(*) FROM archivos WHERE id = ? AND subido_por = ?");
            $chk->execute([$id, $actor]);
            if ($chk->fetchColumn() == 0) {
                http_response_code(403);
                echo json_encode(['error' => true, 'msg' => 'No tienes permiso para modificar este registro']);
                exit;
            }
            // No permitir cambiar el dueño
            $subido_por = $actor;
        } else {
            // Admin: si no especifica un subido_por nuevo, mantener el actual
            if ($subido_por === '') {
                // Consultar el valor actual de subido_por
                $selOwner = $db->prepare("SELECT subido_por FROM archivos WHERE id = ?");
                $selOwner->execute([$id]);
                $subido_por = $selOwner->fetchColumn();
            }
        }
        if (!$subido_el) {
            $subido_el = date('Y-m-d H:i:s');
        }
        $upd = $db->prepare("UPDATE archivos SET subido_por = :sp, descripcion = :ds, subido_el = :se WHERE id = :id");
        $upd->execute([
            ':sp' => $subido_por,
            ':ds' => $descripcion,
            ':se' => $subido_el,
            ':id' => $id
        ]);
        // Selecciona el registro actualizado
        $sel = $db->prepare("SELECT id, subido_por, descripcion, subido_el FROM archivos WHERE id = :id");
        $sel->execute([':id' => $id]);
        $data = $sel->fetchAll();
        // Auditar
        log_event('UPDATE', 'archivos', $id, 'Modificación de registro', $actor);
    } elseif ($opcion === 3) {
        // Eliminación
        // Comprobar permisos: no admin solo puede borrar lo suyo
        if (!$es_admin) {
            $chk = $db->prepare("SELECT COUNT(*) FROM archivos WHERE id = ? AND subido_por = ?");
            $chk->execute([$id, $actor]);
            if ($chk->fetchColumn() == 0) {
                http_response_code(403);
                echo json_encode(['error' => true, 'msg' => 'No tienes permiso para eliminar este registro']);
                exit;
            }
        }
        $del = $db->prepare("DELETE FROM archivos WHERE id = :id");
        $del->execute([':id' => $id]);
        $data = [];
        // Auditar
        log_event('DELETE', 'archivos', $id, 'Eliminación de registro', $actor);
    } else {
        http_response_code(400);
        echo json_encode(['error' => true, 'msg' => 'Opción inválida']);
        exit;
    }
    echo json_encode($data);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => true, 'msg' => 'Error del servidor', 'detalle' => $e->getMessage()]);
}