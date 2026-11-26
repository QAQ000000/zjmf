<?php

namespace think;

use App\Support\ThinkDbBridge;
use App\Support\ThinkQueryBuilder;
use Illuminate\Database\Eloquent\Model as LaravelModel;
use Illuminate\Support\Str;

/**
 * ThinkPHP 5.1 Model compatibility base class.
 * Delegates TP5 query chains (where/field/find/select) to ThinkQueryBuilder.
 */
class Model extends LaravelModel
{
    public $timestamps = false;
    protected $guarded = ['id'];
    protected array|bool $legacyAllowedFields = false;
    protected array|string $legacyUpdateWhere = [];
    protected ?bool $legacyForceUpdate = null;

    protected static array $tpMethods = [
        'where', 'whereOr', 'whereIn', 'whereNotIn', 'whereLike', 'whereNotLike',
        'whereNull', 'whereNotNull', 'whereRaw', 'whereBetween', 'whereBetweenTime',
        'whereTime', 'alias', 'field', 'join', 'leftJoin', 'rightJoin', 'order',
        'orderRaw', 'orderField', 'group', 'having', 'distinct', 'limit', 'page', 'lock', 'withAttr',
        'find', 'select', 'cursor', 'value', 'column', 'count', 'sum', 'min', 'max', 'avg',
        'insert', 'insertGetId', 'insertAll', 'update', 'delete', 'setInc', 'setDec',
        'paginate',
    ];

    public function getTable()
    {
        if (isset($this->table)) {
            return $this->table;
        }
        $short = class_basename(static::class);
        if (str_ends_with($short, 'Model')) {
            $short = substr($short, 0, -5);
        }
        return Str::snake($short);
    }

    public static function name(string $table): ThinkQueryBuilder
    {
        return ThinkDbBridge::name($table);
    }

    public function db(): ThinkQueryBuilder
    {
        return ThinkDbBridge::name($this->getTable());
    }

    public static function get(mixed $data = null, mixed $with = [], bool $cache = false): ?static
    {
        if ($data === null) {
            return null;
        }
        $instance = new static();
        $query = $instance->db();
        $row = is_array($data) ? $query->where($data)->find() : $query->where($instance->getKeyName(), '=', $data)->find();
        if ($row === null) {
            return null;
        }
        $instance->setRawAttributes($row, true);
        $instance->exists = true;
        return $instance;
    }

    public function data(array|object|string $data, mixed $value = null): static
    {
        if (is_string($data)) {
            $this->setAttribute($data, $value);
            return $this;
        }
        $data = $data instanceof \Illuminate\Contracts\Support\Arrayable
            ? $data->toArray() : (array) $data;
        if ($value === true) {
            $this->setRawAttributes([]);
            $this->forceFill($data);
        } else {
            if (is_array($value)) {
                $data = array_intersect_key($data, array_flip($value));
            }
            $this->setRawAttributes($data);
        }
        return $this;
    }

    public function allowField(array|string|bool $fields): static
    {
        $this->legacyAllowedFields = is_string($fields) ? explode(',', $fields) : $fields;
        return $this;
    }

    public function isUpdate(array|string|bool $update = true, array|string|null $where = null): static
    {
        $this->exists = is_bool($update) ? $update : true;
        $this->legacyForceUpdate = $this->exists;
        if ($update === false) {
            $this->legacyUpdateWhere = [];
        } elseif (!is_bool($update)) {
            $this->legacyUpdateWhere = $update;
        } elseif ($where !== null) {
            $this->legacyUpdateWhere = $where;
        }
        return $this;
    }

    public function startTrans(): void
    {
        $this->getConnection()->beginTransaction();
    }

    public function commit(): void
    {
        $this->getConnection()->commit();
    }

    public function rollback(): void
    {
        $this->getConnection()->rollBack();
    }

    protected function filterLegacyFields(array $data): array
    {
        if ($this->legacyAllowedFields === false) {
            return $data;
        }
        $fields = $this->legacyAllowedFields === true || $this->legacyAllowedFields === []
            ? $this->getConnection()->getSchemaBuilder()->getColumnListing($this->getTable())
            : $this->legacyAllowedFields;
        return array_intersect_key($data, array_flip($fields));
    }

    public function save(array $data = [], array|string $where = [], ?string $sequence = null): bool
    {
        $data = $this->filterLegacyFields($data);
        if ($where === [] && $this->legacyUpdateWhere !== []) {
            $where = $this->legacyUpdateWhere;
        }
        // Eloquent internal call with options array like ['touch' => ...] when attributes were mutated
        if (empty($data) && empty($where)) {
            if ($this->legacyAllowedFields !== false) {
                $this->setRawAttributes($this->filterLegacyFields($this->getAttributes()));
            }
            return parent::save();
        }
        if ($where !== []) {
            $q = $this->db();
            if (is_array($where)) {
                $q->where($where);
            } else {
                $q->whereRaw($where);
            }
            $q->update($data);
            foreach ($data as $key => $value) {
                $this->setAttribute($key, $value);
            }
            return true;
        }
        if ($this->exists && $this->getKey() !== null) {
            $this->db()->where($this->getKeyName(), '=', $this->getKey())->update($data);
            foreach ($data as $k => $v) {
                $this->setAttribute($k, $v);
            }
            return true;
        }
        if ($this->legacyForceUpdate !== false && isset($data[$this->getKeyName()])) {
            $pk = $data[$this->getKeyName()];
            $updateData = $data;
            unset($updateData[$this->getKeyName()]);
            $this->db()->where($this->getKeyName(), '=', $pk)->update($updateData);
            return true;
        }
        $id = $this->db()->insertGetId($data);
        $this->setRawAttributes($data, true);
        $this->setAttribute($this->getKeyName(), $id);
        $this->exists = true;
        return (bool) $id;
    }

    public function __call($method, $parameters)
    {
        if (in_array($method, static::$tpMethods, true)) {
            return $this->db()->{$method}(...$parameters);
        }
        return parent::__call($method, $parameters);
    }

    public static function __callStatic($method, $parameters)
    {
        if (in_array($method, static::$tpMethods, true)) {
            return (new static())->db()->{$method}(...$parameters);
        }
        return parent::__callStatic($method, $parameters);
    }
}
