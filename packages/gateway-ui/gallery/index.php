<?php
// Local-only component gallery. Bind PHP's built-in server to 127.0.0.1.
$root = dirname(__DIR__, 3);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$files = [
    '/gallery.css' => __DIR__.'/gallery.css',
    '/gallery.js' => __DIR__.'/gallery.js',
    '/sample.svg' => __DIR__.'/sample.svg',
    '/sample.pdf' => __DIR__.'/sample.pdf',
    '/sample.csv' => __DIR__.'/sample.csv',
    '/assets/gateway-ui.css' => $root.'/packages/gateway-ui/resources/public/gateway-ui.css',
    '/assets/gateway-ui.js' => $root.'/packages/gateway-ui/resources/public/gateway-ui.js',
];
if (isset($files[$path])) {
    if (!is_file($files[$path])) { http_response_code(404); exit('Gallery asset missing.'); }
    header('Content-Type: '.match (pathinfo($path, PATHINFO_EXTENSION)) { 'css' => 'text/css', 'js' => 'application/javascript', 'pdf' => 'application/pdf', 'csv' => 'text/csv', default => 'image/svg+xml' });
    readfile($files[$path]);
    return;
}
if ($path !== '/') { http_response_code(404); exit('Not found'); }
$loader = require $root.'/vendor/autoload.php';
$loader->addPsr4('Gateway\Ui\\', $root.'/packages/gateway-ui/src');
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$app->instance('request', Illuminate\Http\Request::capture());
$app->register(\Gateway\Ui\GatewayUiServiceProvider::class);
echo view()->file(__DIR__.'/gallery.blade.php')->render();

