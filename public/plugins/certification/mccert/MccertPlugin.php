<?php

namespace certification\mccert;

use app\admin\lib\Plugin;
use certification\mccert\logic\MccertLogic;

final class MccertPlugin extends Plugin
{
    public $info = [
        'name' => 'Mccert',
        'title' => '人脸识别实名认证',
        'description' => '通过阿里云活体检测及人脸比对完成实名认证',
        'status' => 1,
        'author' => 'XiaoTian',
        'version' => '1.2.0',
        'help_url' => '',
    ];

    public function install()
    {
        return true;
    }

    public function uninstall()
    {
        return true;
    }

    public function personal($certifi)
    {
        return $this->form($certifi, 1);
    }

    public function company($certifi)
    {
        return $this->form($certifi, 2);
    }

    public function collectionInfo(): array
    {
        return [];
    }

    public function getStatus($certifi)
    {
        return (new MccertLogic())->getAuthStatus((string) ($certifi['certify_id'] ?? ''));
    }

    private function form(array $certifi, int $type): string
    {
        $request = request();
        $uid = (int) $request->attributes->get('uid', $request->uid ?? 0);
        $session = (new MccertLogic())->openSession($uid, $type, $certifi);
        if (($session['status'] ?? null) !== 200) {
            $error = htmlspecialchars((string) ($session['msg'] ?? '人脸实名暂不可用'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            // Only an invalid session fails the attempt. A configuration problem is the administrator's
            // to fix and a closed attempt is not ours to touch; both leave the records as they are.
            if (($session['status'] ?? null) === 400) {
                if ($type === 1) {
                    updatePersonalCertifiStatus(['status' => 2, 'auth_fail' => (string) ($session['msg'] ?? '人脸实名暂不可用')]);
                } else {
                    updateCompanyCertifiStatus(['status' => 2, 'auth_fail' => (string) ($session['msg'] ?? '人脸实名暂不可用')]);
                }
            }

            return '<p role="alert">'.$error.'</p>';
        }

        return view('plugins.certification.mccert.form', [
            'certifyId' => $session['certify_id'], 'type' => $type === 1 ? 'personal' : 'company',
        ])->render();
    }
}
