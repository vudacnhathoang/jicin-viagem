<?php

declare(strict_types=1);

use App\Services\Snapshot;

require __DIR__ . '/bootstrap.php';

$data = sys_get_temp_dir() . '/jicin-' . bin2hex(random_bytes(6));
$snapshot = new Snapshot($data);
$write = static function (string $directory, string $version): void {
    file_put_contents("$directory/parcels.db", "db $version");
    file_put_contents("$directory/jicin.mbtiles", "tiles $version");
};
try {
    $snapshot->rebuild(fn($directory) => $write($directory, 'a'));
    $first = readlink("$data/current");
    expectFailure(fn() => $snapshot->rebuild(function ($directory) {
        file_put_contents("$directory/parcels.db", 'incomplete');
    }), RuntimeException::class);
    check(readlink("$data/current") === $first, 'Po chybě musí zůstat aktivní původní verze.');

    $snapshot->rebuild(function ($directory) use ($snapshot, $data, $write) {
        expectFailure(fn() => $snapshot->rebuild(fn($other) => $write($other, 'bad')), RuntimeException::class);
        $write($directory, 'b');
        check(file_get_contents("$data/parcels.db") === 'db a', 'Nová verze se nesmí ukázat před dokončením.');
    });

    check(file_get_contents("$data/parcels.db") === 'db b', 'Chybí nová databáze.');
    check(file_get_contents("$data/jicin.mbtiles") === 'tiles b', 'Chybí nové dlaždice.');
    check(!file_exists("$data/$first"), 'Původní verze měla být uvolněna.');
    echo "Snapshot OK\n";
} finally {
    foreach (glob("$data/*") as $item) {
        if (is_link($item) || is_file($item)) {
            unlink($item);
        } else {
            foreach (glob("$item/*") as $file) {
                unlink($file);
            }
            rmdir($item);
        }
    }
    rmdir($data);
}
