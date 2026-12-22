<?php

namespace think;

use Illuminate\Http\Request as LaravelRequest;

/**
 * ThinkPHP 5.1 Request compatibility shim delegating to Laravel's current Request.
 *
 * @property mixed $uid Trusted identity from the authentication middleware.
 * @property mixed $host_id
 * @property mixed $source
 * @property mixed $nat
 * @property mixed $tplcloud
 */
#[\AllowDynamicProperties]
class Request
{
    protected LaravelRequest $laravelRequest;

    private bool $usesCurrentRequest = true;

    public function __construct(?LaravelRequest $request = null)
    {
        $this->laravelRequest = $request ?? request();
    }

    protected function req(): LaravelRequest
    {
        return $this->usesCurrentRequest && app()->bound('request') ? request() : $this->laravelRequest;
    }

    /** Keep workflow input local while retaining the trusted request attributes. */
    public function withInput(array $input): self
    {
        $wrapper = clone $this;
        $wrapper->usesCurrentRequest = false;
        $wrapper->laravelRequest = $this->req()->duplicate();
        if ($wrapper->laravelRequest->isJson()) {
            $wrapper->laravelRequest->setJson(clone $wrapper->laravelRequest->json());
        }
        if ($wrapper->laravelRequest->isMethod('GET') || $wrapper->laravelRequest->isMethod('HEAD')) {
            $wrapper->laravelRequest->query->add($input);
        }
        $wrapper->laravelRequest->merge($input);

        return $wrapper;
    }

    public function laravelRequest(): LaravelRequest
    {
        return $this->req();
    }

    protected function extractKeyAndCast(string $name): array
    {
        if (str_contains($name, '/')) {
            [$key, $type] = explode('/', $name, 2);
            return [$key, strtolower($type)];
        }
        return [$name, null];
    }

    protected function castValue(mixed $val, ?string $type, mixed $default = null): mixed
    {
        if ($type === null || $val === $default) {
            return $val;
        }
        return match ($type) {
            'a' => (array) $val,
            'd' => (int) $val,
            'f' => (float) $val,
            'b' => (bool) $val,
            's' => (string) $val,
            default => $val,
        };
    }

    protected function filterInput(mixed $value, ?string $type, mixed $default, string|array|null $filter): mixed
    {
        if ($value === null) {
            return $default;
        }
        return $this->castValue($this->applyFilter($value, $filter), $type, $default);
    }

    public function param(string|array $name = '', mixed $default = null, string|array|null $filter = null): mixed
    {
        $req = $this->req();
        if ($name === '' || $name === []) {
            $data = array_merge($req->route()?->parameters() ?? [], $req->all());
            return $this->applyFilter($data, $filter);
        }
        if (is_array($name)) {
            $out = [];
            foreach ($name as $key) {
                [$k, $type] = $this->extractKeyAndCast((string) $key);
                $val = $req->input($k, $req->route($k) ?? $default);
                $out[$k] = $this->castValue($val, $type, $default);
            }
            return $this->applyFilter($out, $filter);
        }
        [$k, $type] = $this->extractKeyAndCast($name);
        $val = $req->input($k, $req->route($k) ?? $default);
        return $this->filterInput($val, $type, $default, $filter);
    }

    public function get(string|array $name = '', mixed $default = null, string|array|null $filter = null): mixed
    {
        $req = $this->req();
        if ($name === '') {
            return $this->applyFilter($req->query(), $filter);
        }
        if (is_array($name)) {
            $out = [];
            foreach ($name as $key) {
                [$k, $type] = $this->extractKeyAndCast((string) $key);
                $out[$k] = $this->castValue($req->query($k, $default), $type, $default);
            }
            return $this->applyFilter($out, $filter);
        }
        [$k, $type] = $this->extractKeyAndCast($name);
        return $this->filterInput($req->query($k, $default), $type, $default, $filter);
    }

    public function post(string|array $name = '', mixed $default = null, string|array|null $filter = null): mixed
    {
        $req = $this->req();
        $body = $req->request->all();
        if ($body === [] && $req->isJson()) {
            $body = $req->json()->all();
        }
        if ($name === '') {
            return $this->applyFilter($body, $filter);
        }
        if (is_array($name)) {
            $out = [];
            foreach ($name as $key) {
                [$k, $type] = $this->extractKeyAndCast((string) $key);
                $out[$k] = $this->castValue($body[$k] ?? $default, $type, $default);
            }
            return $this->applyFilter($out, $filter);
        }
        [$k, $type] = $this->extractKeyAndCast($name);
        return $this->filterInput($body[$k] ?? $default, $type, $default, $filter);
    }

    public function has(string $name, string $type = 'param', bool $checkEmpty = false): bool
    {
        $req = $this->req();
        $data = match ($type) {
            'param', 'request', 'put', 'patch', 'delete' => $this->param(),
            'get' => $this->get(),
            'post' => $this->post(),
            'file' => $req->allFiles(),
            'cookie' => $req->cookies->all(),
            'session' => session()->all(),
            'header' => $req->headers->all(),
            'route' => $req->route()?->parameters() ?? [],
            default => [],
        };
        $value = data_get($data, $name);
        return $value !== null && (!$checkEmpty || $value !== '');
    }

