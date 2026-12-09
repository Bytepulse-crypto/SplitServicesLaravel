<?php

require __DIR__ . '/vendor/autoload.php';

$app = require __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$request = Illuminate\Http\Request::create('/');
$session = $app->make('session')->driver();
$session->start();
$request->setLaravelSession($session);
$app->instance('request', $request);
Illuminate\Support\Facades\View::share('errors', new Illuminate\Support\ViewErrorBag());

$html = view('home')->render();
$html = str_replace(
    [
        'http://split_services.test/',
        'https://split_services.test/',
        'http://split_services.test',
        'https://split_services.test',
        'http://localhost/',
        'https://localhost/',
        'http://localhost',
        'https://localhost',
    ],
    ['/', '/', '/', '/', '/', '/', '/', '/'],
    $html
);

$html = preg_replace(
    '#<form class="contact-form" action="[^"]*" method="post">\s*<input type="hidden" name="_token" value="[^"]*"[^>]*>#',
    '<form class="contact-form" name="service-request" method="POST" action="/thank-you.html" data-netlify="true" netlify-honeypot="bot-field">'
        . '<input type="hidden" name="form-name" value="service-request">'
        . '<p hidden><label>Do not fill this out: <input name="bot-field"></label></p>',
    $html,
    1
);

$html = preg_replace('#<li><a href="[^"]*">Admin</a></li>#', '<li><a href="/admin/login">Admin</a></li>', $html);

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

$thankYou = <<<'HTML'
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Request sent — Split Services</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700&family=Syne:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/css/site.css">
</head>
<body>
    <div class="noise" aria-hidden="true"></div>
    <main class="admin-main">
        <section class="admin-login">
            <div class="admin-card admin-login-card">
                <p class="eyebrow">Split Services</p>
                <h1>Request sent</h1>
                <p class="admin-lead">Thanks! Your service request has been sent. Our team will contact you shortly.</p>
                <a class="btn btn-primary" href="/#contact">Back to site</a>
            </div>
        </section>
    </main>
</body>
</html>
HTML;

file_put_contents($out . '/thank-you.html', $thankYou);

$copyTree = function (string $source, string $target) use (&$copyTree): void {
    if (!is_dir($target) && !mkdir($target, 0777, true) && !is_dir($target)) {
        fwrite(STDERR, "Could not create {$target}\n");
        exit(1);
    }
    foreach (scandir($source) as $file) {
        if ($file === '.' || $file === '..') {
            continue;
        }
        $from = $source . DIRECTORY_SEPARATOR . $file;
        $to = $target . DIRECTORY_SEPARATOR . $file;
        if (is_dir($from)) {
            $copyTree($from, $to);
            continue;
        }
        copy($from, $to);
    }
};

$copyTree(__DIR__ . '/netlify/static', $out);

echo "Published static site to netlify-publish\n";
