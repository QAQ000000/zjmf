<?php

namespace App\Services\Security;

use App\Services\Cart\CartCredentials;
use App\Services\Servers\ServerAccessHash;
use App\Support\Credentials\CredentialCipher;
use App\Support\Credentials\CredentialKey;
use App\Support\Credentials\HostNotes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use JsonException;
use LengthException;
use LogicException;
use RuntimeException;
use SensitiveParameter;
use UnexpectedValueException;

final class ServerCredentialMigration
{
    private const FIELDS = [
        'host' => ['password', 'notes'],
        'servers' => ['password', 'accesshash'],
        'upper_reaches_res' => ['password'],
        'cart_session' => ['cart_data'],
        'zjmf_pushhost' => ['post_data'],
    ];

    public function run(bool $apply): array
    {
        CredentialKey::read();
        if ($apply) {
            // Do not mix keys when an existing authenticated record cannot be opened.
            $preview = $this->scan(false);
            if ($preview['invalid_current'] > 0) {
                return $preview + ['review' => $this->reviewHistory()];
            }
        }

        return $this->scan($apply) + ['review' => $this->reviewHistory()];
    }

    private function scan(bool $apply): array
    {
        $result = ['applied' => $apply, 'changes' => [], 'unreadable' => [], 'invalid_current' => 0];
        foreach (self::FIELDS as $table => $fields) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $columns = array_intersect($fields, Schema::getColumnListing($table));
            foreach ($columns as $field) {
                $name = $table.'.'.$field;
                $result['changes'][$name] = $result['unreadable'][$name] = 0;
                // DCIM variants use this column for account settings, not a module secret.
                DB::table($table)->when($field === 'accesshash', fn ($query) => $query->where('server_type', 'normal'))
                    ->whereNotNull($field)->whereRaw('LENGTH('.DB::connection()->getQueryGrammar()->wrap($field).') > 0')
                    ->select($field === 'cart_data' ? ['id', 'uid', $field] : ['id', $field])
                    ->chunkById(100, function ($rows) use ($apply, $table, $field, $name, &$result): void {
                        foreach ($rows as $row) {
                            $before = $row->$field;
                            try {
                                $after = $this->convert($table, $field, $before, (int) ($row->uid ?? 0));
                            } catch (DecryptException|InvalidArgumentException|JsonException|LengthException|UnexpectedValueException) {
                                $result['unreadable'][$name]++;
                                if (CredentialCipher::isEncrypted($before) || ($field === 'cart_data' && str_contains($before, 'zcred:'))) {
                                    $result['invalid_current']++;
                                }

                                continue;
                            }
                            if ($before === $after) {
                                continue;
                            }
                            if ($apply) {
                                $this->write($table, $field, $row->id, $before, $after);
                            }
                            $result['changes'][$name]++;
                        }
                    });
            }
        }

        return $result;
    }

    private function convert(string $table, string $field, #[SensitiveParameter] string $value, int $uid): string
    {
        if ($field === 'notes') {
            return HostNotes::redact($value);
        }
        if ($field === 'cart_data') {
            return CartCredentials::migrate($value, $uid);
        }
        $purpose = match ($table) {
            'host' => 'host',
            'servers' => $field === 'accesshash' ? ServerAccessHash::PURPOSE : 'server',
            'upper_reaches_res' => 'manual',
            'zjmf_pushhost' => 'pushhost',
            default => throw new LogicException('Unsupported credential table.'),
        };
        if (CredentialCipher::isEncrypted($value)) {
            CredentialCipher::decrypt($value, $purpose);

            return $value;
        }
        if ($purpose === 'pushhost' && ! is_array(json_decode($value, true, flags: JSON_THROW_ON_ERROR))) {
            throw new UnexpectedValueException('Invalid push record.');
        }
        $plain = match ($purpose) {
            'host' => cmf_decrypt($value),
            'server' => legacyPasswordDecode($value),
            default => $value,
        };
        // Empty and unreadable legacy host values have the same decoder result. Require an exact round trip.
        if (! is_string($plain) || ($purpose === 'host' && cmf_encrypt($plain, (string) config('zjmf.aes.key')) !== $value)
            || ($purpose === 'server' && aesPasswordEncode($plain) !== $value)) {
            throw new UnexpectedValueException('Unrecognized legacy credential.');
        }
        $encrypted = CredentialCipher::encrypt($plain, $purpose);
        if (CredentialCipher::decrypt($encrypted, $purpose) !== $plain) {
            throw new RuntimeException('Credential verification failed.');
        }

        return $encrypted;
    }

    private function write(string $table, string $field, int $id, #[SensitiveParameter] string $before, #[SensitiveParameter] string $after): void
    {
        DB::transaction(static function () use ($table, $field, $id, $before, $after): void {
            $row = DB::table($table)->where('id', $id);
            if ((clone $row)->lockForUpdate()->value($field) !== $before) {
                throw new RuntimeException('Concurrent credential change.');
            }
            $row->update([$field => $after]);
            if ($row->value($field) !== $after) {
                throw new RuntimeException('Incomplete credential write.');
            }
        });
    }

    /** Count only. Templates and serialized job bodies cannot safely be rewritten by matching keywords. */
    private function reviewHistory(): array
    {
        $counts = [];
        foreach (['email_log' => ['message', 'subject', 'fail_reason'], 'message_log' => ['params', 'content', 'fail_reason'],
            'laravel_jobs' => ['payload'],
            'activity_log' => ['description'], 'jobs' => ['payload'], 'failed_jobs' => ['payload', 'exception'],
            'module_queue' => ['last_attempt_error']] as $table => $fields) {
            $columns = array_intersect($fields, Schema::getColumnListing($table));
            if (! $columns) {
                continue;
            }
            $query = DB::table($table);
            foreach ($columns as $field) {
                foreach (['密码：', '密码:', 'password', 'product_passwd', 'rootpass', 'SendMailJob', 'SendSmsJob', 'SendActivation', 'SendSmsQueue'] as $indicator) {
                    $query->orWhere($field, 'like', '%'.$indicator.'%');
                }
            }
            $counts[$table] = $query->count();
        }

        return $counts;
    }
}
