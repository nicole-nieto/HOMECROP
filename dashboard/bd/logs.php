<?php
/**
 * Funciones auxiliares para registrar eventos en la tabla de auditoría
 * audit_logs. La función log_event escribe una entrada en la tabla
 * audit_logs describiendo la operación realizada.
 */
require_once __DIR__ . '/conexion.php';

/**
 * Registra un evento de auditoría.
 *
 * @param string $tipo Tipo de operación (CREATE, UPDATE, DELETE).
 * @param string $tabla Tabla afectada.
 * @param int $registro_id Identificador del registro afectado.
 * @param string $descripcion Descripción breve de la operación.
 * @param string $usuario Nombre de usuario que realiza la operación (opcional).
 */
function log_event($tipo, $tabla, $registro_id, $descripcion, $usuario = 'admin') {
    try {
        $db = Conexion::Conectar();
        $stmt = $db->prepare(
            "INSERT INTO audit_logs (tipo, tabla_afectada, registro_id, descripcion, ocurrido_el, usuario) " .
            "VALUES (:tipo, :tabla, :registro, :descripcion, NOW(), :usuario)"
        );
        $stmt->execute([
            ':tipo' => $tipo,
            ':tabla' => $tabla,
            ':registro' => $registro_id,
            ':descripcion' => $descripcion,
            ':usuario' => $usuario
        ]);
    } catch (Exception $e) {
        // No romper la aplicación si el logging falla
    }
}