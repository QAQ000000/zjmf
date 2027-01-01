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
        $logic = new MccertLogic();
        $session = $logic->startSession($uid, $type, $certifi);
        if (($session['status'] ?? null) !== 200) {
            $error = htmlspecialchars((string) ($session['msg'] ?? '人脸实名暂不可用'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            // A broken session fails the attempt; a configuration problem is the administrator's
            // to fix and must leave the client's pending attempt untouched.
            if (!isset($session['configuration_problem'])) {
                if ($type === 1) {
                    updatePersonalCertifiStatus(['status' => 2, 'auth_fail' => (string) ($session['msg'] ?? '人脸实名暂不可用')]);
                } else {
                    updateCompanyCertifiStatus(['status' => 2, 'auth_fail' => (string) ($session['msg'] ?? '人脸实名暂不可用')]);
                }
            }

            return '<p role="alert">'.$error.'</p>';
        }
        $record = ['status' => 4, 'certify_id' => $session['certify_id'], 'auth_fail' => '', 'notes' => $session['notes']];
        if ($type === 1) {
            updatePersonalCertifiStatus($record);
        } else {
            updateCompanyCertifiStatus($record);
        }

        return view('plugins.certification.mccert.form', [
            'certifyId' => $session['certify_id'], 'type' => $type === 1 ? 'personal' : 'company',
        ])->render();
    }
}
