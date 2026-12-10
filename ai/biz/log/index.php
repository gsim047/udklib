#!/usr/bin/env php
<?php
/**
 * Логгер с проверкой CRC32 + секретная соль
 * С поддержкой параметра n (hostname)
 * С автоочисткой старых логов (180 дней)
 * Совместимость с PHP 5.6
 */

// ========== НАСТРОЙКИ ==========
$MAX_DATA_SIZE = 1024;
$LOCK_RETRIES = 6;
$LOCK_DELAY = 10;
$SECRET_SALT = '##bizLog.01##';
$DEBUG_LOG = __DIR__ . '/debug.log';
$LOG_PREFIX = 'biz_';
$LOG_EXT = '.log';
$MAX_LOG_AGE_DAYS = 180; // Храним логи 180 дней (полгода)

// ========== ОТЛАДКА ==========
function debugWrite($msg) {
    global $DEBUG_LOG;
    $timestamp = date('Y-m-d H:i:s');
    @file_put_contents($DEBUG_LOG, "[$timestamp] $msg\n", FILE_APPEND);
}

debugWrite("=== НОВЫЙ ЗАПРОС ===");
debugWrite("REQUEST_METHOD: " . (isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'CLI'));

// Определяем имя текущего скрипта
$script_name = basename(isset($_SERVER['SCRIPT_FILENAME']) ? $_SERVER['SCRIPT_FILENAME'] : __FILE__);
$is_index = ($script_name === 'index.php');

debugWrite("script_name: $script_name");
debugWrite("is_index: " . ($is_index ? 'true' : 'false'));

// Определяем директорию для логов
if ($is_index) {
    $log_dir = dirname(__DIR__);
} else {
    $log_dir = __DIR__;
}

debugWrite("log_dir: $log_dir");
debugWrite("log_dir writable: " . (is_writable($log_dir) ? 'yes' : 'no'));

// ========== ФУНКЦИЯ ОЧИСТКИ СТАРЫХ ЛОГОВ ==========
function cleanOldLogs($log_dir, $prefix, $ext, $max_age_days) {
    global $DEBUG_LOG;
    
    debugWrite("=== НАЧАЛО ОЧИСТКИ СТАРЫХ ЛОГОВ ===");
    debugWrite("max_age_days: $max_age_days");
    
    // Находим все файлы логов
    $pattern = $log_dir . DIRECTORY_SEPARATOR . $prefix . '*' . $ext;
    $log_files = glob($pattern);
    
    if (empty($log_files)) {
        debugWrite("Нет файлов логов для проверки");
        return 0;
    }
    
    $deleted_count = 0;
    $now = time();
    $max_age_seconds = $max_age_days * 24 * 60 * 60;
    $cutoff_time = $now - $max_age_seconds;
    
    debugWrite("Текущее время: " . date('Y-m-d H:i:s', $now));
    debugWrite("Удаляем файлы старше: " . date('Y-m-d H:i:s', $cutoff_time));
    
    foreach ($log_files as $file) {
        // Получаем дату из имени файла
        $filename = basename($file);
        if (preg_match('/' . $prefix . '(\d{4}-\d{2}-\d{2})\.log$/', $filename, $matches)) {
            $file_date_str = $matches[1];
            $file_timestamp = strtotime($file_date_str);
            
            if ($file_timestamp === false) {
                debugWrite("Невозможно распарсить дату: $file_date_str");
                continue;
            }
            
            // Проверяем возраст файла
            if ($file_timestamp < $cutoff_time) {
                // Файл старше разрешённого срока - удаляем
                if (@unlink($file)) {
                    $deleted_count++;
                    debugWrite("УДАЛЁН: $filename (дата: $file_date_str, возраст: " . 
                              round(($now - $file_timestamp) / 86400) . " дней)");
                } else {
                    debugWrite("ОШИБКА: Не удалось удалить $filename");
                }
            } else {
                debugWrite("ОСТАВЛЯЕМ: $filename (дата: $file_date_str, возраст: " . 
                          round(($now - $file_timestamp) / 86400) . " дней)");
            }
        }
    }
    
    debugWrite("Очистка завершена. Удалено файлов: $deleted_count");
    debugWrite("=== КОНЕЦ ОЧИСТКИ ===");
    
    return $deleted_count;
}

