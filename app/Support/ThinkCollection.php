<?php

namespace App\Support;

use ArrayAccess;
use ArrayIterator;
use Countable;
use Illuminate\Contracts\Support\Arrayable;
use IteratorAggregate;
use JsonSerializable;
use Traversable;

/**
 * ThinkPHP 5.1 Collection compatibility wrapper.
 * Supports array access, iteration, count(), isEmpty(), toArray(), and chained ->order().
 */
class ThinkCollection implements ArrayAccess, Countable, IteratorAggregate, JsonSerializable, Arrayable
{
    /** @var array<int|string, mixed> */
    protected array $items = [];

    public function __construct(array $items = [])
    {
        $this->items = $items;
    }

    public function isEmpty(): bool
    {
        return empty($this->items);
    }

    public function toArray(): array
    {
        return $this->items;
    }

    public function all(): array
    {
        return $this->items;
    }

    public function count(): int
    {
        return count($this->items);
    }

    public function first(): mixed
    {
        return empty($this->items) ? null : reset($this->items);
    }

    /**
     * Support post-select ->order('id', 'desc') seen in legacy controllers.
     */
    public function order(string $field, string $direction = 'asc'): static
    {
        $dir = strtolower($direction) === 'desc' ? -1 : 1;
        $items = $this->items;
        usort($items, static function ($a, $b) use ($field, $dir) {
            $va = is_array($a) ? ($a[$field] ?? null) : ($a->{$field} ?? null);
            $vb = is_array($b) ? ($b[$field] ?? null) : ($b->{$field} ?? null);
            return ($va <=> $vb) * $dir;
        });
        return new static($items);
    }

    public function offsetExists(mixed $offset): bool
    {
        return isset($this->items[$offset]);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->items[$offset] ?? null;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        if (is_null($offset)) {
            $this->items[] = $value;
        } else {
            $this->items[$offset] = $value;
        }
    }

    public function offsetUnset(mixed $offset): void
    {
        unset($this->items[$offset]);
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->items);
    }

    public function jsonSerialize(): array
    {
        return $this->items;
    }
}
