<?php
/**
 * set.php
 * GET-параметры:
 *   data = "message,hostname,ip1[,ipN...]"
 *
 * Сохраняет в ./<hostname>.dat:
 *   строка 1: datetime (YYYYMMDD-hhmmss)
 *   строка 2: message
 *   строка 3+: IPv4-адреса (по одному в строке)
 */

header('Content-Type: text/plain; charset=utf-8');

$data = isset($_GET['data']) ? trim((string)$_GET['data']) : '';
if ($data === '') {
    http_response_code(400);
    echo "missing data parameter\n";
    exit;
}

$parts = explode(',', $data);
if (count($parts) < 3) {
    http_response_code(400);
    echo "need at least: message,hostname,ip1\n";
    exit;
}

$message  = $parts[0];
$hostname = trim($parts[1]);
$ipsRaw   = array_slice($parts, 2);

// --- Валидация hostname (безопасное имя файла) ---
if (
    !preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,252}$/', $hostname) ||
    strpos($hostname, '..') !== false
) {
    http_response_code(400);
    echo "invalid hostname\n";
    exit;
}

// --- Валидация IP ---
$ips = [];
foreach ($ipsRaw as $ip) {
    $ip = trim($ip);
    if ($ip === '') {
        continue;
    }
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
        http_response_code(400);
        echo "invalid ip: $ip\n";
        exit;
    }
    $ips[] = $ip;
}

// --- Формирование и запись файла ---
$file = __DIR__ . DIRECTORY_SEPARATOR . $hostname . '.dat';

$content  = date('Ymd-His') . "\n";
$content .= $message . "\n";
if (!empty($ips)) {
    $content .= implode("\n", $ips) . "\n";
}

if (file_put_contents($file, $content, LOCK_EX) === false) {
    http_response_code(500);
    echo "write error\n";
    exit;
}

echo "ok\n";