<?php

namespace App\Services\Http;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class DownstreamBinding
{
    public function __construct(private readonly PublicHttpEndpoint $endpoint) {}

    /** @return array{downstream_url: string, downstream_token: string, downstream_id: int}|null */
    public function fromInput(array $input): ?array
    {
        $url = $input['downstream_url'] ?? '';
        $token = $input['downstream_token'] ?? '';
        $id = $input['downstream_id'] ?? '';
        if ($url === '' && $token === '' && $id === '') {
            return null;
        }
        $id = (is_string($id) || is_int($id))
            ? filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
        if (!is_string($url) || !is_string($token) || strlen($token) !== 32 || $id === false) {
            throw new InvalidArgumentException('下游回调参数无效');
        }
        try {
            $this->endpoint->inspect($url);
            if (parse_url($url, PHP_URL_QUERY) !== null) {
                throw new InvalidArgumentException('回调基地址不支持查询参数');
            }
        } catch (InvalidArgumentException $error) {
            throw new InvalidArgumentException('下游回调地址无效：'.$error->getMessage(), previous: $error);
        }

        return ['downstream_url' => rtrim($url, '/'), 'downstream_token' => $token, 'downstream_id' => $id];
    }

    public function save(int $hostId, int $uid, array $binding): void
    {
        DB::transaction(static function () use ($hostId, $uid, $binding): void {
            $host = DB::table('host')->where('id', $hostId)->where('uid', $uid);
            $current = (clone $host)->lockForUpdate()->first(['stream_info']);
            if ($current !== null) {
                $stream = json_decode((string) $current->stream_info, true);
                $host->update(['stream_info' => json_encode(array_replace(is_array($stream) ? $stream : [], $binding), JSON_THROW_ON_ERROR)]);
            }
        });
    }
}
