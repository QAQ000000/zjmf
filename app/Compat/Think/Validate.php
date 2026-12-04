<?php

namespace think;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator as LaravelValidator;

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

    public function check(mixed $data, mixed $rules = [], string $scene = ''): bool
    {
        if (!is_array($data)) {
            $this->error = 'Data format error';
            return false;
        }
        if ($scene !== '' && $scene !== $this->currentScene) {
            $validator = clone $this;
            $valid = $validator->scene($scene)->check($data, $rules);
            $this->error = $validator->getError();
            return $valid;
        }

        $this->error = '';
        $rulesToUse = [];
        foreach ($rules ?: $this->rule as $field => $tpRule) {
            $rulesToUse[explode('|', (string) $field, 2)[0]] = $tpRule;
        }
        foreach ($this->appendRule as $field => $_) {
            $rulesToUse[$field] ??= [];
        }

        $selected = $this->only;
        if ($selected === [] && isset($this->scene[$this->currentScene])
            && !method_exists($this, 'scene' . Str::studly($this->currentScene))) {
            $namedScene = $this->scene[$this->currentScene];
            $selected = is_string($namedScene) ? explode(',', $namedScene) : $namedScene;
        }
        if ($selected !== []) {
            $rulesToUse = array_intersect_key($rulesToUse, array_flip($selected));
        }

        $laravelRules = [];
        foreach ($rulesToUse as $fieldName => $tpRule) {
            $removed = $this->removeRule[$fieldName] ?? [];
            if ($removed === true) {
                continue;
            }
            $tokens = is_array($tpRule) ? $tpRule : explode('|', $tpRule);
            if ($removed !== []) {
                $tokens = array_filter($tokens, fn ($token) => !in_array($token, $removed, true)
                    && !in_array(explode(':', $token, 2)[0], $removed, true));
            }
            $tokens = array_merge($tokens, $this->appendRule[$fieldName] ?? []);
            $laravelRules[$fieldName] = $this->convertRule($tokens);
        }

        $messages = [];
        foreach ($this->message as $k => $msg) {
            // Map ThinkPHP rule names to Laravel rule names in message keys
            $mappedKey = preg_replace(
                ['/\.require$/', '/\.number$/', '/\.between$/', '/\.chsDash$/', '/\.alphaDash$/', '/\.alphaNum$/',
                    '/\.fileExt$/', '/\.fileMime$/', '/\.fileSize$/', '/\.confirm$/'],
                ['.required', '.regex', '.numeric_between', '.chs_dash', '.alpha_dash', '.alpha_num',
                    '.extensions', '.mimetypes', '.file_size', '.confirmed'],
                (string) $k,
            );
            $messages[$mappedKey] = $this->resolveMessage($msg);
        }

        $validator = Validator::make($data, $laravelRules, $messages);
        $validator->addExtensions([
            'mobile' => static fn ($attribute, $value) => self::isMobile($value),
            'chs_dash' => static fn ($attribute, $value) => is_scalar($value)
                && preg_match('/\A[\x{4e00}-\x{9fa5}A-Za-z0-9_-]+\z/u', (string) $value) === 1,
            'float' => static fn ($attribute, $value) => filter_var($value, FILTER_VALIDATE_FLOAT) !== false,
            'egt' => static fn ($attribute, $value, $parameters, $instance) => self::numericLimit($value, $parameters, $instance, true),
            'elt' => static fn ($attribute, $value, $parameters, $instance) => self::numericLimit($value, $parameters, $instance, false),
            'numeric_between' => static fn ($attribute, $value, $parameters) => count($parameters) === 2
                && is_numeric($value) && is_numeric($parameters[0]) && is_numeric($parameters[1])
                && $value >= $parameters[0] && $value <= $parameters[1],
            'file_size' => static fn ($attribute, $value, $parameters) => $value instanceof UploadedFile
                && $value->isValid() && ctype_digit($parameters[0] ?? '')
                && $value->getSize() <= (int) $parameters[0],
        ]);
        $validator->setFallbackMessages($validator->fallbackMessages + [
            'mobile' => __('validation.regex'),
            'chs_dash' => __('validation.regex'),
            'float' => __('validation.numeric'),
            'egt' => __('validation.gte.numeric'),
            'elt' => __('validation.lte.numeric'),
            'numeric_between' => __('validation.between.numeric'),
            'file_size' => '上传文件大小不符',
        ]);
        $replaceLimit = static fn ($message, $attribute, $rule, $parameters) => str_replace(':value', $parameters[0] ?? '', $message);
        $validator->addReplacers([
            'egt' => $replaceLimit,
            'elt' => $replaceLimit,
            'numeric_between' => static fn ($message, $attribute, $rule, $parameters) => str_replace(
                [':min', ':max'], [$parameters[0] ?? '', $parameters[1] ?? ''], $message,
            ),
        ]);
        if ($validator->fails()) {
            $this->error = $validator->errors()->first();
            return false;
        }
        return true;
    }

    private static function numericLimit(mixed $value, array $parameters, LaravelValidator $validator, bool $minimum): bool
    {
        $operand = $parameters[0] ?? '';
        $limit = is_numeric($operand) ? $operand : (data_get($validator->getData(), $operand) ?? 0);

        return is_numeric($value) && is_numeric($limit)
            && ($minimum ? $value >= $limit : $value <= $limit);
    }

    private function resolveMessage(mixed $message): mixed
    {
        if (is_string($message) && preg_match('/^\{%([A-Za-z0-9_]+)\}$/', $message, $matches)) {
            return function_exists('lang') ? lang($matches[1]) : $matches[1];
        }

        return $message;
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
        $hasCustomRule = false;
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
            } elseif ($part === 'mobile') {
                $out[] = 'mobile';
            } elseif ($part === 'chsDash') {
                $out[] = 'chs_dash';
            } elseif ($part === 'alpha' || $part === 'alphaDash' || $part === 'alphaNum') {
                $out[] = Str::snake($part) . ':ascii';
            } elseif ($part === 'url') {
                $out[] = 'url';
            } elseif ($part === 'array' || $part === 'string' || $part === 'image') {
                $out[] = $part;
            } elseif (str_starts_with($part, 'fileExt:')) {
                $out[] = 'extensions:' . strtolower(substr($part, 8));
            } elseif (str_starts_with($part, 'fileMime:')) {
                $out[] = 'mimetypes:' . strtolower(substr($part, 9));
            } elseif (str_starts_with($part, 'fileSize:')) {
                $out[] = 'file_size:' . substr($part, 9);
            } elseif ($part === 'float' || str_starts_with($part, 'egt:') || str_starts_with($part, 'elt:')) {
                // Keep ThinkPHP's length rules independent of numeric comparisons.
                $out[] = $part;
            } elseif (str_starts_with($part, 'between:')) {
                $out[] = 'numeric_' . $part;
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
            } elseif (str_starts_with($part, 'confirm:')) {
                $out[] = 'confirmed:' . substr($part, 8);
            } elseif (str_starts_with($part, 'unique:')) {
                // The presence verifier uses the active connection's table prefix.
                $out[] = $part;
            } elseif (($custom = $this->customRule($part)) !== null) {
                $hasCustomRule = true;
                $out[] = $custom;
            }
        }
        if (!$hasRequired && !empty($out)) {
            array_unshift($out, 'nullable');
        }
        if ($hasCustomRule) {
            // Legacy callbacks rely on the field passing earlier type and presence rules.
            array_unshift($out, 'bail');
        }
        return $out;
    }

    private function customRule(string $token): ?\Closure
    {
        [$method, $parameter] = array_pad(explode(':', $token, 2), 2, '');
        if (method_exists(self::class, $method) || str_starts_with(strtolower($method), 'scene')
            || !method_exists($this, $method) || !is_callable([$this, $method])) {
            return null;
        }

        return function (string $attribute, mixed $value, \Closure $fail, LaravelValidator $validator) use ($method, $parameter): void {
            $result = $this->{$method}($value, $parameter, $validator->getData(), $attribute);
            if ($result === true) {
                return;
            }

            $message = is_string($result)
                ? $result
                : ($this->message["{$attribute}.{$method}"] ?? $this->message[$attribute] ?? __('validation.regex'));
            $fail($this->resolveMessage($message));
        };
    }
}
