<?php
/**
 * Получает список IPv4-адресов текущего хоста.
 * Адреса из диапазона 127.0.0.0/8 (loopback) пропускаются.
 */

function getHostIPv4Addresses(): array
{
    $ips = [];

    // Основной способ: net_get_interfaces() (PHP >= 7.3)
    if (function_exists('net_get_interfaces')) {
        $interfaces = @net_get_interfaces();
        if (is_array($interfaces)) {
            foreach ($interfaces as $iface) {
                if (empty($iface['unicast'])) {
                    continue;
                }
                foreach ($iface['unicast'] as $addr) {
                    $ip = $addr['address'] ?? '';
                    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                        $ips[] = $ip;
                    }
                }
            }
        }
    }

    // Фолбэк: разрешение имени хоста в IPv4
    if (empty($ips)) {
        $host = gethostname();
        if ($host !== false) {
            $resolved = @gethostbynamel($host);
            if (is_array($resolved)) {
                $ips = $resolved;
            }
        }
    }

    // Убираем loopback (127.0.0.0/8) и дубликаты
    $ips = array_filter($ips, static function (string $ip): bool {
        return strpos($ip, '127.') !== 0;
    });
    $ips = array_values(array_unique($ips));

    return $ips;
}

foreach (getHostIPv4Addresses() as $ip) {
    echo $ip, PHP_EOL;
}