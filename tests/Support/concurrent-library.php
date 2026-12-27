<?php

use App\Reading\ReadingState;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
[, $database, $number] = $argv;
config(['database.connections.sqlite.database' => $database, 'app.config_file' => $database.'.feeds']);
touch($database.'.'.$number);
$until = microtime(true) + 10;
while (!file_exists($database.'.'.(1 - $number))) {
    if (microtime(true) > $until) {
        throw new RuntimeException('Other writer never arrived.');
    }
    usleep(1000);
}
$library = app(ReadingState::class);
$flag = $number === '0' ? 'bookmarked' : 'later';
for ($id = 1; $id <= 20; ++$id) {
    $library->change(1, $id, false, [$flag => true, 'read' => true]);
}
echo "complete";
