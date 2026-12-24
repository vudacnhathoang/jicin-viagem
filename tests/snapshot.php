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

    $snapshot->rebuild(static function ($directory) {
        foreach (['parcels.db', 'jicin.mbtiles'] as $name) {
            $db = new PDO("sqlite:$directory/$name");
            $db->exec('PRAGMA user_version=3');
        }
    });
    check(file_get_contents("$data/publish.lock") === readlink("$data/current"), 'Nesouhlasí identifikátor verze.');
    // Simulate Docker Desktop temporarily resolving the link to an obsolete directory.
    unlink("$data/current");
    symlink($first, "$data/current");
    foreach ([false, true] as $tiles) {
        $db = $snapshot->open($tiles);
        check($db?->query('PRAGMA user_version')->fetchColumn() === 3, 'API musí použít zveřejněnou verzi.');
        expectFailure(fn() => $db->exec('CREATE TABLE forbidden (x INTEGER)'), PDOException::class);
    }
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
