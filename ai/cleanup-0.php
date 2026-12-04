#!/usr/bin/env php
<?php
/**
 * cleanup.php — удаление старых файлов по маске.
 *
 * Запуск:
 *   php cleanup.php            (консоль)
 *   https://.../cleanup.php    (браузер, вернёт JSON)
 *
 * Параметры — в блоке CONFIG ниже.
 */

declare(strict_types=1);

// ==================== CONFIG ====================
/** Сколько дней хранить файлы (старше N — удаляем) */
const KEEP_DAYS = 180;

/** Путь к папке с файлами, относительно папки этого скрипта */
const TARGET_DIR = 'files';

/**
 * Маска файлов.
 *  [A-Z]  — одна из указанных начальных букв
 *  *      — произвольные буквы/цифры (в части имени)
 *  YYYYMMDD-hhmmss — метка даты-времени
 *  .ext   — расширение
 *
 * Пример: ABC*-20240101-120000.log
 */
const FILE_PATTERN = '[A-Z]*-[0-9]{8}-[0-9]{6}\.log';

/** Часовой пояс для расчёта даты */
const TIMEZONE = 'Europe/Moscow';
// ================================================

// ---------- Вывод (JSON) ----------
$response = [
    'run_at'        => null,
    'cleanup_at'    => null,
    'directory'     => null,
    'found_files'   => 0,
    'deleted_files' => 0,
    'errors'        => [],
];

try {
    date_default_timezone_set(TIMEZONE);
    $now = new DateTimeImmutable('now', new DateTimeZone(TIMEZONE));
    $response['run_at']     = $now->format('Y-m-d H:i:s');
    $response['cleanup_at'] = $now->sub(new DateInterval('P' . KEEP_DAYS . 'D'))->format('Y-m-d H:i:s');

    // ---------- Путь ----------
    $baseDir = __DIR__;
    $targetDir = $baseDir . DIRECTORY_SEPARATOR . TARGET_DIR;

    if (!is_dir($targetDir)) {
        throw new RuntimeException("Каталог не найден: $targetDir");
    }
    $response['directory'] = $targetDir;

    // ---------- Поиск файлов ----------
    $files = glob($targetDir . DIRECTORY_SEPARATOR . FILE_PATTERN);
    if ($files === false) {
        $files = [];
    }
    $response['found_files'] = count($files);

    // ---------- Удаление ----------
    $cutoffTs = $now->sub(new DateInterval('P' . KEEP_DAYS . 'D'))->getTimestamp();

    foreach ($files as $file) {
        if (!is_file($file)) {
            continue;
        }
        $mtime = filemtime($file);
        if ($mtime === false) {
            $response['errors'][] = "Не удалось получить время файла: $file";
            continue;
        }
        if ($mtime < $cutoffTs) {
            if (@unlink($file)) {
                $response['deleted_files']++;
            } else {
                $response['errors'][] = "Не удалось удалить: $file";
            }
        }
    }
} catch (Throwable $e) {
    $response['errors'][] = $e->getMessage();
}

// ---------- Ответ ----------
$isCli = (PHP_SAPI === 'cli');
if (!$isCli) {
    header('Content-Type: application/json; charset=utf-8');
}

echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;

exit(empty($response['errors']) ? 0 : 1);
