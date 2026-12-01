<?php

namespace think;

use App\Http\Controllers\Controller as LaravelController;

/**
 * ThinkPHP 5.1 Base Controller shim.
 */
class Controller extends LaravelController
{
    protected ?Request $request = null;
    protected mixed $app = null;
    protected mixed $view = null;
    protected array $viewData = [];
    protected array $beforeActionList = [];
    protected array $middleware = [];

    public function __construct()
    {
        $this->app = app();
        $this->request = new Request();
        $this->initialize();
    }

    protected function initialize()
    {
    }

    protected function assign(string|array $name, mixed $value = '')
    {
        $this->viewData = array_replace($this->viewData, is_array($name) ? $name : [$name => $value]);
        return $this;
    }

    protected function fetch(string $template = '', array $vars = [], array $config = [])
    {
        $name = str_replace('/', '.', ltrim($template, '/'));
        if (!preg_match('/\A[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*\z/', $name) || !view()->exists($name)) {
            return '';
        }

        return view($name, array_replace($this->viewData, $vars))->render();
    }

    protected function redirect(string $url, array|int $params = [], int $code = 302, array $with = []): never
    {
        $status = is_int($params) ? $params : $code;
        throw new \Illuminate\Http\Exceptions\HttpResponseException(redirect($url, $status));
    }

    protected function validate(array $data, string|array $validate, array $message = [], bool $batch = false, ?callable $callback = null)
    {
        if (is_string($validate) && class_exists($validate)) {
            $v = new $validate();
        } elseif (is_array($validate)) {
            $v = Validate::make($validate, $message);
        } else {
            return true;
        }

        if (!$v->check($data)) {
            return $v->getError();
        }
        return true;
    }

    protected function beforeAction(string $method, array $options = [])
    {
    }
}
