<?php

namespace App\Services\Security;

use app\admin\model\AdminUserModel;
use App\Services\Bots\BotAccountNotifications;
use App\Support\ThinkDbBridge;

final class AdminLoginCompletion
{
    public function complete(array $result, ?string $name = null): array
    {
        $ip = (string) request()->ip();
        $data = ['status' => 200, 'msg' => lang('LOGIN_SUCCESS'), 'data' => []];
        session(['ADMIN_ID' => $result['id']]);
        session(['name' => $result['user_login']]);
        session(['admin_login_info' => md5($ip)]);
        admin_log();
        $result['last_login_ip'] = $ip;
        $result['last_login_time'] = time();
        $token = cmf_generate_user_token($result['id'], 'web');
        if (! empty($token)) {
            session(['token' => $token]);
        }
        ThinkDbBridge::name('user')->where('id', $result['id'])->where('user_status', 1)->update([
            'last_login_ip' => $result['last_login_ip'], 'last_login_time' => $result['last_login_time'],
        ]);
        think_cookie('admin_username', $name ?? $result['user_login']);
        think_cookie('SameSite', 'Lax');
        session()->forget('__LOGIN_BY_CMF_ADMIN_PW__');
        $data['status'] = 200;
        $data['msg'] = lang('LOGIN_SUCCESS');
        $adminUserModel = new AdminUserModel;
        $data['data']['user']['id'] = (int) $result['id'];
        $data['data']['user']['user_login'] = $result['user_login'];
        $data['data']['user']['user_nickname'] = $result['user_nickname'];
        $data['data']['rule'] = $adminUserModel->get_rule($result['id']);
        $data['data']['user_tastes'] = ThinkDbBridge::name('user_tastes')->field(['id', 'uid'], true)->where('uid', $result['id'])->find();
        $arr_admin = ['relid' => cmf_get_current_admin_id(), 'name' => '【管理员】登录提醒', 'type' => 'admin', 'sync' => true, 'admin' => true, 'adminid' => cmf_get_current_admin_id(), 'ip' => get_client_ip6()];
        $curl_multi_data[0] = ['url' => 'async', 'data' => $arr_admin];
        app(BotAccountNotifications::class)->loggedIn('admin', (int) $result['id'], $ip, $result['last_login_time']);
        asyncCurlMulti($curl_multi_data);
        session_write_close();
        if (in_array($result['language'], ['zh-cn', 'zh-hk', 'en-us'])) {
            ThinkDbBridge::name('user')->where('id', $result['id'])->update(['language' => 'CN']);
        }
        $domain = config('database.admin_application') ?? 'admin';
        $opendir = CMF_ROOT."/public/{$domain}/lang/";
        $country_img_dir = configuration('domain').'/upload/common/country/';
        $display_config = [];
        if (is_dir($opendir)) {
            $handler = opendir($opendir);
            while (($filename = readdir($handler)) !== false) {
                if ($filename == '.' || $filename == '..') {
                } else {
                    if (file_exists($opendir.$filename)) {
                        $str = file_get_contents($opendir.$filename);
                        preg_match('/display_name(.+?),/', $str, $display_name_ing);
                        preg_match('/display_flag(.+?),/', $str, $display_flag_ing);
                        $display_name = preg_replace("/:|'|,|\"/", '', $display_name_ing[1]);
                        $display_flag = preg_replace("/:|'|,|\"/", '', $display_flag_ing[1]);
                        $file_name = str_replace(strrchr($filename, '.'), '', $filename);
                        $display_config_now['display_name'] = trim($display_name);
                        $display_config_now['display_flag'] = trim($display_flag);
                        $display_config_now['file_name'] = trim($file_name);
                        $display_config_now['country_imgUrl'] = $country_img_dir.$display_config_now['display_flag'].'.png';
                        $display_config[] = $display_config_now;
                    }
                }
            }
        }
        $data['data']['display_lang_config'] = $display_config;

        return $data;
    }
}