// ========== ВЫПОЛНЯЕМ ОЧИСТКУ (НО НЕ ЧАЩЕ 1 РАЗА В ДЕНЬ) ==========
$last_clean_file = $log_dir . DIRECTORY_SEPARATOR . '.last_clean';
$do_clean = true;

// Проверяем, когда последний раз выполнялась очистка
if (file_exists($last_clean_file)) {
    $last_clean_time = @file_get_contents($last_clean_file);
    if ($last_clean_time !== false && is_numeric($last_clean_time)) {
        $now = time();
        $hours_since_clean = ($now - $last_clean_time) / 3600;
        
        // Если прошло меньше 24 часов - не выполняем очистку
        if ($hours_since_clean < 24) {
            $do_clean = false;
            debugWrite("Очистка пропущена. Последняя очистка была " . 
                      round($hours_since_clean, 1) . " часов назад");
        }
    }
}

if ($do_clean) {
    // Выполняем очистку
    $deleted = cleanOldLogs($log_dir, $LOG_PREFIX, $LOG_EXT, $MAX_LOG_AGE_DAYS);
    
    // Записываем время последней очистки
    @file_put_contents($last_clean_file, time());
    debugWrite("Очистка выполнена. Удалено файлов: $deleted");
}

// ========== ОСНОВНАЯ ЛОГИКА ПРИЁМА ДАННЫХ ==========

// Определяем режим работы (CLI или web)
$is_cli = (php_sapi_name() === 'cli');
debugWrite("is_cli: " . ($is_cli ? 'true' : 'false'));

// Получаем параметры
$hash = null;
$hostname = null;

if ($is_cli) {
    global $argv;
    foreach ($argv as $arg) {
        if (strpos($arg, 'h=') === 0) {
            $hash = substr($arg, 2);
        }
        if (strpos($arg, 'n=') === 0) {
            $hostname = substr($arg, 2);
        }
    }
    // Если не нашли в аргументах, пробуем из STDIN
    if ($hash === null || $hostname === null) {
        parse_str(file_get_contents('php://stdin'), $cli_input);
        if ($hash === null) {
            $hash = isset($cli_input['h']) ? $cli_input['h'] : null;
        }
        if ($hostname === null) {
            $hostname = isset($cli_input['n']) ? $cli_input['n'] : null;
        }
    }
} else {
    // В web режиме - из GET или POST параметров
    $hash = isset($_GET['h']) ? $_GET['h'] : (isset($_POST['h']) ? $_POST['h'] : null);
    $hostname = isset($_GET['n']) ? $_GET['n'] : (isset($_POST['n']) ? $_POST['n'] : null);
}

debugWrite("hash received: " . ($hash !== null ? $hash : 'null'));
debugWrite("hostname received: " . ($hostname !== null ? $hostname : 'null'));

// Если хэш не передан - выходим
if ($hash === null) {
    debugWrite("ERROR: hash is null");
    if (function_exists('http_response_code')) {
        http_response_code(400);
    }
    die("Ошибка: параметр h не указан");
}

// Получаем данные POST запроса
if ($is_cli) {
    $data = file_get_contents('php://stdin');
    if ($data === false) {
        $data = '';
    }
} else {
    $data = file_get_contents('php://input');
    if ($data === false) {
        $data = '';
    }
}

debugWrite("data size: " . strlen($data));
debugWrite("data first 100 chars: " . substr($data, 0, 100) . "...");

