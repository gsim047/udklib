<?php
// test.php - проверка прав записи
echo "=== ТЕСТ ПРАВ ===\n";

$test_file = __DIR__ . '/test_write.txt';
if (file_put_contents($test_file, "Тест записи " . date('Y-m-d H:i:s'))) {
    echo "✅ Права на запись есть!\n";
    echo "Файл создан: $test_file\n";
    echo "Содержимое: " . file_get_contents($test_file) . "\n";
    unlink($test_file);
    echo "Файл удалён\n";
} else {
    echo "❌ Нет прав на запись!\n";
    echo "Проверьте права на директорию: " . __DIR__ . "\n";
}

// Проверяем константы
echo "\n=== КОНСТАНТЫ ===\n";
echo "MAX_DATA_SIZE: " . MAX_DATA_SIZE . "\n";
echo "LOCK_RETRIES: " . LOCK_RETRIES . "\n";
echo "SECRET_SALT: " . SECRET_SALT . "\n";

// Проверяем версию PHP
echo "\n=== PHP ===\n";
echo "PHP version: " . phpversion() . "\n";
echo "SAPI: " . php_sapi_name() . "\n";
?>