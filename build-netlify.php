<?php

require __DIR__ . '/vendor/autoload.php';

$app = require __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$html = view('home')->render();
$html = str_replace(
    ['http://split_services.test/', 'https://split_services.test/', 'http://split_services.test', 'https://split_services.test'],
    ['/', '/', '/', '/'],
    $html
);

$out = __DIR__ . '/netlify-publish';
if (!is_dir($out) && !mkdir($out, 0777, true) && !is_dir($out)) {
    fwrite(STDERR, "Could not create publish directory\n");
    exit(1);
}

file_put_contents($out . '/index.html', $html);

$copy = function (string $relative) use ($out): void {
    $source = __DIR__ . '/public/' . $relative;
    $target = $out . '/' . $relative;
    if (!is_dir($source)) {
        fwrite(STDERR, "Missing public/{$relative}\n");
        exit(1);
    }
    if (!is_dir($target) && !mkdir($target, 0777, true) && !is_dir($target)) {
        fwrite(STDERR, "Could not create {$target}\n");
        exit(1);
    }
    foreach (scandir($source) as $file) {
        if ($file === '.' || $file === '..') {
            continue;
        }
        $from = $source . '/' . $file;
        if (is_file($from)) {
            copy($from, $target . '/' . $file);
        }
    }
};

$copy('css');
$copy('js');
$copy('images');

if (is_file(__DIR__ . '/public/favicon.ico')) {
    copy(__DIR__ . '/public/favicon.ico', $out . '/favicon.ico');
}
if (is_file(__DIR__ . '/public/robots.txt')) {
    copy(__DIR__ . '/public/robots.txt', $out . '/robots.txt');
}

echo "Published static site to netlify-publish\n";
