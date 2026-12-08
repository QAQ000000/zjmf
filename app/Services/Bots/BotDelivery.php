<?php

namespace App\Services\Bots;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

final class BotDelivery
{
    /** Returns a retry delay, or null when processing is complete. */
    public function deliver(int $id): ?int
    {
        $lock = Cache::lock('bot-delivery:'.$id, 120);
        if (!$lock->get()) {
            return null;
        }
        try {
            $row = DB::table('bot_deliveries')->where('id', $id)->first();
            if ($row === null || in_array($row->status, ['sent', 'failed', 'skipped'], true)) {
                return null;
            }
            if ((int) $row->next_attempt_at > time()) {
                return $row->next_attempt_at - time();
            }
            if ((int) $row->failures >= 3) {
                $this->finish($id, 'failed', '达到重试次数上限');
                return null;
            }
            DB::table('bot_deliveries')->where('id', $id)->update([
                'status' => 'sending', 'lease_until' => time() + 120, 'attempts' => $row->attempts + 1,
                'updated_at' => time(),
            ]);
            $context = json_decode(Crypt::decryptString($row->payload), true, flags: JSON_THROW_ON_ERROR);
            $parts = BotText::parts(Crypt::decryptString($row->content));
            foreach (array_slice($parts, (int) $row->part, 3, true) as $index => $text) {
                // Recheck before each external call, including after a preceding segment.
                $target = $this->target($row, $context);
                if ($target === null) {
                    $this->finish($id, 'skipped', '渠道、绑定或接收权限已变更');
                    return null;
                }
                app(BotDriverRegistry::class)->get($row->platform)->send(
                    Crypt::decryptString($target->token), $target->chat_id, $text);
                DB::table('bot_deliveries')->where('id', $id)->update(['part' => $index + 1, 'updated_at' => time()]);
            }
            if (count($parts) > (int) $row->part + 3) {
                DB::table('bot_deliveries')->where('id', $id)->update([
                    'status' => 'pending', 'lease_until' => 0, 'next_attempt_at' => 0, 'updated_at' => time(),
                ]);
                return 0;
            }
            $this->finish($id, 'sent');

            return null;
        } catch (Throwable $error) {
            $terminal = $error instanceof BotTransportException && in_array($error->status, [400, 401, 403, 404], true);
            DB::table('bot_deliveries')->where('id', $id)->increment('failures');
            $attempts = (int) DB::table('bot_deliveries')->where('id', $id)->value('failures');
            $delay = $error instanceof BotTransportException && $error->retryAfter > 0
                ? $error->retryAfter : min(300, 15 * 2 ** max(0, $attempts - 1));
            if ($terminal || $attempts >= 3) {
                $this->finish($id, 'failed', '机器人渠道投递失败');
                return null;
            }
            DB::table('bot_deliveries')->where('id', $id)->update([
                'status' => 'pending', 'lease_until' => 0, 'next_attempt_at' => time() + $delay,
                'last_error' => '暂时投递失败，等待重试', 'updated_at' => time(),
            ]);

            return $delay;
        } finally {
            $lock->release();
        }
    }

    private function target(object $row, array $context): ?object
    {
        $target = DB::table('bot_bindings as b')->join('bot_channels as c', 'c.id', '=', 'b.channel_id')
            ->where('b.id', $row->binding_id)->where('b.revision', $row->binding_revision)
            ->where('c.id', $row->channel_id)->where('c.revision', $row->channel_revision)
            ->where('b.owner_type', $row->owner_type)->where('b.owner_id', $row->owner_id)
            ->where('b.enabled', 1)->where('c.enabled', 1)->select('b.*', 'c.token')->first();
        if ($target === null || ($row->category !== 'test' && !(BotBindings::preferences($row->owner_type, $target->preferences)[$row->category] ?? false))
            || !app(BotAudience::class)->allows($row->owner_type, $row->owner_id, $row->category, $context)) {
            return null;
        }

        return $target;
    }

    private function finish(int $id, string $status, string $error = ''): void
    {
        DB::table('bot_deliveries')->where('id', $id)->update([
            'status' => $status, 'last_error' => $error, 'lease_until' => 0, 'updated_at' => time(),
            'sent_at' => $status === 'sent' ? time() : 0,
        ]);
    }
}
