#!/usr/bin/env php
<?php
/**
 * check_git_hooks.php
 * Проверка .git/hooks на потенциально вредоносные хуки.
 * Запуск: php ~/bin/check_git_hooks.php  (из корня проекта)
 */

declare(strict_types=1);

$hooksDir = getcwd() . '/.git/hooks';

// ---------- 1. Проверка наличия папки ----------
if (!is_dir($hooksDir)) {
    fwrite(STDERR, "❌ Папка .git/hooks не найдена. Ты точно в корне git-проекта?\n");
    exit(1);
}

echo "🔍 Проверяю: $hooksDir\n\n";

// ---------- 2. Проверка core.hooksPath ----------
$hooksPath = trim((string)shell_exec('git config --get core.hooksPath 2>/dev/null'));
if ($hooksPath !== '') {
    echo "⚠️  ВНИМАНИЕ: настроен core.hooksPath = $hooksPath\n";
    echo "   Git будет искать хуки не в .git/hooks, а там. Проверь и эту папку!\n\n";
}

// ---------- 3. Подозрительные паттерны ----------
$suspiciousPatterns = [
    'curl '            => 'скачивание через curl',
    'wget '            => 'скачивание через wget',
    'base64 -d'        => 'декодирование base64 (обфускация)',
    'base64 --decode'  => 'декодирование base64 (обфускация)',
    'eval('            => 'eval (динамическое исполнение)',
    'nohup '           => 'запуск в фоне (nohup)',
    'disown'           => 'отвязка процесса (disown)',
    '/dev/tcp/'        => 'сетевое соединение через bash',
    'nc -'             => 'netcat',
    'bash -i'          => 'интерактивный shell',
    'sh -c'            => 'выполнение произвольной команды',
    'chmod +x'         => 'выдача прав на исполнение',
    '.ssh/'            => 'доступ к SSH-ключам',
    '.bashrc'          => 'модификация shell-профиля',
    'crontab'          => 'установка в cron',
    'osascript'        => 'выполнение AppleScript (macOS)',
    'powershell'       => 'PowerShell (Windows)',
    'Invoke-WebRequest'=> 'скачивание (PowerShell)',
    'IEX('             => 'Invoke-Expression (PowerShell)',
];

// ---------- 4. Перебор файлов в hooks ----------
$files = scandir($hooksDir);
$found = 0;
$warnings = 0;

foreach ($files as $file) {
    if ($file === '.' || $file === '..') {
        continue;
    }

    $path = $hooksDir . '/' . $file;
    if (!is_file($path)) {
        continue;
    }

    $isSample = str_ends_with($file, '.sample');
    $isExecutable = is_executable($path);
    $size = filesize($path);

    // Активный хук = не .sample и (исполняемый или имеет shebang)
    $content = (string)file_get_contents($path);
    $hasShebang = str_starts_with($content, '#!');
    $isActive = !$isSample && ($isExecutable || $hasShebang);

    $status = $isActive ? '🔴 АКТИВНЫЙ' : ($isSample ? '⚪ sample' : '🟡 не исп. (.sample нет, но и не executable)');

    echo "— $file  [$status, {$size} байт]\n";

    if ($isActive) {
        $found++;
    }

    // Ищем паттерны только в активных хуках (в .sample они безопасны)
    if ($isActive) {
        $lower = strtolower($content);
        foreach ($suspiciousPatterns as $pattern => $desc) {
            if (str_contains($lower, strtolower($pattern))) {
                echo "   ⚠️  найдено: «$pattern» — $desc\n";
                $warnings++;
            }
        }

        // Показываем первые строки для наглядности
        $lines = preg_split('/\R/', $content);
        echo "   ── первые строки ──\n";
        foreach (array_slice($lines, 0, 5) as $line) {
            echo "   | " . rtrim($line) . "\n";
        }
        echo "\n";
    }
}

// ---------- 5. Итог ----------
echo str_repeat('─', 50) . "\n";
if ($found === 0 && $warnings === 0) {
    echo "✅ Активных хуков не найдено. Всё чисто.\n";
    exit(0);
}

if ($warnings > 0) {
    echo "🚨 Найдено активных хуков: $found. Подозрительных паттернов: $warnings.\n";
    echo "   НЕ запускай git commit, пока не проверишь содержимое вручную!\n";
    exit(2);
}

echo "ℹ️  Найдено активных хуков: $found (без явных признаков вредоносности).\n";
echo "   Всё равно просмотри их глазами — паттерны не гарантируют безопасность.\n";
exit(0);
