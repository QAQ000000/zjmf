<?php

namespace App\Services\Logic;

final class DcimConsole
{
    public static function socketBase(string $url): string
    {
        return str_replace(['https://', 'http://'], ['wss://', 'ws://'], $url);
    }

    public static function isSocket(string $url): bool
    {
        return str_starts_with($url, 'wss://') || str_starts_with($url, 'ws://');
    }

    /** Drivers return connection data only to the local dispatcher. */
    public static function connection(string $url, string $password): array
    {
        return ['status' => 200, 'msg' => '', 'data' => ['vnc_url' => $url, 'vnc_pass' => $password]];
    }

    public static function manualConnection(mixed $response): array
    {
        $data = $response['data'] ?? null;
        if (($response['status'] ?? null) !== 'success' || ! is_array($data)
            || ! is_string($data['host'] ?? null) || ! is_string($data['pass'] ?? null)
            || ! is_scalar($data['house'] ?? null) || ! is_scalar($data['token'] ?? null)) {
            return ['status' => 400, 'msg' => 'VNC 启动失败，请稍后重试'];
        }
        $scheme = filter_var($data['ssl'] ?? false, FILTER_VALIDATE_BOOL) ? 'wss://' : 'ws://';
        $socket = $scheme.$data['host'].'/websockify_'.$data['house'].'?token='.rawurlencode((string) $data['token']);

        return self::connection($socket, $data['pass']);
    }

    public static function launch(array $result, array $host, bool $admin, bool $resource = false): array
    {
        $invalid = ['status' => 400, 'msg' => '上游未返回可用的 VNC 连接，请重新打开控制台'];
        if (! HostDriverDispatcher::succeeded($result)) {
            return ['status' => 400, 'msg' => 'VNC 启动失败，请稍后重试'];
        }
        $data = is_array($result['data'] ?? null) ? $result['data'] + $result : $result;
        $url = $data['vnc_url'] ?? '';
        if ($url === '') {
            $url = $data['url'] ?? '';
        }
        if ($url === '') {
            $url = $data['iframe_url'] ?? '';
        }
        $password = $data['vnc_pass'] ?? $data['password'] ?? $data['pass'] ?? '';
        if (! is_string($url) || $url === '' || ! is_string($password)) {
            return $invalid;
        }
        // Older finance servers wrap the Base64 socket inside a complete noVNC page.
        if (! self::isSocket($url) && preg_match('~/dcim/novnc/?$~i', (string) parse_url($url, PHP_URL_PATH))) {
            parse_str(str_replace('+', '%2B', (string) parse_url($url, PHP_URL_QUERY)), $query);
            if (isset($query['url'])) {
                $url = $query['url'];
                $password = $query['password'] ?? $password;
                if (! is_string($url) || ! is_string($password)) {
                    return $invalid;
                }
            }
        }
        if (! str_contains($url, '://')) {
            $url = base64_decode(str_replace(' ', '+', rawurldecode($url)), true) ?: '';
        }
        $parts = parse_url($url);
        if (empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || preg_match('/[\x00-\x20\\\\]/', $url)) {
            return $invalid;
        }
        $external = ! self::isSocket($url);
        if (($external && ! in_array($parts['scheme'] ?? '', ['http', 'https'], true))
            || (! $external && (isset($parts['fragment']) || $password === ''))) {
            return $invalid;
        }
        if (preg_match('/(?:^|[?&#;])(?:password|host_token|vnc_pass|pass|vnc_pwd|pwd)(?:\[|=)/i', rawurldecode($url))) {
            return ['status' => 400, 'msg' => '上游控制台地址包含密码，请联系管理员更新接口'];
        }
        if (request()->isSecure() && ! in_array($parts['scheme'], ['wss', 'https'], true)) {
            return ['status' => 400, 'msg' => '上游控制台未提供安全连接，请联系管理员检查 HTTPS 或 WSS 配置'];
        }
        if (! $admin && request()->attributes->get('is_api') && in_array(request()->input('more'), [1, '1'], true)) {
            return self::connection($url, $password);
        }
        if (! $external) {
            $url = VncTicket::issue($host, $admin, $url, $password, $resource);
            if (! $url) {
                return $invalid;
            }
        }
        $response = ['url' => $url];
        if (($host['type'] ?? '') === 'dcimcloud') {
            $response['zjmfcloud_out_vnc'] = $external;
        }

        return ['status' => 200, 'msg' => 'VNC 控制台已就绪', 'data' => $response];
    }
}
