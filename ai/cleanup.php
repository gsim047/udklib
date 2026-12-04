#!/usr/bin/env php
<?php
/**
 * cleanup.php — удаление старых файлов по маске и дате ИЗ ИМЕНИ файла.
 *
 * Запуск:
 *   php cleanup.php            (консоль)
 *   https://.../cleanup.php    (браузер, вернёт JSON)
 *
 * Дата/время файла берётся ТОЛЬКО из имени (блок YYYYMMDD-hhmmss),
 * filemtime не используется.
 */

declare(strict_types=1);

// ==================== CONFIG ====================
/** Сколько дней хранить файлы (старше N — удаляем) */
const KEEP_DAYS = 180;

/** Путь к папке с файлами, относительно папки этого скрипта */
const TARGET_DIR = 'files';

/**
 * Маска имени файла — ПОЛНОЦЕННАЯ регулярка (PCRE), без якорей ^$.
 * Пиши так, как будто это фрагмент между ^ и $.
 *
 * Пример: [A-Z]+-\d{8}-\d{6}\.log
 *  - [A-Z]+          — одна или несколько начальных букв A–Z
 *  - \d{8}-\d{6}     — YYYYMMDD-hhmmss
 *  - \.log           — расширение
 */
const FILE_PATTERN = '[A-Z]+-\d{8}-\d{6}\.log';

/** Часовой пояс для расчёта даты */
const TIMEZONE = 'Europe/Moscow';
// ================================================

// ---------- Ответ ----------
$response = [
    'run_at'        => null,
    'cleanup_at'    => null,
    'directory'     => null,
    'found_files'   => 0,
    'deleted_files' => 0,
    'skipped'       => 0,
    'errors'        => [],
];

try {
    date_default_timezone_set(TIMEZONE);
    $tz  = new DateTimeZone(TIMEZONE);
    $now = new DateTimeImmutable('now', $tz);

    $response['run_at']     = $now->format('Y-m-d H:i:s');
    $response['cleanup_at'] = $now->sub(new DateInterval('P' . KEEP_DAYS . 'D'))->format('Y-m-d H:i:s');

    // ---------- Путь ----------
    $targetDir = __DIR__ . DIRECTORY_SEPARATOR . TARGET_DIR;
    if (!is_dir($targetDir)) {
        throw new RuntimeException("Каталог не найден: $targetDir");
    }
    $response['directory'] = $targetDir;

    // ---------- Поиск файлов по регулярке ----------
    $regex = '/^' . FILE_PATTERN . '$/u';
    $entries = scandir($targetDir);
    if ($entries === false) {
        throw new RuntimeException("Не удалось прочитать каталог: $targetDir");
    }

    $files = [];
    foreach ($entries as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }
        $path = $targetDir . DIRECTORY_SEPARATOR . $name;
        if (!is_file($path)) {
            continue;
        }
        if (preg_match($regex, $name) === 1) {
            $files[] = ['name' => $name, 'path' => $path];
        }
    }
    $response['found_files'] = count($files);

    // ---------- Граница «старше N дней» ----------
    $cutoff = $now->sub(new DateInterval('P' . KEEP_DAYS . 'D'));
    $cutoffTs = $cutoff->getTimestamp();

    // ---------- Удаление ----------
    foreach ($files as $f) {
        // Извлекаем YYYYMMDD-hhmmss из имени
        if (preg_match('/(\d{8})-(\d{6})/', $f['name'], $m) !== 1) {
            $response['skipped']++;
            $response['errors'][] = "Не удалось извлечь дату из имени: {$f['name']}";
            continue;
        }

        $dateStr = $m[1] . $m[2]; // YYYYMMDDhhmmss
        $dt = DateTimeImmutable::createFromFormat(
            '!YmdHis',
            $dateStr,
            $tz
        );

        if ($dt === false) {
            $response['skipped']++;
            $response['errors'][] = "Некорректная дата в имени: {$f['name']} ($dateStr)";
            continue;
        }

        // Проверка, что дата реально валидна (createFromFormat может «перекатить» 32 число и т.п.)
        $check = $dt->format('YmdHis');
        if ($check !== $dateStr) {
            $response['skipped']++;
            $response['errors'][] = "Невалидная дата в имени: {$f['name']} ($dateStr)";
            continue;
        }

        if ($dt->getTimestamp() < $cutoffTs) {
            if (@unlink($f['path'])) {
                $response['deleted_files']++;
            } else {
                $response['errors'][] = "Не удалось удалить: {$f['name']}";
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
