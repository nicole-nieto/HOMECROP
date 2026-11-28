<?php
/**
 * API para la gestión de reportes PDF diarios.
 *
 * Proporciona tres operaciones según el parámetro GET `fn`:
 *   - list: devuelve en JSON los reportes disponibles (fecha, ruta, generado_el, generado_por).
 *   - generate: genera o actualiza el PDF para la fecha indicada (solo admin).
 *   - view: envía el PDF de la fecha solicitada al navegador para su visualización inline (admin).
 *
 * Para evitar respuestas JSON inválidas, se inicia la sesión solo si no está iniciada y se suprimen
 * avisos/warnings antes de emitir cualquier salida. Todas las respuestas JSON se devuelven con el
 * encabezado correcto y el cuerpo limpio de HTML o mensajes de error.
 */

declare(strict_types=1);
// Iniciar sesión solo si no está activa.  Usamos @ para evitar avisos
// de "session already active" que pueden romper las respuestas JSON.
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

// Ocultar avisos y warnings de PHP para no romper JSON
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', '0');

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/auth.php';

// Gestión de visualización de PDF (se devuelve PDF, no JSON)
$fn = $_GET['fn'] ?? '';
if ($fn === 'view') {
    require_admin();
    $fecha = $_GET['fecha'] ?? '';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
        http_response_code(400);
        echo 'Fecha inválida';
        exit;
    }
    $rutaAbs = dirname(__DIR__) . '/reportes/' . $fecha . '.pdf';
    if (!is_file($rutaAbs)) {
        http_response_code(404);
        echo 'No encontrado';
        exit;
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . $fecha . '.pdf"');
    readfile($rutaAbs);
    exit;
}

// Para el resto, se devuelve JSON
header('Content-Type: application/json; charset=utf-8');
try {
    $db = Conexion::Conectar();
    if ($fn === 'list') {
        // Listado para DataTables; no necesita permisos especiales.
        // Se devuelve la lista completa ordenada por fecha descendente.
        $rows = $db->query("SELECT fecha, ruta, generado_el, generado_por FROM reportes_diarios ORDER BY fecha DESC")
                   ->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['data' => $rows], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Permite eliminar un reporte existente.  Solo administradores.
    if ($fn === 'delete') {
        require_admin();
        $fecha = $_POST['fecha'] ?? '';
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            echo json_encode(['ok' => false, 'msg' => 'Fecha inválida']);
            exit;
        }
        // Borrar archivo físico si existe
        $rutaAbs = dirname(__DIR__) . '/reportes/' . $fecha . '.pdf';
        if (is_file($rutaAbs)) {
            @unlink($rutaAbs);
        }
        // Eliminar registro en BD
        $stmtDel = $db->prepare("DELETE FROM reportes_diarios WHERE fecha = ?");
        $stmtDel->execute([$fecha]);
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($fn === 'generate') {
        // Solo administradores pueden generar
        require_admin();
        $fecha = $_POST['fecha'] ?? date('Y-m-d');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            echo json_encode(['ok' => false, 'msg' => 'Fecha inválida']);
            exit;
        }
        // Obtener todas las lecturas del día
        $ev = $db->prepare("SELECT ocurrio_el, temperatura, n_temp, humedad, n_hum
                            FROM lecturas_eventos
                            WHERE fecha = ?
                            ORDER BY ocurrio_el ASC");
        $ev->execute([$fecha]);
        $eventos = $ev->fetchAll(PDO::FETCH_ASSOC);
        if (!$eventos) {
            echo json_encode(['ok' => false, 'msg' => 'No hay lecturas para esa fecha']);
            exit;
        }
        // Generar directorio y ruta del PDF
        $dir = dirname(__DIR__) . '/reportes';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $rutaRel = 'reportes/' . $fecha . '.pdf';
        $rutaAbs = dirname(__DIR__) . '/' . $rutaRel;
        // Construir las líneas para el PDF: encabezado y lista de lecturas
        $lines = ['REPORTE DIARIO', 'Fecha: ' . $fecha, 'Total de lecturas: ' . count($eventos), ' '];
        foreach ($eventos as $r) {
            $lines[] = sprintf(
                '%s | Temp: %s (n:%s) | Hum: %s (n:%s)',
                $r['ocurrio_el'],
                $r['temperatura'] !== null ? $r['temperatura'] : 'N/A',
                $r['n_temp'] !== null ? $r['n_temp'] : 'N/A',
                $r['humedad'] !== null ? $r['humedad'] : 'N/A',
                $r['n_hum'] !== null ? $r['n_hum'] : 'N/A'
            );
        }
        // Función de escape para PDF
        $escape = static function (string $s): string {
            return str_replace(['\\','(',')'], ['\\\\','\\(','\\)'], $s);
        };
        $y = 770;
        $streams = [];
        foreach ($lines as $i => $line) {
            $fs = ($i === 0) ? 16 : 10;
            $streams[] = "BT /F1 $fs Tf 50 $y Td (" . $escape($line) . ") Tj ET";
            $y -= ($i === 0 ? 30 : 14);
        }
        $stream = implode("\n", $streams);
        // Construir el contenido PDF básico
        $pdf = "%PDF-1.4\n"
             . "1 0 obj <</Type /Catalog /Pages 2 0 R>> endobj\n"
             . "2 0 obj <</Type /Pages /Kids [3 0 R] /Count 1>> endobj\n"
             . "3 0 obj <</Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources <</Font <</F1 4 0 R>>>> /Contents 5 0 R>> endobj\n"
             . "4 0 obj <</Type /Font /Subtype /Type1 /BaseFont /Helvetica>> endobj\n"
             . "5 0 obj <</Length " . strlen($stream) . ">> stream\n"
             . $stream . "\nendstream endobj\n"
             . "xref\n0 6\n0000000000 65535 f \n"
             . "0000000010 00000 n \n"
             . "0000000062 00000 n \n"
             . "0000000117 00000 n \n"
             . "0000000302 00000 n \n"
             . "0000000378 00000 n \n"
             . "trailer <</Size 6 /Root 1 0 R>>\n"
             . "startxref\n" . (378 + strlen($stream) + 28) . "\n%%EOF";
        file_put_contents($rutaAbs, $pdf);
        // Registrar o actualizar reporte
        $usuario = (is_array($_SESSION['s_usuario'] ?? null) ? ($_SESSION['s_usuario']['usuario'] ?? 'admin') : ($_SESSION['s_usuario'] ?? 'admin'));
        $ins = $db->prepare("INSERT INTO reportes_diarios(fecha, ruta, generado_el, generado_por)
                              VALUES(?, ?, NOW(), ?)
                              ON DUPLICATE KEY UPDATE ruta=VALUES(ruta), generado_el=NOW(), generado_por=VALUES(generado_por)");
        $ins->execute([$fecha, $rutaRel, $usuario]);
        echo json_encode(['ok' => true, 'ruta' => $rutaRel]);
        exit;
    }

    // Operación no reconocida
    http_response_code(400);
    echo json_encode(['ok' => false, 'msg' => 'fn inválida']);
    exit;

} catch (Exception $e) {
    // Error global
    http_response_code(500);
    echo json_encode(['ok' => false, 'msg' => 'Error interno', 'detalle' => $e->getMessage()]);
    exit;
}
