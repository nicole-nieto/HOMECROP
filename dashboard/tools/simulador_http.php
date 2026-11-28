<?php
/** Envia una lectura de prueba a la API con token Bearer, nunca en la URL. */

$isCli = PHP_SAPI === 'cli';
if ($isCli) {
    $url = trim((string)($argv[1] ?? ''));
    $token = trim((string)($argv[2] ?? ''));
} else {
    require_once __DIR__ . '/../bd/auth.php';
    if (!is_admin()) {
        http_response_code(403);
        exit('Acceso denegado');
    }
    $url = trim((string)($_POST['url'] ?? $_GET['url'] ?? ''));
    $token = trim((string)($_POST['token'] ?? ''));
}

if (!$url || !filter_var($url, FILTER_VALIDATE_URL) || !in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)) {
    if ($isCli) {
        fwrite(STDERR, "Uso: php simulador_http.php <url-api> <token>\n");
        exit(2);
    }
    http_response_code(400);
    exit('URL del endpoint inválida.');
}

if (!$token) {
    header('Content-Type: text/html; charset=utf-8');
    $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>Probar ingesta</title>';
    echo '<form method="post"><label>Token de ingesta <input type="password" name="token" required autocomplete="off"></label>';
    echo '<input type="hidden" name="url" value="' . $safeUrl . '"><button>Enviar lectura de prueba</button></form></html>';
    exit;
}

$temperature = mt_rand(150, 350) / 10;
$humidity = mt_rand(300, 900) / 10;
$message = sprintf('temperatura=%.1f;nt=%d;humedad=%.1f;nh=%d', $temperature, mt_rand(1000, 5000), $humidity, mt_rand(1000, 5000));
$context = stream_context_create(['http' => [
    'method' => 'POST',
    'header' => "Content-Type: application/x-www-form-urlencoded\r\nAuthorization: Bearer $token\r\n",
    'content' => http_build_query(['msg' => $message]),
    'timeout' => 10,
    'ignore_errors' => true,
]]);
$response = @file_get_contents($url, false, $context);
$statusLine = $http_response_header[0] ?? '';
if (!$isCli) {
    header('Content-Type: application/json; charset=utf-8');
    if (preg_match('/\s(\d{3})\s/', $statusLine, $matches)) {
        http_response_code((int)$matches[1]);
    }
}
if ($response === false) {
    if ($isCli) {
        fwrite(STDERR, "No se pudo contactar la API.\n");
    } else {
        http_response_code(502);
        echo json_encode(['ok' => false, 'error' => 'No se pudo contactar la API']);
    }
    exit(1);
}
echo $response;
