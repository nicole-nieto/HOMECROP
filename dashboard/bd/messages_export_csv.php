<?php
/**
 * Exporta todos los mensajes a CSV.
 *
 * Solo los usuarios administradores pueden descargar el listado completo de
 * mensajes. El CSV incluye el identificador, remitente, destinatario,
 * contenido y la fecha de creación.
 */

if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/conexion.php';

// Permitir descarga solo para admin
if (!is_admin()) {
    http_response_code(403);
    echo 'Permiso denegado';
    exit;
}

$db = Conexion::Conectar();

$stmt = $db->query("SELECT id, sender, recipient, message, created_at FROM messages ORDER BY id ASC");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="mensajes.csv"');

$output = fopen('php://output', 'w');
// Encabezados
fputcsv($output, ['id', 'sender', 'recipient', 'message', 'created_at']);
foreach ($rows as $r) {
    fputcsv($output, [$r['id'], $r['sender'], $r['recipient'], $r['message'], $r['created_at']]);
}
fclose($output);
exit;