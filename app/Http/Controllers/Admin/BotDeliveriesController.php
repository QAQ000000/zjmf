<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

final class BotDeliveriesController extends AdminBaseController
{
    public function index(Request $request)
    {
        $data = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'], 'limit' => ['sometimes', 'integer', 'between:1,100'],
            'platform' => ['sometimes', 'string', 'max:32'],
            'status' => ['sometimes', Rule::in(['pending', 'queued', 'sending', 'sent', 'failed', 'skipped'])],
        ]);
        if (!Schema::hasTable('bot_deliveries')) {
            return response()->json(['status' => 200, 'data' => ['list' => [], 'total' => 0]]);
        }
        $query = DB::table('bot_deliveries');
        foreach (['platform', 'status'] as $field) {
            if (!empty($data[$field])) {
                $query->where($field, $data[$field]);
            }
        }
        $total = (clone $query)->count();
        $rows = $query->select('id', 'created_at', 'platform', 'owner_type', 'owner_id', 'category',
            'event_key', 'template_name', 'status', 'attempts', 'last_error', 'sent_at')
            ->orderByDesc('id')->forPage($data['page'] ?? 1, $data['limit'] ?? 20)->get();

        return response()->json(['status' => 200, 'data' => ['list' => $rows, 'total' => $total]]);
    }
}
