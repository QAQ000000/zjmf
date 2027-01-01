<?php

namespace App\Http\Controllers\Home;

use App\Services\Clients\Home\MccertVerification;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class MccertController extends CommonController
{
    public function consent(Request $request, MccertVerification $verification)
    {
        $data = $request->validate([
            'certify_id' => ['required', 'regex:'.MccertVerification::SESSION_ID_PATTERN],
            'type' => ['required', 'in:personal,company'],
            'consent' => ['required', 'accepted'],
        ]);
        $uid = (int) $request->attributes->get('uid', 0);
        $type = $data['type'] === 'personal' ? 1 : 2;

        return response()->json($verification->acceptConsent($uid, $type, $data['certify_id']));
    }

    public function verify(Request $request, MccertVerification $verification)
    {
        @set_time_limit(120);
        try {
            $data = $request->validate([
                'certify_id' => ['required', 'regex:'.MccertVerification::SESSION_ID_PATTERN],
                'type' => ['required', 'in:personal,company'],
                'video' => ['required', 'file', 'mimes:mp4,webm', 'max:8192'],
            ]);
        } catch (ValidationException $error) {
            return response()->json(['status' => 400, 'msg' => '自拍视频格式不正确或文件超过限制']);
        }
        $uid = (int) $request->attributes->get('uid', 0);
        $type = $data['type'] === 'personal' ? 1 : 2;

        return response()->json($verification->verify($uid, $type, $data['certify_id'], $data['video']));
    }
}
