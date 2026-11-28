<?php
/**
 * Exporta todas las alertas a un archivo CSV.
 *
 * Se filtran las filas de audit_logs cuyo tipo es 'ALERTA'. Se aceptan
 * parámetros GET opcionales `desde` y `hasta` (YYYY-MM-DD) para delimitar
 * el rango de fechas sobre la columna `ocurrido_el`. Solo los usuarios
 * administradores tienen permiso para exportar.
 */

if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', '0');

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/auth.php';
require_admin();

// Cabeceras de descarga
header('Content-Type: text/csv; charset=utf-8');
$filename = 'alertas_' . date('Ymd_His') . '.csv';
header('Content-Disposition: attachment; filename=' . $filename);

// Rango de fechas
$desde = (isset($_GET['desde']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['desde'])) ? $_GET['desde'] : date('Y-m-d', strtotime('-90 days'));
$hasta = (isset($_GET['hasta']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['hasta'])) ? $_GET['hasta'] : date('Y-m-d');

$db = Conexion::Conectar();

$output = fopen('php://output', 'w');
// Cabecera del CSV
fputcsv($output, ['ID','Tabla','Registro','Descripción','Ocurrido','Usuario']);

// Consulta con filtro de fechas
$sql = "SELECT id, tabla_afectada, registro_id, descripcion, ocurrido_el, usuario
        FROM audit_logs
        WHERE tipo = 'ALERTA' AND DATE(ocurrido_el) BETWEEN :desde AND :hasta
        ORDER BY id";
try {
    $stmt = $db->prepare($sql);
    $stmt->bindParam(':desde', $desde);
    $stmt->bindParam(':hasta', $hasta);
    $stmt->execute();
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        fputcsv($output, [$row['id'], $row['tabla_afectada'], $row['registro_id'], $row['descripcion'], $row['ocurrido_el'], $row['usuario']]);
    }
} catch (Exception $e) {
    // Si falla la consulta, no se escribe nada más
}
fclose($output);
