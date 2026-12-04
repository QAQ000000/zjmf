<?php

namespace App\Support;

use Closure;
use Exception;

final class ProductGroupPicker
{
    public static function groups(
        string $table,
        string $fields = 'id,gid as pid,name',
        bool $excludeGroup = false,
        mixed $groupId = null,
        ?Closure $condition = null,
    ): array|string {
        try {
            $groups = get_product_group();
            $links = db($table)->field('pid,gid');
            if ($excludeGroup) {
                $links->where('gid', 'neq', $groupId);
            }

            // The Think query builder splits the CSV and binds its leading empty segment.
            $excluded = '';
            foreach ($links->select()->toArray() as $link) {
                $excluded .= ','.$link['pid'];
            }

            foreach ($groups as $key => $group) {
                $query = db('products')->field($fields)->where('gid', $group['id'])->where('id', 'not in', $excluded);
                if ($condition !== null) {
                    $query->where($condition);
                }
                $products = $query->select()->toArray();
                $groups[$key]['pid'] = 0;
                $groups[$key]['children'] = $products;
            }
            return $groups;
        } catch (Exception $e) {
            return '';
        }
    }
}
