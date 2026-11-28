<?php
declare(strict_types=1);

function api_json(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function require_ingest_token(PDO $db): void
{
    $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    $token = '';
    if (preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches)) {
        $token = trim($matches[1]);
    } elseif (isset($_SERVER['HTTP_X_API_TOKEN'])) {
        $token = trim((string)$_SERVER['HTTP_X_API_TOKEN']);
    } elseif (isset($_POST['token'])) {
        // Compatibility with devices that cannot set HTTP headers. Never accept tokens in URLs.
        $token = trim((string)$_POST['token']);
    }

    if ($token === '' || strlen($token) > 256) {
        api_json(['ok' => false, 'error' => 'Token requerido'], 401);
    }

    $hash = hash('sha256', $token);
    $statement = $db->prepare('SELECT token_hash FROM api_tokens WHERE activo = 1 AND token_hash = ? LIMIT 1');
    $statement->execute([$hash]);
    $storedHash = $statement->fetchColumn();
    if (!is_string($storedHash) || !hash_equals($storedHash, $hash)) {
        api_json(['ok' => false, 'error' => 'Token inválido'], 401);
    }
}
