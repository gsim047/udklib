#!/usr/bin/env php
<?php
/**
 * Автоочистка старых логов (180 дней)
 * Совместимость с PHP 5.6
 */

// ========== НАСТРОЙКИ ==========
$MAX_DATA_SIZE = 4096;
$LOCK_RETRIES = 6;
$LOCK_DELAY = 10;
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

//debugWrite("=== НОВЫЙ ЗАПРОС ===");

// Определяем имя текущего скрипта
$script_name = basename(isset($_SERVER['SCRIPT_FILENAME']) ? $_SERVER['SCRIPT_FILENAME'] : __FILE__);

//debugWrite("script_name: $script_name");

// Определяем директорию для логов
$log_dir = __DIR__;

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

debugWrite("=== END ===");
?>