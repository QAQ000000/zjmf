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

    public function save(array $data = [], array|string $where = [], ?string $sequence = null): bool
    {
        // Eloquent internal call with options array like ['touch' => ...] when attributes were mutated
        if (empty($data) && empty($where)) {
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
            return true;
        }
        if ($this->exists && $this->getKey() !== null) {
            $this->db()->where($this->getKeyName(), '=', $this->getKey())->update($data);
            foreach ($data as $k => $v) {
                $this->setAttribute($k, $v);
            }
            return true;
        }
        if (isset($data[$this->getKeyName()])) {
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
