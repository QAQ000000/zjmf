<?php

namespace App\Http\Controllers\Home;

use App\Http\Controllers\Controller;
use Illuminate\Routing\Router;
use Illuminate\Support\Str;
use ReflectionClass;

class GatewayController extends Controller
{
    public function index(string $_plugin, string $_controller, string $_action): mixed
    {
        foreach ([$_plugin, $_controller, $_action] as $segment) {
            abort_unless(preg_match('/^[A-Za-z][A-Za-z0-9_]*$/D', $segment), 404);
        }

        $class = 'gateways\\'.$_plugin.'\\controller\\'.Str::studly($_controller).'Controller';
        abort_unless(class_exists($class), 404);

        $reflection = new ReflectionClass($class);
        abort_unless($reflection->isInstantiable() && $reflection->hasMethod($_action), 404);
        $method = $reflection->getMethod($_action);
        // Only actions declared by the plugin controller are gateway endpoints.
        abort_unless(
            $method->isPublic() && !$method->isStatic()
            && !$method->isConstructor() && !$method->isDestructor()
            && $method->getDeclaringClass()->getName() === $reflection->getName(),
            404,
        );

        // Legacy callbacks may echo their acknowledgement instead of returning it.
        // Keep signed query/body data untouched; the dispatch target comes only from the route.
        $bufferLevel = ob_get_level();
        ob_start();
        try {
            $result = app()->call([app()->make($class), $method->getName()]);
            while (ob_get_level() > $bufferLevel + 1) {
                ob_end_flush();
            }
            $output = ob_get_clean();
        } finally {
            // Never leak a success acknowledgement when the plugin throws afterwards.
            while (ob_get_level() > $bufferLevel) {
                ob_end_clean();
            }
        }

        if ($output !== '') {
            $response = Router::toResponse(request(), $result);
            $response->setContent($output.$response->getContent());
            return $response;
        }

        return $result;
    }
}