    public function only(string|array $name, string $type = 'param'): array
    {
        $param = $this->{$type}();
        $fields = is_string($name) ? explode(',', $name) : $name;
        $items = [];
        foreach ($fields as $key => $value) {
            if (is_int($key)) {
                $default = null;
                $key = $value;
            } else {
                $default = $value;
            }
            if (isset($param[$key])) {
                $items[$key] = $param[$key];
            } elseif (isset($default)) {
                $items[$key] = $default;
            }
        }
        return $items;
    }

    public function put(string $name = '', mixed $default = null): mixed
    {
        return $this->param($name, $default);
    }

    public function delete(string $name = '', mixed $default = null): mixed
    {
        return $this->param($name, $default);
    }

    public function header(?string $name = null, mixed $default = null): mixed
    {
        return $this->req()->header($name, $default);
    }

    public function file(?string $name = null): mixed
    {
        return $this->req()->file($name);
    }

    public function isPost(): bool
    {
        return $this->req()->isMethod('POST');
    }

    public function isGet(): bool
    {
        return $this->req()->isMethod('GET');
    }

    public function isPut(): bool
    {
        return $this->req()->isMethod('PUT');
    }

    public function isDelete(): bool
    {
        return $this->req()->isMethod('DELETE');
    }

    public function isAjax(): bool
    {
        return $this->req()->ajax();
    }

    public function isMobile(): bool
    {
        $ua = (string) $this->req()->userAgent();
        return (bool) preg_match('/Mobile|Android|iPhone|iPad/i', $ua);
    }

    public function method(bool $origin = false): string
    {
        return $this->req()->method();
    }

    public function ip(int $type = 0, bool $adv = true): string
    {
        return (string) $this->req()->ip();
    }

    public function time(bool $float = false): int|float
    {
        return $float ? microtime(true) : ($_SERVER['REQUEST_TIME'] ?? time());
    }

    public function remotePort(): int
    {
        return (int) ($this->req()->server('REMOTE_PORT') ?? 0);
    }

    public function domain(bool $port = false): string
    {
        return $port ? $this->req()->getSchemeAndHttpHost() : $this->req()->getScheme() . '://' . $this->req()->getHost();
    }

    public function host(bool $strict = false): string
    {
        return $strict ? $this->req()->getHost() : $this->req()->getHttpHost();
    }

    public function url(bool $complete = false): string
    {
        return $complete ? $this->req()->fullUrl() : $this->req()->getRequestUri();
    }

    public function baseUrl(bool $domain = false): string
    {
        return $domain ? $this->req()->url() : $this->req()->getPathInfo();
    }

    public function pathinfo(): string
    {
        return ltrim($this->req()->path(), '/');
    }

    public function module(): string
    {
        $path = trim($this->req()->path(), '/');
        $adminPrefix = trim((string) config('zjmf.admin_prefix', 'admin'), '/');
        if ($path === $adminPrefix || str_starts_with($path, $adminPrefix . '/')) {
            return 'admin';
        }
        if (str_starts_with($path, 'openapi')) {
            return 'openapi';
        }
        if (str_starts_with($path, 'api')) {
            return 'api';
        }
        return 'home';
    }

    public function controller(): string
    {
        $action = $this->req()->route()?->getActionName() ?? '';
        if (str_contains($action, '@')) {
            $class = explode('@', $action)[0];
            $short = class_basename($class);
            return str_replace('Controller', '', $short);
        }
        return 'Index';
    }

    public function action(): string
    {
        $action = $this->req()->route()?->getActionName() ?? '';
        return str_contains($action, '@') ? explode('@', $action)[1] : 'index';
    }

    public function __get(string $name): mixed
    {
        $req = $this->req();
        $trustedKeys = ['uid', 'contactid', 'uname', 'is_api', 'admin_id'];
        if (in_array($name, $trustedKeys, true)) {
            if ($req->attributes->has($name)) {
                return $req->attributes->get($name);
            }
            return property_exists($req, $name) ? $req->{$name} : null;
        }
        if ($req->attributes->has($name)) {
            return $req->attributes->get($name);
        }
        if (property_exists($req, $name)) {
            return $req->{$name};
        }
        return $this->param($name);
    }

    public function __set(string $name, mixed $value): void
    {
        $req = $this->req();
        if (in_array($name, ['uid', 'contactid', 'uname', 'is_api', 'admin_id'], true)) {
            $req->attributes->set($name, $value);
            return;
        }
        // Legacy controllers share parameters through independently wrapped requests.
        $req->merge([$name => $value]);
    }

    public function __isset(string $name): bool
    {
        return $this->__get($name) !== null;
    }

    public function __call(string $method, array $args): mixed
    {
        return $this->req()->{$method}(...$args);
    }

    protected function applyFilter(mixed $data, string|array|null $filter): mixed
    {
        if ($filter === null || $filter === '') {
            return $data;
        }
        $filters = is_array($filter) ? $filter : explode(',', $filter);
        if (is_array($data)) {
            return array_map(fn ($v) => $this->applyFilter($v, $filters), $data);
        }
        foreach ($filters as $fn) {
            if (is_string($fn) && function_exists($fn)) {
                $data = $fn($data);
            }
        }
        return $data;
    }
}
