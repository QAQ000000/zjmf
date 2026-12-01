<?php

namespace App\Services\Client;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

final class HostCategoryManager
{
    public function listing(int $uid, int $hostId): array
    {
        $current = null;
        if ($hostId > 0) {
            $current = $this->host($uid, $hostId)->user_cate_id;
        }
        $categories = DB::table('host_category as c')->leftJoin('host as h', function ($join) use ($uid) {
            $join->on('h.user_cate_id', '=', 'c.id')->where('h.uid', $uid);
        })->where('c.uid', $uid)->groupBy('c.id', 'c.name')->orderBy('c.id')
            ->select('c.id', 'c.name')->selectRaw('COUNT('.db_alias('h.id').') AS host_count')->get()
            ->map(static fn ($row) => ['id' => (int) $row->id, 'name' => $row->name, 'host_count' => (int) $row->host_count])->all();

        return ['categories' => $categories, 'current_category' => $current === null ? null : (int) $current];
    }

    public function save(int $uid, int $id, string $name): int
    {
        if ($id > 0) {
            $this->category($uid, $id);
            DB::table('host_category')->where('uid', $uid)->where('id', $id)->update(['name' => $name]);
        } else {
            $id = DB::table('host_category')->insertGetId(['uid' => $uid, 'name' => $name]);
        }
        active_log_final('保存产品分类 #'.$id.' '.$name, $uid, 0, 0, 2);

        return $id;
    }

    public function destroy(int $uid, int $id): void
    {
        DB::transaction(function () use ($uid, $id) {
            if (! DB::table('host_category')->where('uid', $uid)->where('id', $id)->lockForUpdate()->first()) {
                $this->missing('分类不存在');
            }
            DB::table('host')->where('uid', $uid)->where('user_cate_id', $id)->update(['user_cate_id' => 0]);
            DB::table('host_category')->where('uid', $uid)->where('id', $id)->delete();
            active_log_final('删除产品分类 #'.$id, $uid, 0, 0, 2);
        });
    }

    public function transfer(int $uid, int $hostId, int $categoryId): void
    {
        DB::transaction(function () use ($uid, $hostId, $categoryId) {
            $this->host($uid, $hostId);
            if ($categoryId > 0) {
                $this->category($uid, $categoryId);
            }
            DB::table('host')->where('uid', $uid)->where('id', $hostId)->update(['user_cate_id' => $categoryId]);
            active_log_final('修改产品 #'.$hostId.' 分类为 #'.$categoryId, $uid, 2, $hostId, 2);
        });
    }

    private function host(int $uid, int $id): object
    {
        $host = DB::table('host')->where('uid', $uid)->where('id', $id)->first(['id', 'user_cate_id']);
        if (! $host) {
            $this->missing('产品不存在');
        }

        return $host;
    }

    private function category(int $uid, int $id): void
    {
        if (! DB::table('host_category')->where('uid', $uid)->where('id', $id)->exists()) {
            $this->missing('分类不存在');
        }
    }

    private function missing(string $message): never
    {
        throw new HttpResponseException(response()->json(['status' => 404, 'msg' => $message], 404));
    }
}
