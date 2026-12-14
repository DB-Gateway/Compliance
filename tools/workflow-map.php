<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureComplianceFeature;
use App\Http\Middleware\EnsureRole;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

require dirname(__DIR__).'/vendor/autoload.php';

$arguments = array_values(array_diff(array_slice($argv, 1), ['--all']));
[$query, $role] = array_pad($arguments, 2, null);

if ($role !== null && ! isset(User::ROLES[$role])) {
    fwrite(STDERR, 'Unknown role. Choose from: '.implode(', ', array_keys(User::ROLES)).PHP_EOL);
    exit(2);
}

if ($query === null || in_array($query, ['-h', '--help'], true)) {
    echo "Usage: php tools/workflow-map.php <route, URL or handler term | *> [role] [--all]\n";
    echo 'Roles: '.implode(', ', array_keys(User::ROLES)).PHP_EOL;
    exit;
}

// Use the current checkout even when the application has a route cache.
$_ENV['APP_ROUTES_CACHE'] = $_SERVER['APP_ROUTES_CACHE'] = __FILE__.'/routes.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(HttpKernel::class);
$app->make(ConsoleKernel::class)->bootstrap();
$router = $app['router'];
$basePath = str_replace('\\', '/', $app->basePath()).'/';
$normalize = static fn (string $value): string => trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower($value)));
$term = $normalize(preg_split('/[?#]/', $query, 2)[0]);
$isUrl = str_starts_with($query, '/') || preg_match('~^https?://~i', $query);
$request = $isUrl ? Request::create($query) : null;
$limit = in_array('--all', $argv, true) ? PHP_INT_MAX : 20;
$matches = 0;

foreach ($router->getRoutes() as $route) {
    if (! in_array('web', $route->middleware(), true)) {
        continue;
    }

    $uri = '/'.ltrim($route->uri(), '/');
    $name = $route->getName() ?? '';
    $action = $route->getActionName();
    // A URL lookup includes all methods for that path, including writes.
    $matchesQuery = $request !== null
        ? $route->uri() === $request->path() || $route->matches($request, includingMethod: false)
        : $query === '*' || ($term !== '' && str_contains($normalize("$uri $name $action"), $term));

    if (! $matchesQuery) {
        continue;
    }

    $allowedRoles = null;
    $features = [];
    foreach ($router->gatherRouteMiddleware($route) as $middleware) {
        [$class, $parameter] = array_pad(explode(':', $middleware, 2), 2, '');
        if ($class === EnsureRole::class) {
            $roles = explode(',', $parameter);
            $allowedRoles = $allowedRoles === null ? $roles : array_intersect($allowedRoles, $roles);
        }
        if ($class === EnsureComplianceFeature::class) {
            $features[] = $parameter;
        }
    }

    if ($role !== null && $allowedRoles !== null && ! in_array($role, $allowedRoles, true)) {
        continue;
    }

    if (++$matches > $limit) {
        continue;
    }

    $handler = $route->getAction('uses');
    $source = $handler instanceof Closure
        ? new ReflectionFunction($handler)
        : new ReflectionMethod(...Str::parseCallback($handler, '__invoke'));
    $path = str_replace('\\', '/', $source->getFileName() ?: '');
    if (str_starts_with($path, $basePath)) {
        $path = substr($path, strlen($basePath));
    }

    $methods = implode('|', array_diff($route->methods(), ['HEAD'])) ?: 'HEAD';
    $scope = $allowedRoles === null ? 'no route role filter' : implode(',', $allowedRoles);
    $gates = $features === [] ? '' : ' feature='.implode(',', $features);
    $method = $source instanceof ReflectionMethod ? " {$source->name}()" : '';
    echo "$methods $uri $name [$scope$gates] $path:{$source->getStartLine()}$method\n";
}

if ($matches === 0) {
    echo "No matching application routes. Try a route name or workflow term, or search the visible label with rg.\n";
} elseif ($matches > $limit) {
    echo "Showing $limit of $matches routes. Narrow the term or add --all.\n";
}
