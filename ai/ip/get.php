<?php
/**
 * get.php
 * GET-параметр: host=<hostname>
 * Возвращает содержимое ./<hostname>.dat в виде JSON.
 */

header('Content-Type: application/json; charset=utf-8');

$hostname = isset($_GET['host']) ? trim((string)$_GET['host']) : '';
if (
    $hostname === '' ||
    !preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,252}$/', $hostname) ||
    strpos($hostname, '..') !== false
) {
    http_response_code(400);
    echo json_encode(['error' => 'invalid host']);
    exit;
}

$file = __DIR__ . DIRECTORY_SEPARATOR . $hostname . '.dat';

if (!is_file($file)) {
    http_response_code(404);
    echo json_encode(['error' => 'not found', 'hostname' => $hostname]);
    exit;
}

$lines = file($file, FILE_IGNORE_NEW_LINES);
if ($lines === false) {
    http_response_code(500);
    echo json_encode(['error' => 'read error']);
    exit;
}

$datetime = $lines[0] ?? '';
$message  = $lines[1] ?? '';
$ips      = array_slice($lines, 2);

echo json_encode(
    [
        'hostname' => $hostname,
        'datetime' => $datetime,
        'message'  => $message,
        'ips'      => array_values($ips),
    ],
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
);