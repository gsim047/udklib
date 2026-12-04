<?php
/**
 * find_log_file — находит файл по имени в LOG_PATH или в архиве.
 *
 * Формат имени:  (произвольные символы).(id)-(YYYYMMDD-hhmmss).(ext)
 * Пример:        app.log.A1B2-20261202-143000.txt
 *
 * Поиск:
 *   1) LOG_PATH/<имя>                         — если есть, вернуть путь
 *   2) ARC_PATH/<id>/<YYYYMMDD-hhmmss>/<имя>  — если есть, вернуть путь
 *   3) иначе                                  — вернуть ''
 *
 * @param string $filename Имя файла (не путь).
 * @param string $logPath  Каталог логов (абсолютный или относительный; относительный — от этого файла).
 * @param string $arcPath  Каталог архива (абсолютный или относительный).
 * @return string Полный путь к найденному файлу или '' если не найден.
 */
function find_log_file(string $filename, string $logPath, string $arcPath): string
{
    $filename = trim($filename);
    if ($filename === '') {
        return '';
    }

    // Безопасность: имя не должно содержать разделителей пути
    if (strpbrk($filename, "/\\") !== false || $filename === '.' || $filename === '..') {
        return '';
    }

    // Разбираем имя по маске
    $pattern = '/^(?<prefix>.+?)\.(?<id>[A-Za-z0-9]+)-(?<dt>\d{8}-\d{6})\.(?<ext>[A-Za-z0-9]+)$/u';
    if (preg_match($pattern, $filename, $m) !== 1) {
        return ''; // имя не соответствует формату
    }

    $id = $m['id'];
    $dt = $m['dt']; // YYYYMMDD-hhmmss

    $logDir = normalize_dir_path($logPath);
    $arcDir = normalize_dir_path($arcPath);

    // 1) LOG_PATH/<имя>
    $candidate = $logDir . DIRECTORY_SEPARATOR . $filename;
    if (is_file($candidate)) {
        return $candidate;
    }

    // 2) ARC_PATH/<id>/<YYYYMMDD-hhmmss>/<имя>
    $candidate = $arcDir . DIRECTORY_SEPARATOR . $id . DIRECTORY_SEPARATOR . $dt . DIRECTORY_SEPARATOR . $filename;
    if (is_file($candidate)) {
        return $candidate;
    }

    // 3) Не найден
    return '';
}

/**
 * Нормализует путь к каталогу:
 *  - абсолютный (/... или C:\...) — как есть, без хвостового слэша
 *  - относительный (./x, x, ../x) — от папки этого файла, без хвостового слэша
 */
function normalize_dir_path(string $path): string
{
    $path = trim($path);
    if ($path === '') {
        throw new InvalidArgumentException('Пустой путь к каталогу');
    }

    if (preg_match('~^(/|[A-Za-z]:[\\\\/])~', $path)) {
        return rtrim($path, "/\\");
    }

    $path = preg_replace('~^\.[\\\\/]~', '', $path);
    $path = str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $path);

    return rtrim(__DIR__ . DIRECTORY_SEPARATOR . $path, "/\\");
}