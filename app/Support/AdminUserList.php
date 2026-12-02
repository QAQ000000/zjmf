<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use think\db\Query;

final class AdminUserList
{
    public static function query(string $search, string $fields): ThinkQueryBuilder
    {
        $users = ThinkDbBridge::name("user")->alias("a")->field($fields)
            ->where(function (Query $query) use ($search) {
                if ($search !== "") {
                    $query->where("a.user_nickname", "like", "%{$search}%")
                        ->whereOr("a.user_login", "like", "%{$search}%");
                }
            });

        $role = DB::table("role as r")->join("role_user as membership", "membership.role_id", "=", "r.id")
            ->whereColumn("membership.user_id", DB::raw("a.id"))
            ->select("r.name")->orderBy("r.id")->limit(1);
        $users->getBuilder()->addSelect(["role" => $role]);

        return $users;
    }
}
