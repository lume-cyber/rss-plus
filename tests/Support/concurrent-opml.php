<?php

use App\Http\Controllers\OpmlController;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

require __DIR__ . '/../../vendor/autoload.php';
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $path, $number] = $argv;
config(['app.config_file' => $path]);
$controller = app(OpmlController::class);
$file = UploadedFile::fake()->createWithContent('test.opml',
    '<opml version="2.0"><body><outline xmlUrl="https://example.org/shared"/>'
    . '<outline xmlUrl="https://example.org/' . $number . '"/></body></opml>');
$request = Request::create('/manage/feeds/opml/preview', 'POST', [], [], ['file' => $file]);
$token = $controller->preview($request)->getData()->token;

// Neither worker can save until both have previewed the original configuration.
touch($path . '.' . $number);
$until = microtime(true) + 10;
while (!is_file($path . '.' . (1 - $number))) {
    if (microtime(true) > $until) {
        throw new RuntimeException('Second import worker never arrived.');
    }
    usleep(10000);
}
$request->merge(['token' => $token, 'selected' => ['0', '1']]);
$controller->import($request);
