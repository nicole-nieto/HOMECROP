<?php
// Exporta lecturas_diarias a CSV.
// Este script puede ser llamado con parámetros GET 'desde' y 'hasta' (YYYY-MM-DD).
// Requiere privilegios de administrador para ejecutarse.

// Iniciar sesión solo si no se ha iniciado, suprimir avisos para no romper CSV
// Iniciar sesión solo si no está activa.  Usamos @ para evitar
// advertencias "session already active" que romperían el CSV.
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', '0');

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/auth.php';
require_admin();

header('Content-Type: text/csv; charset=utf-8');
$filename = 'lecturas_' . date('Ymd_His') . '.csv';
header('Content-Disposition: attachment; filename=' . $filename);

// Validar fechas o usar rango de 90 días
$desde = (isset($_GET['desde']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['desde'])) ? $_GET['desde'] : date('Y-m-d', strtotime('-90 days'));
$hasta = (isset($_GET['hasta']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['hasta'])) ? $_GET['hasta'] : date('Y-m-d');

$db = Conexion::Conectar();

$stmt = $db->prepare("SELECT fecha, temperatura, n_temp, humedad, n_hum, first_at, updated_at
                      FROM lecturas_diarias
                      WHERE fecha BETWEEN ? AND ?
                      ORDER BY fecha DESC");
$stmt->execute([$desde, $hasta]);

$out = fopen('php://output', 'w');
fputcsv($out, ['fecha', 'temperatura', 'n_temp', 'humedad', 'n_hum', 'first_at', 'updated_at']);
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    fputcsv($out, [
        $row['fecha'],
        $row['temperatura'],
        $row['n_temp'],
        $row['humedad'],
        $row['n_hum'],
        $row['first_at'],
        $row['updated_at']
    ]);
}
fclose($out);
