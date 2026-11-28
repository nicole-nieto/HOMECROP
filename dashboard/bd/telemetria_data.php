<?php
/**
 * API de telemetría para la vista de telemetría y el dashboard de estadísticas.
 *
 * Proporciona diferentes operaciones según el parámetro GET `fn`:
 *   - list_days: Devuelve el primer registro de cada día y el total de lecturas del día.
 *   - events: Devuelve todas las lecturas de un día específico (por fecha).
 *   - series: Devuelve una serie de puntos de las últimas 24 horas para gráficas en vivo.
 *
 * La respuesta se devuelve en JSON con la estructura adecuada para cada tipo de consulta.
 */

// Iniciar sesión sólo si no está activa para evitar avisos
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

// Ocultar avisos y warnings para evitar romper la salida JSON
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', '0');

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/auth.php';

header('Content-Type: application/json; charset=utf-8');

$fn = $_GET['fn'] ?? 'list_days';

try {
    $db = Conexion::Conectar();
    if ($fn === 'list_days') {
        // Obtener el primer registro y conteo de eventos por día (últimos 90 días)
        $sql = "SELECT e.fecha,
                       MIN(e.ocurrio_el) AS first_at,
                       COUNT(*) AS total,
                       SUBSTRING_INDEX(GROUP_CONCAT(e.temperatura ORDER BY e.ocurrio_el ASC SEPARATOR ','), ',', 1) AS primera_temp,
                       SUBSTRING_INDEX(GROUP_CONCAT(e.humedad ORDER BY e.ocurrio_el ASC SEPARATOR ','), ',', 1) AS primera_hum
                FROM lecturas_eventos e
                GROUP BY e.fecha
                ORDER BY e.fecha DESC
                LIMIT 90";
        $rows = $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['data' => $rows], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($fn === 'events') {
        // Devolver todas las lecturas de un día específico
        $fecha = $_GET['fecha'] ?? '';
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            echo json_encode(['data' => []]);
            exit;
        }
        $st = $db->prepare("SELECT id, ocurrio_el, temperatura, n_temp, humedad, n_hum
                             FROM lecturas_eventos
                             WHERE fecha = ?
                             ORDER BY ocurrio_el ASC");
        $st->execute([$fecha]);
        $datos = $st->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['data' => $datos], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($fn === 'series') {
        // Serie de puntos de las últimas 24 horas para gráficas en vivo
        $desde = date('Y-m-d H:i:s', time() - 24 * 3600);
        $st = $db->prepare("SELECT ocurrio_el, temperatura, humedad
                             FROM lecturas_eventos
                             WHERE ocurrio_el >= ?
                             ORDER BY ocurrio_el ASC");
        $st->execute([$desde]);
        $points = $st->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['points' => $points], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($fn === 'today_summary') {
        // Resumen del día actual: primera y última lectura, total y últimos valores.
        $hoy = date('Y-m-d');
        $st = $db->prepare("SELECT
                MIN(ocurrio_el) AS first_at,
                MAX(ocurrio_el) AS last_at,
                COUNT(*) AS total,
                SUBSTRING_INDEX(GROUP_CONCAT(temperatura ORDER BY ocurrio_el DESC), ',', 1) AS last_temp,
                SUBSTRING_INDEX(GROUP_CONCAT(humedad ORDER BY ocurrio_el DESC), ',', 1) AS last_hum
            FROM lecturas_eventos
            WHERE fecha = ?");
        $st->execute([$hoy]);
        $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        $res = array_merge(['fecha' => $hoy], $row ?: [
            'first_at' => null,
            'last_at' => null,
            'total' => 0,
            'last_temp' => null,
            'last_hum' => null
        ]);
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($fn === 'today_recent') {
        // Últimas 50 lecturas del día actual para la tabla del Panel Diario
        $hoy = date('Y-m-d');
        $st = $db->prepare("SELECT ocurrio_el, temperatura, n_temp, humedad, n_hum
                             FROM lecturas_eventos
                             WHERE fecha = ?
                             ORDER BY ocurrio_el DESC
                             LIMIT 50");
        $st->execute([$hoy]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['data' => $rows], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($fn === 'resumen') {
        // Resumen de las últimas 24 horas (mismo periodo que 'series'): mínimo, máximo,
        // promedio y cantidad de lecturas por debajo / por encima de los límites.
        $desde = date('Y-m-d H:i:s', time() - 24 * 3600);
        // Límites vigentes. Si no hay configuración (o la tabla aún no existe) quedan en null.
        $lim = ['min_temp' => null, 'max_temp' => null, 'min_hum' => null, 'max_hum' => null];
        try {
            $cfg = $db->query("SELECT min_temp, max_temp, min_hum, max_hum FROM alert_settings ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if ($cfg) {
                $lim = $cfg;
            }
        } catch (Exception $e) {
            // Sin tabla alert_settings: se continúa sin límites
        }
        // Una comparación vale 1 o 0, así que SUM cuenta las lecturas fuera de rango.
        // Si el límite es NULL la comparación da NULL, SUM la ignora y COALESCE deja 0.
        $st = $db->prepare("SELECT
                COUNT(temperatura) AS temp_total,
                MIN(temperatura) AS temp_min,
                MAX(temperatura) AS temp_max,
                ROUND(AVG(temperatura), 2) AS temp_prom,
                COALESCE(SUM(temperatura < ?), 0) AS temp_bajo,
                COALESCE(SUM(temperatura > ?), 0) AS temp_alto,
                COUNT(humedad) AS hum_total,
                MIN(humedad) AS hum_min,
                MAX(humedad) AS hum_max,
                ROUND(AVG(humedad), 2) AS hum_prom,
                COALESCE(SUM(humedad < ?), 0) AS hum_bajo,
                COALESCE(SUM(humedad > ?), 0) AS hum_alto
            FROM lecturas_eventos
            WHERE ocurrio_el >= ?");
        $st->execute([$lim['min_temp'], $lim['max_temp'], $lim['min_hum'], $lim['max_hum'], $desde]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        echo json_encode([
            'desde' => $desde,
            'temperatura' => [
                'total' => $r['temp_total'], 'min' => $r['temp_min'], 'max' => $r['temp_max'], 'prom' => $r['temp_prom'],
                'bajo' => $r['temp_bajo'], 'alto' => $r['temp_alto'],
                'lim_min' => $lim['min_temp'], 'lim_max' => $lim['max_temp']
            ],
            'humedad' => [
                'total' => $r['hum_total'], 'min' => $r['hum_min'], 'max' => $r['hum_max'], 'prom' => $r['hum_prom'],
                'bajo' => $r['hum_bajo'], 'alto' => $r['hum_alto'],
                'lim_min' => $lim['min_hum'], 'lim_max' => $lim['max_hum']
            ]
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Función no reconocida
    http_response_code(400);
    echo json_encode(['ok' => false, 'msg' => 'fn inválida']);
    exit;
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    exit;
}
