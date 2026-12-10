<?php

require_once __DIR__ . '/Parsedown.php';

// Один инстанс на весь запрос — быстрее, чем создавать в цикле
$GLOBALS['parsedown'] = new Parsedown();
$GLOBALS['parsedown']->setBreaksEnabled(true); // одиночный \n → <br>
$GLOBALS['parsedown']->setSafeMode(true);      // вырежет опасный HTML
$GLOBALS['parsedown']->setMarkupEscaped(true); // на всякий случай

/**
 * index.php - просмотрщик логов biz_YYYY-MM-DD.log
 * С автоопределением пути к логам
 */

// ========== НАСТРОЙКИ ==========
$LOG_PREFIX = 'biz_';
$LOG_EXT = '.log';
$DEFAULT_SHIFT = 0;

// ========== АВТООПРЕДЕЛЕНИЕ ПУТИ ==========
$possible_paths = array(
    __DIR__,
    dirname(__DIR__),
    __DIR__ . '/../',
    '/var/www/u0533951/data/www/httpdocs/gsim047.ru/',
    '/var/www/u0533951/data/www/httpdocs/',
);

$LOG_DIR = null;
foreach ($possible_paths as $path) {
    $test_files = glob($path . '/' . $LOG_PREFIX . '*.log');
    if (!empty($test_files)) {
        $LOG_DIR = $path;
        break;
    }
}

if ($LOG_DIR === null) {
    $LOG_DIR = __DIR__;
}

// ========== ОБРАБОТКА ПАРАМЕТРОВ ==========
$shift = isset($_GET['shift']) ? intval($_GET['shift']) : $DEFAULT_SHIFT;

$date = new DateTime();
$date->modify("$shift days");
$date_str = $date->format('Y-m-d');
$log_file = $LOG_DIR . '/' . $LOG_PREFIX . $date_str . $LOG_EXT;

// ========== ФУНКЦИИ ==========
function formatLogMessage($message) {
    // Заменяем ведущие пробелы на non-breaking space (сохраняет отступы)
    $message = preg_replace_callback('/^ +/m', function($m) {
        return str_repeat("\xC2\xA0", strlen($m[0]));
    }, $message);

    // Автолинк голых URL: https://... → <https://...> (markdown-синтаксис)
    $message = preg_replace(
        '~(?<!["\'=(])(https?://[^\s<>"\')]+)~i',
        '<$1>',
        $message
    );

    // $message приходит СЫРЫМ (не экранированным).
    // Parsedown с safe mode сам экранирует HTML.
    $html = $GLOBALS['parsedown']->text($message);

    // Убираем внешний <p>...</p>, который Parsedown добавляет
    // (у нас каждая строка в своём div — <p> тут лишний)
    $html = preg_replace('~^<p>|</p>\s*$~', '', $html);

    // Открываем ссылки в новой вкладке + rel
    $html = preg_replace(
        '~<a href="([^"]+)"~',
        '<a href="$1" target="_blank" rel="noopener noreferrer"',
        $html
    );

    // Укорачиваем длинный видимый текст ссылок (как было у тебя)
    $html = preg_replace_callback(
        '~<a ([^>]*)>([^<]{80,})</a>~u',
        function($m) {
            $text = $m[2];
            $short = mb_substr($text, 0, 77, 'UTF-8') . '...';
            return '<a ' . $m[1] . '>' . $short . '</a>';
        },
        $html
    );

    return $html;
}

function esc_html($text) {
    return htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function formatLogEntry($line) {
    if (strpos($line, '--------------------------------------------------------------------------------') === 0) {
        return '<div class="separator">' . esc_html($line) . '</div>';
    }
    if (preg_match('/^\[([^\]]+)\]\s+(\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2})$/', $line, $matches)) {
        $hostname = esc_html($matches[1]);
        $timestamp = esc_html($matches[2]);
        return '<div class="header-line">[' . $hostname . '] ' . $timestamp . '</div>';
    }
    //return '<div class="log-line">' . formatLogMessage(esc_html($line)) . '</div>';
    return '<div class="log-line">' . formatLogMessage($line) . '</div>';
}

function readLogFile($file) {
    if (!file_exists($file)) {
        return null;
    }
    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return null;
    }
    return $lines;
}

// ========== ЧТЕНИЕ ЛОГА ==========
$log_lines = readLogFile($log_file);
$file_exists = ($log_lines !== null);
$total_lines = $file_exists ? count($log_lines) : 0;

// ========== СТРАНИЦА ==========
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BizLog</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="container">
        <!-- Заголовок -->
        <div class="header">
            <h1>📋 BizLog</h1>
            <div class="date-info">
                <strong><?php echo $date->format('d.m.Y'); ?></strong>
                <span style="color:#30363d;margin:0 10px;">|</span>
                <span><?php echo $file_exists ? $total_lines . ' строк' : ''; ?></span>
            </div>
        </div>

        <!-- Навигация -->
        <div class="nav">
            <span class="nav-label">📅</span>
            <a href="?shift=<?php echo $shift - 10; ?>">⏪ -10</a>
            <a href="?shift=<?php echo $shift - 1; ?>">◀ -1</a>
            <span class="spacer">|</span>
            <?php if ($shift == 0): ?>
                <a href="?shift=0" class="current">Сегодня</a>
            <?php else: ?>
                <a href="?shift=0">Сегодня</a>
            <?php endif; ?>
            <span class="spacer">|</span>
            <a href="?shift=<?php echo $shift + 1; ?>">+1 ▶</a>
            <a href="?shift=<?php echo $shift + 10; ?>">+10 ⏩</a>
            <?php if ($shift != 0): ?>
                <span style="color:#8b949e;margin-left:10px;font-size:12px;">
                    (<?php echo $shift > 0 ? '+' : ''; ?><?php echo $shift; ?>)
                </span>
            <?php endif; ?>
        </div>

        <!-- Содержимое лога -->
        <div class="log-container">
            <?php if ($file_exists && $total_lines > 0): ?>
                <?php foreach ($log_lines as $line): ?>
                    <?php echo formatLogEntry($line); ?>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-log">
                    <span class="icon">📭</span>
                    <span>Нет данных</span>
                </div>
            <?php endif; ?>
        </div>

        <!-- Подвал -->
        <div style="margin-top:20px;text-align:center;color:#484f58;font-size:11px;border-top:1px solid #21262d;padding-top:15px;">
            <span id="current-time"></span>
        </div>
    </div>

    <script>
        function updateTime() {
            const now = new Date();
            const str = String(now.getHours()).padStart(2, '0') + ':' +
                       String(now.getMinutes()).padStart(2, '0') + ':' +
                       String(now.getSeconds()).padStart(2, '0');
            document.getElementById('current-time').textContent = str;
        }
        updateTime();
        setInterval(updateTime, 1000);
        
        <?php if ($shift == 0 && $file_exists): ?>
        document.addEventListener('DOMContentLoaded', function() {
            const container = document.querySelector('.log-container');
            if (container) {
                container.scrollTop = container.scrollHeight;
            }
        });
        <?php endif; ?>
    </script>
</body>
</html>