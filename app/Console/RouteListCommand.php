<?php

namespace App\Console;

use Illuminate\Foundation\Console\RouteListCommand as LaravelRouteListCommand;
use Illuminate\Routing\Route;
use Illuminate\Routing\RouteAction;

final class RouteListCommand extends LaravelRouteListCommand
{
    protected function isVendorRoute(Route $route): bool
    {
        if (! RouteAction::containsSerializedClosure($route->getAction())) {
            return parent::isVendorRoute($route);
        }

        // Cached filesystem closures no longer have the vendor source path used by route:list.
        foreach (config('filesystems.disks', []) as $disk => $config) {
            if (($config['driver'] ?? null) !== 'local' || empty($config['serve'])) {
                continue;
            }

            $uri = trim((string) parse_url($config['url'] ?? '/storage', PHP_URL_PATH), '/');
            if ($route->uri() !== ltrim($uri.'/{path}', '/') || ($route->wheres['path'] ?? null) !== '.*') {
                continue;
            }

            if (($route->getName() === 'storage.'.$disk && $route->methods() === ['GET', 'HEAD'])
                || ($route->getName() === 'storage.'.$disk.'.upload' && $route->methods() === ['PUT'])) {
                return true;
            }
        }

        return false;
    }
}