// Проверяем размер данных
$data_size = strlen($data);
if ($data_size > $MAX_DATA_SIZE) {
    debugWrite("ERROR: data size exceeds limit: $data_size > $MAX_DATA_SIZE");
    if (function_exists('http_response_code')) {
        http_response_code(413);
    }
    die("Ошибка: размер данных превышает " . $MAX_DATA_SIZE . " байт (получено: $data_size)");
}

// Добавляем соль и вычисляем CRC32
$data_with_salt = $data . $SECRET_SALT;
$calculated_hash = sprintf("%u", crc32($data_with_salt));

debugWrite("calculated_hash: $calculated_hash");
debugWrite("hash compare: " . ($calculated_hash === $hash ? 'MATCH' : 'MISMATCH'));

// Проверяем хэш
if ($calculated_hash !== $hash) {
    debugWrite("ERROR: hash mismatch");
    if (function_exists('http_response_code')) {
        http_response_code(403);
    }
    die("Ошибка: несовпадение CRC32 хэша");
}

// Всё ок - пишем в лог
$log_date = date('Y-m-d');
$log_file = $log_dir . DIRECTORY_SEPARATOR . $LOG_PREFIX . $log_date . '.log';

debugWrite("log_file: $log_file");

// Формируем запись с hostname и разделителями
$timestamp = date('Y-m-d H:i:s');
$hostname_prefix = ($hostname !== null) ? "[$hostname] " : "";
$separator = str_repeat('-', 80);

// Собираем запись
$log_entry = $separator . PHP_EOL;
$log_entry .= $hostname_prefix . $timestamp . PHP_EOL;
$log_entry .= $data . PHP_EOL;
$log_entry .= $separator . PHP_EOL . PHP_EOL;

debugWrite("log_entry size: " . strlen($log_entry));

// Пытаемся записать данные с блокировкой
$write_success = false;
$attempt = 0;

while ($attempt < $LOCK_RETRIES) {
    $attempt++;
    debugWrite("attempt $attempt of $LOCK_RETRIES");
    
    // Открываем файл для добавления (a+)
    $fp = @fopen($log_file, 'a+');
    if ($fp === false) {
        debugWrite("ERROR: failed to open file: $log_file");
        if ($attempt < $LOCK_RETRIES) {
            debugWrite("sleep " . $LOCK_DELAY . " seconds...");
            sleep($LOCK_DELAY);
            continue;
        }
        if (function_exists('http_response_code')) {
            http_response_code(500);
        }
        die("Ошибка: не удалось открыть файл лога");
    }
    
    debugWrite("file opened successfully");
    
    // Пытаемся получить эксклюзивную блокировку
    if (flock($fp, LOCK_EX)) {
        debugWrite("lock acquired");
        
        // Пишем запись
        $bytes_written = fwrite($fp, $log_entry);
        debugWrite("bytes_written: $bytes_written");
        
        if ($bytes_written !== false) {
            $write_success = true;
            debugWrite("data written successfully");
        } else {
            debugWrite("ERROR: fwrite failed");
        }
        
        // Снимаем блокировку и закрываем файл
        flock($fp, LOCK_UN);
        fclose($fp);
        debugWrite("file closed");
        
        if ($write_success) {
            break;
        }
    } else {
        debugWrite("ERROR: failed to acquire lock");
        fclose($fp);
        if ($attempt < $LOCK_RETRIES) {
            debugWrite("sleep " . $LOCK_DELAY . " seconds...");
            sleep($LOCK_DELAY);
        }
    }
}

// Выводим результат
if ($write_success) {
    debugWrite("SUCCESS: data logged to $log_file");
    if (function_exists('http_response_code')) {
        http_response_code(200);
    }
    echo "OK: Данные записаны в лог-файл " . $LOG_PREFIX . $log_date . ".log";
} else {
    debugWrite("ERROR: failed to write after $LOCK_RETRIES attempts");
    if (function_exists('http_response_code')) {
        http_response_code(500);
    }
    echo "Ошибка: не удалось записать данные после $LOCK_RETRIES попыток";
}

debugWrite("=== END ===");
?>