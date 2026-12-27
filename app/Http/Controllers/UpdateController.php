<?php

namespace App\Http\Controllers;

use App\Services\Deployment\OverlayUpdateBlocked;
use App\Services\Deployment\OverlayUpdateRunner;
use App\Support\AdminAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class UpdateController extends Controller
{
    public function index(Request $request, OverlayUpdateRunner $updates): Response
    {
        $this->superAdmin($request);
        try {
            return $this->page(inspection: $updates->available() ? $updates->inspect() : null);
        } catch (Throwable $error) {
            return $this->failed($error, '更新预检失败');
        }
    }

    public function apply(Request $request, OverlayUpdateRunner $updates): Response
    {
        $adminId = $this->superAdmin($request);
        $confirmed = $request->validate([
            'writers_paused' => ['required', 'accepted'],
            'release' => ['required', 'string', 'max:80'],
        ]);
        $trace = (string) Str::uuid();
        @set_time_limit(0);
        try {
            return $this->page(result: $updates->apply(true, $confirmed['release'], $adminId, $trace));
        } catch (Throwable $error) {
            return $this->failed($error, '更新未完成', $trace);
        }
    }

    private function superAdmin(Request $request): int
    {
        $adminId = (int) $request->attributes->get('admin_id', 0);
        abort_unless(AdminAccess::isSuperAdmin($adminId), 403, '只有超级管理员可以执行系统更新。');

        return $adminId;
    }

    private function failed(Throwable $error, string $message, ?string $trace = null): Response
    {
        $trace ??= (string) Str::uuid();
        Log::error('Source overlay request failed.', ['trace_id' => $trace, 'exception' => $error]);
        $known = $error instanceof OverlayUpdateBlocked;
        $message .= '：'.($known ? $error->getMessage() : '请查看应用日志后再继续。').' 追踪号：'.$trace;

        return $this->page(error: $message, status: $known ? 409 : 500);
    }

    private function page(?array $inspection = null, ?array $result = null, ?string $error = null, int $status = 200): Response
    {
        return response()->view('admin.update.index', compact('inspection', 'result', 'error'), $status, ['Cache-Control' => 'no-store']);
    }
}
