<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Build a complete pair of files, then atomically switch both readers to the new directory. */
final class Snapshot
{
    private const array FILES = ['parcels.db', 'jicin.mbtiles'];

    public function __construct(private readonly string $data)
    {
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
        $previous = is_link($current) ? readlink($current) : null;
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

            foreach (self::FILES as $file) {
                $this->ensureLink($file);
            }
            if (!symlink($name, $next) || !rename($next, $current)) {
                throw new RuntimeException('Přepnutí na nový dataset selhalo.');
            }
            $published = true;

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
        foreach (glob("$directory/*") as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        rmdir($directory);
    }
}
