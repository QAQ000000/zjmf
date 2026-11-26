<?php

namespace think;

class View
{
    protected array $data = [];
    protected array $config = [];

    public static function init(string|array $engine = [], array $config = []): static
    {
        $instance = new static();
        $instance->config = is_array($engine) ? $engine : array_merge(['type' => $engine], $config);
        return $instance;
    }

    public function config(string|array $name, mixed $value = null): mixed
    {
        if (is_array($name)) {
            $this->config = array_merge($this->config, $name);
            return $this;
        }
        if ($value === null) {
            return $this->config[$name] ?? null;
        }
        $this->config[$name] = $value;
        return $this;
    }

    public function engine(string|array $config = []): static
    {
        $this->config = array_merge($this->config, is_array($config) ? $config : ['type' => $config]);
        return $this;
    }

    public function assign(string|array $name, mixed $value = ''): static
    {
        if (is_array($name)) {
            $this->data = array_merge($this->data, $name);
        } else {
            $this->data[$name] = $value;
        }
        return $this;
    }

    public function fetch(string $template = '', array $vars = [], array $config = []): string
    {
        $merged = array_merge($this->data, $vars);
        if ($template !== '' && view()->exists($template)) {
            return view($template, $merged)->render();
        }
        return '';
    }
}
