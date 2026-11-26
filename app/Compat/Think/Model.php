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

    public function __call($method, $parameters)
    {
        $tpMethods = [
            'where', 'whereOr', 'whereIn', 'whereNotIn', 'whereLike', 'whereNotLike',
            'whereNull', 'whereNotNull', 'whereRaw', 'whereBetween', 'whereBetweenTime',
            'whereTime', 'alias', 'field', 'join', 'leftJoin', 'rightJoin', 'order',
            'group', 'having', 'distinct', 'limit', 'page', 'lock', 'withAttr',
            'find', 'select', 'value', 'column', 'count', 'sum', 'min', 'max', 'avg',
            'insert', 'insertGetId', 'insertAll', 'update', 'delete', 'setInc', 'setDec',
            'paginate',
        ];
        if (in_array($method, $tpMethods, true)) {
            return $this->db()->{$method}(...$parameters);
        }
        return parent::__call($method, $parameters);
    }
}
