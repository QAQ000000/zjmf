<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Home\TicketController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class TicketActionsController
{
    public function close(Request $request, int $id): mixed
    {
        if (! $this->ownedTicket($request, $id)) {
            return response()->json(['status' => 406, 'msg' => 'ID错误']);
        }

        return app()->call([app(TicketController::class), 'closeTicket']);
    }

    public function evaluate(Request $request, int $id): mixed
    {
        if (! $this->ownedTicket($request, $id)) {
            return response()->json(['status' => 406, 'msg' => 'ID错误']);
        }

        return app()->call([app(TicketController::class), 'evaluate']);
    }

    private function ownedTicket(Request $request, int $id): bool
    {
        $tid = DB::table('ticket')->where('id', $id)->where('uid', (int) $request->attributes->get('uid'))->value('tid');
        if ($tid === null) {
            return false;
        }
        $request->merge(['tid' => (string) $tid]);
        $request->request->set('tid', (string) $tid);

        return true;
    }
}
