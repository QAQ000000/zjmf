<?php

namespace App\Services\Client;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

/** The existing OAuth SDKs remain an isolated provider boundary. */
class OAuthProviders
{
    public function listing(int $uid = 0): array
    {
        $linked = $uid > 0 ? DB::table('clients_oauth')->where('uid', $uid)->get(['type', 'oauth'])->keyBy('type') : collect();
        $result = [];
        foreach (DB::table('plugin')->where('module', 'oauth')->where('status', 1)->orderBy('order')->get(['name', 'title', 'config']) as $row) {
            if (! $this->validName($row->name) || ! is_array(json_decode((string) $row->config, true))) {
                continue;
            }
            $profile = isset($linked[$row->name]) ? json_decode((string) $linked[$row->name]->oauth, true) : [];
            $result[] = ['name' => $row->title, 'dirName' => $row->name,
                'available' => class_exists(cmf_get_oauthPlugin_class_shd($row->name, 'oauth')),
                'oauth' => isset($linked[$row->name]) ? 'bind' : 'unbind', 'username' => (string) ($profile['username'] ?? '')];
        }

        return $result;
    }

    public function resolve(string $name): array
    {
        $row = $this->validName($name) ? DB::table('plugin')->where('module', 'oauth')->where('status', 1)->where('name', $name)->first(['config']) : null;
        $config = $row === null ? null : json_decode((string) $row->config, true);
        $class = $this->validName($name) ? cmf_get_oauthPlugin_class_shd($name, 'oauth') : '';
        if (! is_array($config) || ! class_exists($class)) {
            $this->unavailable();
        }
        $driver = app($class);
        if (! is_callable([$driver, 'url']) || ! is_callable([$driver, 'callback'])) {
            $this->unavailable();
        }

        return [$driver, $config];
    }

    private function validName(string $name): bool
    {
        return preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,31}$/D', $name) === 1;
    }

    private function unavailable(): never
    {
        throw new HttpResponseException(response()->json(['status' => 400, 'msg' => '第三方登录模块未启用或不可用']));
    }
}
