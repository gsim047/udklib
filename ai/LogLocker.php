<?php
/**
 * LogLocker — блокировка на время жизни скрипта + генерация имён лог-файлов.
 *
 * Использование:
 *   $log = new LogLocker();
 *   $file = $log->getname('app', 'log'); // LOG_PATH/app<date>.log
 *   // ... при выходе из скрипта деструктор снимет блокировку и удалит lock
 *
 * LOG_PATH:
 *   - абсолютный (/var/log/myapp) — используется как есть
 *   - относительный, начинается с "./" — считается от папки этого PHP-файла
 *   - любой другой относительный — тоже считается от папки этого файла
 */

declare(strict_types=1);

final class LogLocker
{
    /** @var resource|null */
    private $lockHandle = null;

    /** @var string Полный путь к lock-файлу */
    private string $lockFile = '';

    /** @var string Метка времени YYYYMMDD-hhmmss */
    private string $date = '';

    /** @var string Нормализованный абсолютный путь к LOG_PATH */
    private string $logPath = '';

    /**
     * @param string $logPath Путь к папке логов (из LOG_PATH).
     * @param string $timezone Часовой пояс для даты.
     */
    public function __construct(string $logPath, string $timezone = 'Europe/Moscow')
    {
        date_default_timezone_set($timezone);

        $this->logPath = $this->normalizePath($logPath);
        $this->ensureDir($this->logPath);

        $this->acquireLock();
    }

    /**
     * Возвращает полное имя файла: LOG_PATH/$name$date.$ext
     */
    public function getname(string $name, string $ext): string
    {
        $ext = ltrim($ext, '.');
        return $this->logPath . DIRECTORY_SEPARATOR . $name . $this->date . '.' . $ext;
    }

    /** Текущая метка времени (может пригодиться снаружи) */
    public function getDate(): string
    {
        return $this->date;
    }

    /** Полный путь к LOG_PATH */
    public function getLogPath(): string
    {
        return $this->logPath;
    }

    // ---------------- Внутреннее ----------------

    /**
     * Пытается создать и заблокировать lock-файл. При неудаче — ждёт 1 сек и повторяет.
     * Метка времени перегенерируется на каждой попытке (см. п.1 ТЗ).
     */
    private function acquireLock(): void
    {
        while (true) {
            // 1) Свежая метка времени
            $this->date = date('Ymd-His');

            // 2) Путь к lock-файлу
            $lockFile = $this->logPath . DIRECTORY_SEPARATOR . $this->date . '.lock';

            // 3) Пытаемся открыть/создать и заблокировать
            $fh = @fopen($lockFile, 'c');
            if ($fh !== false) {
                if (flock($fh, LOCK_EX | LOCK_NB)) {
                    $this->lockHandle = $fh;
                    $this->lockFile   = $lockFile;
                    return;
                }
                fclose($fh);
            }

            // 4) Не вышло — ждём секунду и повторяем
            sleep(1);
        }
    }

    /**
     * Деструктор: пауза 1 сек, снятие блокировки, удаление lock-файла.
     */
    public function __destruct()
    {
        sleep(1);

        if ($this->lockHandle !== null) {
            @flock($this->lockHandle, LOCK_UN);
            @fclose($this->lockHandle);
            $this->lockHandle = null;
        }

        if ($this->lockFile !== '' && is_file($this->lockFile)) {
            @unlink($this->lockFile);
        }
    }

    /**
     * Нормализует путь: абсолютный оставляет, относительный "./..." (и любой другой)
     * считает от директории этого файла.
     */
    private function normalizePath(string $path): string
    {
        $path = trim($path);
        if ($path === '') {
            throw new InvalidArgumentException('LOG_PATH пуст');
        }

        // Абсолютный Unix / Windows
        if (preg_match('~^(/|[A-Za-z]:[\\\\/])~', $path)) {
            return rtrim($path, "/\\");
        }

        // Относительный — от папки этого файла
        $base = __DIR__;
        // Убираем ведущее "./"
        $path = preg_replace('~^\.[\\\\/]~', '', $path);
        $path = str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $path);

        return rtrim($base . DIRECTORY_SEPARATOR . $path, "/\\");
    }

    private function ensureDir(string $dir): void
    {
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException("Не удалось создать каталог логов: $dir");
        }
    }
}