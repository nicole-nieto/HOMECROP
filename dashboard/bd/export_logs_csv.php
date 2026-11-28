<?php
/**
 * Exporta registros de la tabla audit_logs a formato CSV.
 *
 * Este script acepta parámetros GET opcionales `desde` y `hasta` en formato
 * YYYY-MM-DD para filtrar por rango de fechas en la columna `ocurrido_el`.
 * Solo los usuarios con rol de administrador pueden ejecutar esta exportación.
 */
// Iniciar sesión solo si no está activa.  Usamos @ para evitar
// advertencias "session already active" que podrían imprimir avisos.
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
// Ocultar avisos/warnings para no mezclar con CSV
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', '0');

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/auth.php';
require_admin();

// Preparar cabeceras de descarga
header('Content-Type: text/csv; charset=utf-8');
$filename = 'audit_logs_' . date('Ymd_His') . '.csv';
header('Content-Disposition: attachment; filename=' . $filename);

// Validar parámetros de fecha (YYYY-MM-DD) o definir valores por defecto (últimos 90 días)
$desde = (isset($_GET['desde']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['desde'])) ? $_GET['desde'] : date('Y-m-d', strtotime('-90 days'));
$hasta = (isset($_GET['hasta']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['hasta'])) ? $_GET['hasta'] : date('Y-m-d');

// Conectar con la base de datos de contenido
$db = Conexion::Conectar();

// Consultar los registros dentro del rango
$stmt = $db->prepare("SELECT id, tipo, tabla_afectada, registro_id, descripcion, ocurrido_el, usuario
                      FROM audit_logs
                      WHERE DATE(ocurrido_el) BETWEEN ? AND ?
                      ORDER BY id DESC");
$stmt->execute([$desde, $hasta]);

$out = fopen('php://output', 'w');
// Escribir cabecera
fputcsv($out, ['id', 'tipo', 'tabla', 'registro_id', 'descripcion', 'ocurrido_el', 'usuario']);
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    fputcsv($out, [$row['id'], $row['tipo'], $row['tabla_afectada'], $row['registro_id'], $row['descripcion'], $row['ocurrido_el'], $row['usuario']]);
}
fclose($out);
exit;
