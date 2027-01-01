<?php

namespace App\Http\Middleware;

use App\Support\ContactPermissions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireContactPermission
{
    public function handle(Request $request, Closure $next, string $permission, string ...$alternatives): Response
    {
        return ContactPermissions::allows($request, $permission, ...$alternatives) ? $next($request) : ContactPermissions::denied();
    }
}
