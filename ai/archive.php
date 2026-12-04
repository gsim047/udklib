#!/usr/bin/env php
<?php
/**
 * archive.php — перенос старых файлов в архивную структуру.
 *
 * Запуск:
 *   php archive.php            (консоль)
 *   https://.../archive.php    (браузер, вернёт JSON)
 *
 * Маска имени файла:
 *   (произвольные символы) . (id) - (YYYYMMDD-hhmmss) . (расширение)
 *
 * Куда переносим:
 *   ARC_PATH / id / YYYYMMDD / <исходное имя файла>
 *
 * Дата берётся ТОЛЬКО из имени файла (YYYYMMDD-hhmmss).
 */

declare(strict_types=1);

// ==================== CONFIG ====================
/** Сколько дней хранить файлы «на месте» (старше N — переносим в архив) */
const KEEP_DAYS = 180;

/** Путь к папке с исходными файлами, относительно папки этого скрипта */
const SOURCE_DIR = 'files';

/** Путь к архиву. Если относительный — считается от папки скрипта. */
const ARC_PATH = 'archive';

/**
 * Маска имени файла — ПОЛНОЦЕННАЯ регулярка (PCRE), без якорей ^$.
 * Пиши как фрагмент между ^ и $.
 *
 * Раскладка по группам:
 *   (?<prefix>.+?)            — произвольные символы (нежадно)
 *   \.                        — точка
 *   (?<id>[A-Za-z0-9]+)       — цифро-буквенный код, без пробелов и спецсимволов
 *   -                         — дефис
 *   (?<dt>\d{8}-\d{6})        — YYYYMMDD-hhmmss
 *   \.                        — точка
 *   (?<ext>[A-Za-z0-9]+)      — любое расширение
 */
const FILE_PATTERN = '(?<prefix>.+?)\.(?<id>[A-Za-z0-9]+)-(?<dt>\d{8}-\d{6})\.(?<ext>[A-Za-z0-9]+)';

/** Часовой пояс для расчёта даты */
const TIMEZONE = 'Europe/Moscow';

/**
 * Упаковывать ли файлы с одинаковым YYYYMMDD-hhmmss в один архив.
 * Пока ВЫКЛЮЧЕНО. Когда включишь — нужно реализовать блок PACK (см. ниже).
 *   'none' | 'zip' | '7z'
 */
const PACK_MODE = 'none';
// ================================================

// ---------- Ответ ----------
$response = [
    'run_at'      => null,
    'cutoff_at'   => null,
    'source_dir'  => null,
    'archive_dir' => null,
    'pack_mode'   => PACK_MODE,
    'found_files' => 0,
    'moved_files' => 0,
    'packed'      => 0,
    'skipped'     => 0,
    'errors'      => [],
];

try {
    date_default_timezone_set(TIMEZONE);
    $tz  = new DateTimeZone(TIMEZONE);
    $now = new DateTimeImmutable('now', $tz);

    $cutoff = $now->sub(new DateInterval('P' . KEEP_DAYS . 'D'));

    $response['run_at']    = $now->format('Y-m-d H:i:s');
    $response['cutoff_at'] = $cutoff->format('Y-m-d H:i:s');

    // ---------- Пути ----------
    $sourceDir = __DIR__ . DIRECTORY_SEPARATOR . SOURCE_DIR;
    if (!is_dir($sourceDir)) {
        throw new RuntimeException("Каталог-источник не найден: $sourceDir");
    }
    $response['source_dir'] = $sourceDir;

    $arcDir = ARC_PATH;
    if (!preg_match('~^([A-Za-z]:[\\\\/]|/)~', $arcDir)) {
        $arcDir = __DIR__ . DIRECTORY_SEPARATOR . $arcDir;
    }
    if (!is_dir($arcDir) && !@mkdir($arcDir, 0775, true) && !is_dir($arcDir)) {
        throw new RuntimeException("Не удалось создать каталог архива: $arcDir");
    }
    $response['archive_dir'] = $arcDir;

    // ---------- Поиск файлов по регулярке ----------
    $regex = '/^' . FILE_PATTERN . '$/u';
    $entries = scandir($sourceDir);
    if ($entries === false) {
        throw new RuntimeException("Не удалось прочитать каталог: $sourceDir");
    }

    $candidates = []; // [name, path, id, dt(Y-m-d H:i:s), ts, dateFolder]
    foreach ($entries as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }
        $path = $sourceDir . DIRECTORY_SEPARATOR . $name;
        if (!is_file($path)) {
            continue;
        }
        if (preg_match($regex, $name, $m) !== 1) {
            continue;
        }

        $dtStr = $m['dt']; // YYYYMMDD-hhmmss
        $dateCompact = str_replace('-', '', $dtStr); // YYYYMMDDhhmmss

        $dt = DateTimeImmutable::createFromFormat('!YmdHis', $dateCompact, $tz);
        if ($dt === false || $dt->format('YmdHis') !== $dateCompact) {
            $response['skipped']++;
            $response['errors'][] = "Невалидная дата в имени: $name ($dtStr)";
            continue;
        }

        $candidates[] = [
            'name'       => $name,
            'path'       => $path,
            'id'         => $m['id'],
            'dt'         => $dt,
            'ts'         => $dt->getTimestamp(),
            'dateFolder' => $dt->format('Ymd'), // YYYYMMDD
        ];
    }

    $response['found_files'] = count($candidates);

    // ---------- Отбор «старше N дней» ----------
    $cutoffTs = $cutoff->getTimestamp();
    $toMove = [];
    foreach ($candidates as $c) {
        if ($c['ts'] < $cutoffTs) {
            $toMove[] = $c;
        }
    }

    // ---------- Опция упаковки (пока выключена) ----------
    // Когда включишь PACK_MODE — сгруппируй $toMove по $c['dt']->format('YmdHis'),
    // упакуй каждую группу в ARC_PATH/id/YYYYMMDD/YYYYMMDD-hhmmss.{zip|7z}
    // и удали исходники. Сейчас просто переносим по одному.
    if (PACK_MODE !== 'none') {
        $response['errors'][] = "PACK_MODE='$PACK_MODE' пока не реализован, переносим по одному";
    }

    // ---------- Перенос ----------
    foreach ($toMove as $c) {
        $destDir = $arcDir . DIRECTORY_SEPARATOR . $c['id'] . DIRECTORY_SEPARATOR . $c['dateFolder'];
        if (!is_dir($destDir) && !@mkdir($destDir, 0775, true) && !is_dir($destDir)) {
            $response['errors'][] = "Не удалось создать каталог: $destDir";
            continue;
        }

        $destPath = $destDir . DIRECTORY_SEPARATOR . $c['name'];

        // Защита от коллизии имён: если файл уже есть — добавляем суффикс
        if (file_exists($destPath)) {
            $info = pathinfo($c['name']);
            $base = $info['filename'] ?? $c['name'];
            $ext  = isset($info['extension']) ? '.' . $info['extension'] : '';
            $i = 1;
            do {
                $destPath = $destDir . DIRECTORY_SEPARATOR . $base . '_dup' . $i . $ext;
                $i++;
            } while (file_exists($destPath) && $i < 1000);
        }

        if (@rename($c['path'], $destPath)) {
            $response['moved_files']++;
        } else {
            // fallback: copy+unlink (например, если архив на другом разделе)
            if (@copy($c['path'], $destPath) && @unlink($c['path'])) {
                $response['moved_files']++;
            } else {
                $response['errors'][] = "Не удалось перенести: {$c['name']} -> $destPath";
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