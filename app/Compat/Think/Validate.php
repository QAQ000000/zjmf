<?php

namespace think;

use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * ThinkPHP 5.1 Validate compatibility shim backed by Laravel Validator.
 */
class Validate
{
    protected $rule = [];
    protected $message = [];
    protected $scene = [];
    protected $currentScene = null;
    protected array $only = [];
    protected array $removeRule = [];
    protected array $appendRule = [];
    protected $error = '';

    public function __construct(array $rules = [], array $message = [], array $field = [])
    {
        if (!empty($rules)) {
            $this->rule = $rules;
        }
        if (!empty($message)) {
            $this->message = $message;
        }
    }

    public static function make(array $rules = [], array $message = [], array $field = []): static
    {
        return new static($rules, $message, $field);
    }

    public function rule(string|array $name, mixed $rule = ''): static
    {
        if (is_array($name)) {
            $this->rule = array_merge($this->rule, $name);
        } else {
            $this->rule[$name] = $rule;
        }
        return $this;
    }

    public function message(string|array $name, string $message = ''): static
    {
        if (is_array($name)) {
            $this->message = array_merge($this->message, $name);
        } else {
            $this->message[$name] = $message;
        }
        return $this;
    }

    public function scene(string $name): static
    {
        $this->currentScene = $name;
        $this->only = [];
        $this->removeRule = [];
        $this->appendRule = [];
        $method = 'scene' . Str::studly($name);
        if (method_exists($this, $method)) {
            $this->{$method}();
        }
        return $this;
    }

    public function only(array $fields): static
    {
        $this->only = $fields;
        return $this;
    }

    public function remove(string|array $field, mixed $rule = null): static
    {
        if (is_array($field)) {
            foreach ($field as $k => $v) {
                is_int($k) ? $this->remove((string) $v) : $this->remove((string) $k, $v);
            }
            return $this;
        }
        if ($rule === null) {
            $this->removeRule[$field] = true;
        } else {
            $tokens = is_array($rule) ? $rule : explode('|', (string) $rule);
            $existing = $this->removeRule[$field] ?? [];
            if (is_array($existing)) {
                $this->removeRule[$field] = array_merge($existing, $tokens);
            }
        }
        return $this;
    }

    public function append(string|array $field, mixed $rule = null): static
    {
        if (is_array($field)) {
            foreach ($field as $k => $v) {
                $this->append((string) $k, $v);
            }
            return $this;
        }
        $tokens = is_array($rule) ? $rule : explode('|', (string) $rule);
        $this->appendRule[$field] = array_merge($this->appendRule[$field] ?? [], $tokens);
        return $this;
    }

    public function check(array $data, mixed $rules = [], string $scene = ''): bool
    {
        $this->error = '';
        $rulesToUse = !empty($rules) ? $rules : $this->rule;
        $activeScene = $scene !== '' ? $scene : $this->currentScene;
        if ($activeScene !== null) {
            if ($scene !== '' && empty($this->only)) {
                $method = 'scene' . Str::studly($activeScene);
                if (method_exists($this, $method)) {
                    $this->{$method}();
                }
            }
            if (empty($this->only) && isset($this->scene[$activeScene])) {
                $rulesToUse = array_intersect_key($rulesToUse, array_flip($this->scene[$activeScene]));
            }
        }
        if (!empty($this->only)) {
            $rulesToUse = array_intersect_key($rulesToUse, array_flip($this->only));
        }

        $laravelRules = [];
        foreach ($rulesToUse as $field => $tpRule) {
            $fieldName = explode('|', (string) $field)[0];
            if (isset($this->removeRule[$fieldName]) && $this->removeRule[$fieldName] === true) {
                continue;
            }
            if (is_string($tpRule)) {
                $tokens = explode('|', $tpRule);
                if (!empty($this->removeRule[$fieldName]) && is_array($this->removeRule[$fieldName])) {
                    $rm = $this->removeRule[$fieldName];
                    $tokens = array_values(array_filter($tokens, fn ($t) => !in_array($t, $rm, true) && !in_array(explode(':', $t, 2)[0], $rm, true)));
                }
                if (!empty($this->appendRule[$fieldName])) {
                    $tokens = array_merge($tokens, $this->appendRule[$fieldName]);
                }
                $tpRule = implode('|', $tokens);
            }
            $laravelRules[$fieldName] = $this->convertRule($tpRule);
        }

        $messages = [];
        foreach ($this->message as $k => $msg) {
            if (is_string($msg) && preg_match('/^\{%([A-Za-z0-9_]+)\}$/', $msg, $m)) {
                $msg = function_exists('lang') ? lang($m[1]) : $m[1];
            }
            // Map ThinkPHP rule names to Laravel rule names in message keys
            $mappedKey = preg_replace(['/\.require$/', '/\.number$/'], ['.required', '.regex'], (string) $k);
            $messages[$mappedKey] = $msg;
        }

        $validator = Validator::make($data, $laravelRules, $messages);
        if ($validator->fails()) {
            $this->error = $validator->errors()->first();
            return false;
        }
        return true;
    }

    public function getError(): string|array
    {
        return $this->error;
    }

    public static function isEmail(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
    }

    public static function isMobile(mixed $value): bool
    {
        // Match the mobile rule shipped with the original ThinkPHP validator.
        return is_scalar($value) && preg_match('/^1[3-9][0-9]\d{8}$/', (string) $value) === 1;
    }

    public static function isNumber(mixed $value): bool
    {
        return is_numeric($value);
    }

    public static function isUrl(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_URL) !== false;
    }

    protected function convertRule(string|array $tpRule): array|string
    {
        $parts = is_array($tpRule) ? $tpRule : explode('|', $tpRule);
        $out = [];
        $hasRequired = false;
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            if ($part === 'require') {
                $hasRequired = true;
                $out[] = 'required';
                continue;
            }
            if ($part === 'number') {
                // Use regex instead of numeric so min:/max: continue to check string length as in ThinkPHP
                $out[] = 'regex:/^\d+$/';
            } elseif ($part === 'integer') {
                $out[] = 'regex:/^-?\d+$/';
            } elseif ($part === 'email') {
                $out[] = 'email';
            } elseif ($part === 'url') {
                $out[] = 'url';
            } elseif ($part === 'array') {
                $out[] = 'array';
            } elseif (str_starts_with($part, 'length:')) {
                $range = substr($part, 7);
                if (str_contains($range, ',')) {
                    [$min, $max] = explode(',', $range, 2);
                    $out[] = "min:{$min}";
                    $out[] = "max:{$max}";
                } else {
                    $out[] = "size:{$range}";
                }
            } elseif (str_starts_with($part, 'in:')) {
                $out[] = $part;
            } elseif (str_starts_with($part, 'max:') || str_starts_with($part, 'min:')) {
                $out[] = $part;
            }
        }
        if (!$hasRequired && !empty($out)) {
            array_unshift($out, 'nullable');
        }
        return $out;
    }
}
