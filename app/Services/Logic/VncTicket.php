<?php

namespace App\Services\Logic;

use App\Support\AdminClientScope;
use App\Support\AdminRequestRecord;
use App\Support\ContactPermissions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class VncTicket
{
    public const HEADERS = [
        'Cache-Control' => 'private, no-store',
        'Referrer-Policy' => 'no-referrer',
        'X-Robots-Tag' => 'noindex, nofollow',
    ];

    public static function issue(array $host, bool $admin, string $socket, string $password, bool $resource = false): ?string
    {
        $actor = self::actor($admin);
        if ($actor['id'] <= 0 || ($resource && ! $admin) || empty($host['id'])) {
            return null;
        }
        if (! $admin && ($actor['id'] !== (int) $host['uid'] || $host['domainstatus'] !== 'Active')) {
            return null;
        }
        $binding = $resource ? ['id' => (int) $host['id']] : self::binding($host);
        $ticket = self::store('open', compact('actor', 'resource', 'binding', 'socket', 'password'), 120);
        if (! $ticket) {
            return null;
        }
        $path = ($admin ? '/'.trim(config('zjmf.admin_prefix'), '/') : '')
            .($resource ? '/upper/dcim_client/vnc' : '/dcim/novnc');

        return request()->getSchemeAndHttpHost().$path.'?tmp_token='.$ticket;
    }

    public static function page(bool $admin, bool $resource = false): Response
    {
        $paste = request()->isMethod('POST');
        $token = $paste ? request()->post('ticket') : request()->query('tmp_token');
        $entry = self::take($token, $admin, $resource, $paste);
        if (! $entry) {
            $message = '控制台授权已失效，请返回产品页重新打开。';

            return $paste ? response()->json(['msg' => $message], 403, self::HEADERS)
                : response($message, 403, self::HEADERS);
        }
        $host = $entry['host'];
        if ($paste) {
            $secret = cmf_decrypt((string) $host['password']);

            return response()->json(['password' => $secret, 'ticket' => self::pasteTicket($entry)], 200, self::HEADERS);
        }
        $pasteTicket = null;
        if (! $resource && ! empty($host['password']) && in_array($host['type'], ['dcim', 'dcimcloud'], true)
            && ($admin || ContactPermissions::allows(request(), 'products'))) {
            $pasteTicket = self::pasteTicket($entry);
        }

        return response()->view('home.dcim.novnc', [
            'url' => $entry['socket'], 'password' => $entry['password'], 'pasteTicket' => $pasteTicket,
        ], 200, self::HEADERS);
    }

    private static function pasteTicket(array $entry): ?string
    {
        // Rotate on each click, without extending the original paste window.
        $expires = $entry['expires'] ?? now()->timestamp + 300;
        $ttl = $expires - now()->timestamp;

        return $ttl <= 0 ? null : self::store('paste', [
            'actor' => $entry['actor'], 'binding' => $entry['binding'], 'resource' => false, 'expires' => $expires,
        ], $ttl);
    }

    private static function actor(bool $admin): array
    {
        $attributes = request()->attributes;

        return [
            'admin' => $admin, 'id' => (int) $attributes->get($admin ? 'admin_id' : 'uid'),
            'contact' => $admin ? 0 : (int) $attributes->get('contactid'),
        ];
    }

    private static function binding(array $host): array
    {
        return [
            'id' => (int) $host['id'], 'uid' => (int) $host['uid'], 'product' => (int) $host['productid'],
            'upstream' => HostUpstreamBinding::identity($host),
        ];
    }

    private static function store(string $purpose, array $data, int $ttl): ?string
    {
        $token = bin2hex(random_bytes(32));
        $key = 'vnc:'.$purpose.':'.hash('sha256', $token);

        return Cache::put($key, Crypt::encryptString(json_encode($data, JSON_THROW_ON_ERROR)), $ttl) ? $token : null;
    }

    private static function take(mixed $token, bool $admin, bool $resource, bool $paste): ?array
    {
        if (! is_string($token) || ! preg_match('/^[a-f0-9]{64}$/D', $token)) {
            return null;
        }
        $key = 'vnc:'.($paste ? 'paste' : 'open').':'.hash('sha256', $token);
        $actor = self::actor($admin);
        if ($actor['id'] <= 0) {
            return null;
        }
        $result = Cache::lock($key.':lock', 10)->get(function () use ($key, $actor, $admin, $resource, $paste) {
            $encrypted = Cache::get($key);
            if (! is_string($encrypted)) {
                return null;
            }
            $data = json_decode(Crypt::decryptString($encrypted), true, flags: JSON_THROW_ON_ERROR);
            if ($data['actor'] !== $actor || $data['resource'] !== $resource) {
                return null;
            }
            $id = $data['binding']['id'];
            if ($resource) {
                if (! DB::table('upper_reaches_res')->where('id', $id)->exists()) {
                    return null;
                }
                $host = [];
            } else {
                $host = $admin ? HostUpstreamBinding::forHost($id) : ClientHostDetails::operationHost(request(), $id, 'manageproducts');
                if (! $host || self::binding($host) !== $data['binding'] || (! $admin && $host['domainstatus'] !== 'Active')) {
                    return null;
                }
                if ($admin) {
                    $user = AdminRequestRecord::read($actor['id']);
                    if (! $user || ! AdminClientScope::allowsLegacyDetail($user, $host['uid'])) {
                        return null;
                    }
                } elseif ($paste && ! ContactPermissions::allows(request(), 'products')) {
                    return null;
                }
            }

            // Check identity before consuming. A concurrent reader must also win the deletion.
            return Cache::forget($key) ? $data + compact('host') : null;
        });

        return is_array($result) ? $result : null;
    }
}
