<?php

namespace App\Http\Controllers\Admin;

class WithdrawController extends AdminBaseController
{
    /**
     * The bundled legacy frontend calls this endpoint, but its controller and
     * routes are absent from the supplied ThinkPHP source. Keep it behind admin
     * authentication and report the missing feature without inventing payouts.
     */
    public function withdraw()
    {
        return jsonrule([
            'status' => 501,
            'msg' => '当前版本暂不支持收益提现，无法加载或审核提现记录',
        ]);
    }
}
