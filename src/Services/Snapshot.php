<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

/** Build a complete pair of files, then atomically switch both readers to the new directory. */
final class Snapshot
{
    private const array FILES = ['parcels.db', 'jicin.mbtiles'];

    public function __construct(private readonly string $data)
    {
    }

    public function open(bool $tiles): ?PDO
    {
        // The lock file stores the release name. Docker may cache a replaced symlink on macOS.
        // Hold the shared lock only until SQLite owns an open file descriptor.
        $guard = "$this->data/publish.lock";
        $lock = is_file($guard) ? fopen($guard, 'r') : null;
        try {
            if ($lock !== null && (!$lock || !flock($lock, LOCK_SH))) {
                throw new RuntimeException('Nepodařilo se otevřít aktuální verzi dat.');
            }
            $release = $lock ? $this->readRelease($lock) : null;
            $directory = $release ? "$this->data/$release" : $this->data;
            $file = $directory . ($tiles ? '/jicin.mbtiles' : '/parcels.db');
            if (!is_file($file)) {
                return null;
            }

            return new PDO("sqlite:$file", options: [
                PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY,
            ]);
        } finally {
            if ($lock) {
                fclose($lock);
            }
        }
    }

    public function rebuild(callable $build): void
    {
        if (!is_dir($this->data) && !mkdir($this->data, 0755, true)) {
            throw new RuntimeException('Nelze vytvořit datovou složku.');
        }
        $lock = fopen("$this->data/import.lock", 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Import již běží nebo nelze získat zámek.');
        }

        $name = 'snapshot-' . bin2hex(random_bytes(6));
        $directory = "$this->data/$name";
        $current = "$this->data/current";
        $next = "$this->data/$name.next";
        $published = false;
        try {
            if (!mkdir($directory, 0755)) {
                throw new RuntimeException("Nelze vytvořit $directory.");
            }
            $build($directory);
            foreach (self::FILES as $file) {
                if (!is_file("$directory/$file") || filesize("$directory/$file") === 0) {
                    throw new RuntimeException("Ve výstupu chybí $file.");
                }
            }

            $guard = fopen("$this->data/publish.lock", 'c+');
            if (!$guard || !flock($guard, LOCK_EX)) {
                throw new RuntimeException('Nepodařilo se zamknout publikaci.');
            }
            try {
                $previous = $this->readRelease($guard) ?? (is_link($current) ? readlink($current) : null);
                foreach (self::FILES as $file) {
                    $this->ensureLink($file);
                }
                if (!symlink($name, $next) || !rename($next, $current)) {
                    throw new RuntimeException('Přepnutí na nový dataset selhalo.');
                }
                $published = true;
                // Keep the inode stable for bind mounts. Release names have a fixed length.
                rewind($guard);
                if (fwrite($guard, $name) !== strlen($name) || !fflush($guard)) {
                    throw new RuntimeException('Zápis aktivní verze dat selhal.');
                }
            } finally {
                fclose($guard);
            }

            if ($previous && preg_match('/^snapshot-[a-f0-9]{12}$/D', $previous)) {
                $this->remove("$this->data/$previous");
            }
        } finally {
            if (!$published) {
                if (is_link($next)) {
                    unlink($next);
                }
                $this->remove($directory);
            }
            fclose($lock);
        }
    }

    /** @param resource $lock */
    private function readRelease($lock): ?string
    {
        $name = stream_get_contents($lock);
        if ($name === '') {
            return null;
        }
        if (!$name || !preg_match('/^snapshot-[a-f0-9]{12}$/D', $name)) {
            throw new RuntimeException('Neplatný identifikátor dat.');
        }

        return $name;
    }

    private function ensureLink(string $file): void
    {
        $path = "$this->data/$file";
        if (is_link($path)) {
            if (readlink($path) !== "current/$file") {
                throw new RuntimeException("Neočekávaný odkaz $path.");
            }
            return;
        }

        // Preserve the standalone database created manually before the first full import.
        if (file_exists($path) && (!is_file($path) || file_exists("$path.bak") || !rename($path, "$path.bak"))) {
            throw new RuntimeException("Nelze zálohovat $path.");
        }
        if (!symlink("current/$file", $path)) {
            throw new RuntimeException("Nelze vytvořit odkaz $path.");
        }
    }

    private function remove(string $directory): void
    {
        if (!is_dir($directory) || is_link($directory)) {
            return;
        }
        foreach (['parcels.db', 'parcels.db-journal', 'jicin.mbtiles', 'jicin.mbtiles-journal', 'parcels.geojsonl'] as $name) {
            if (is_file("$directory/$name")) {
                unlink("$directory/$name");
            }
        }
        rmdir($directory);
    }
}
