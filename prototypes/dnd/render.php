<?php

// Render a standalone preview locally: php prototypes/dnd/render.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true, flags: JSON_THROW_ON_ERROR);
$image = fn (string $file) => 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/'.$file)));
$html = view()->file(__DIR__.'/create-entry.blade.php', [
    'gatewayCss' => file_get_contents(public_path('build/'.$manifest['resources/css/app.css']['file'])),
    'alpineJs' => file_get_contents($root.'/node_modules/alpinejs/dist/cdn.min.js'),
    'emblem' => $image('Gateway_logo_circle.png'),
    'wordmark' => $image('no-bg-gateway-logo.png'),
])->render();

$directory = storage_path('app/private/dnd-ui-preview');
Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
file_put_contents($directory.'/index.html', $html);
echo $directory.DIRECTORY_SEPARATOR.'index.html'.PHP_EOL;
