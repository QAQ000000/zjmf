<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Home\TicketController as LegacyTicketController;
use App\Services\Client\TicketReadModel;
use App\Services\Client\TicketWriteInput;
use App\Services\Logic\Upload;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

final class TicketController
{
    public function index(Request $request, TicketReadModel $read): mixed
    {
        return response()->json(['status' => 200, 'data' => $read->listing((int) $request->attributes->get('uid'),
            max(1, min($request->integer('page', 1), 1000000)), max(1, min($request->integer('limit', 20), 100)))]);
    }

    public function page(Request $request, TicketReadModel $read): mixed
    {
        return response()->json(['status' => 200, 'data' => $read->page((int) $request->attributes->get('uid'))]);
    }

    public function show(Request $request, int $id, TicketReadModel $read): mixed
    {
        return response()->json(['status' => 200, 'data' => $read->detail((int) $request->attributes->get('uid'), $id)]);
    }

    public function store(Request $request, TicketWriteInput $input): mixed
    {
        $data = $input->create($request);
        $request->replace($data);
        $request->request->replace($data);
        $response = app()->call([app(LegacyTicketController::class), 'createTicket']);
        $result = is_array($response) ? $response : $response->getData(true);
        if (($result['status'] ?? 400) === 200) {
            $uid = (int) $request->attributes->get('uid');
            $input->forget($uid, $data['attachment']);
            $tid = $result['data']['tid'];
            $id = DB::table('ticket')->where('uid', $uid)->where('tid', $tid)->value('id');
            $result['data'] = ['id' => (int) $id, 'tid' => $tid];
        }

        return response()->json($result);
    }

    public function reply(Request $request, int $id, TicketReadModel $read, TicketWriteInput $input): mixed
    {
        $data = $input->reply($request, $read->owned((int) $request->attributes->get('uid'), $id));
        $request->replace($data);
        $request->request->replace($data);
        $response = app()->call([app(LegacyTicketController::class), 'replyTicket']);
        $result = is_array($response) ? $response : $response->getData(true);
        if (($result['status'] ?? 400) === 200) {
            $input->forget((int) $request->attributes->get('uid'), $data['attachment']);
        } elseif (str_starts_with((string) ($result['msg'] ?? ''), '回复失败')) {
            $result['msg'] = '回复失败';
        }

        return response()->json($result);
    }

    public function upload(Request $request, Upload $upload, TicketWriteInput $input): mixed
    {
        $file = $request->file('file');
        if (! $file instanceof UploadedFile) {
            return response()->json(['status' => 406, 'msg' => '请选择附件']);
        }
        if (preg_match('/[,\x00-\x1f\x7f]/', $file->getClientOriginalName())) {
            return response()->json(['status' => 406, 'msg' => '附件名称包含不支持的字符']);
        }
        $result = $upload->uploadHandle($file, true);
        if (($result['status'] ?? 400) !== 200) {
            return response()->json($result);
        }
        $input->receipt((int) $request->attributes->get('uid'), $result['savename']);

        return response()->json(['status' => 200, 'data' => ['savename' => $result['savename'], 'name' => $file->getClientOriginalName()]]);
    }

    public function attachment(Request $request, int $id, string $filename, TicketReadModel $read): mixed
    {
        $uid = (int) $request->attributes->get('uid');
        $ticket = $read->owned($uid, $id);
        $tickets = DB::table('ticket')->where('uid', $uid)->where('merged_ticket_id', $id)->get(['id', 'attachment']);
        $ids = [$id, ...$tickets->pluck('id')->all()];
        $files = [(string) $ticket['attachment'], ...$tickets->pluck('attachment')->all(),
            ...DB::table('ticket_reply')->whereIn('tid', $ids)->pluck('attachment')->all()];
        $allowed = array_merge(...array_map(static fn ($list) => explode(',', (string) $list), $files));
        $root = realpath((string) config('ticket_attachments'));
        $path = $root === false ? false : realpath($root.DIRECTORY_SEPARATOR.$filename);
        if (! in_array($filename, $allowed, true) || $path === false || ! is_file($path)
            || ! str_starts_with($path, $root.DIRECTORY_SEPARATOR)) {
            return response()->json(['status' => 404, 'msg' => '文件不存在'], 404);
        }
        $parts = explode('^', $filename);

        return download($path, end($parts));
    }
}
