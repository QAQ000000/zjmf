<?php

namespace App\Services\Logic;

use app\admin\lib\Backup;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

final class ScheduledDatabaseBackup
{
    private const STATE = 'daily_database_backup_progress';

    public const SETTINGS = [
        'daily_email_backup_status', 'daily_email_backup', 'daily_ftp_backup_status',
        'ftp_backup_hostname', 'ftp_backup_port', 'ftp_backup_username', 'ftp_backup_password',
        'ftp_backup_destination', 'ftp_secure_mode', 'ftp_passive_mode',
    ];

    public function run(int $startHour): void
    {
        $now = now(config('app.timezone'));
        if ($startHour < 0 || $startHour > 23 || $now->hour < $startHour) {
            return;
        }

        $options = getConfig(self::SETTINGS);
        $email = trim((string) ($options['daily_email_backup'] ?? ''));
        $host = trim((string) ($options['ftp_backup_hostname'] ?? ''));
        // The legacy installer seeds '1' in unconfigured destinations.
        $destinations = array_filter([
            'ftp' => (int) ($options['daily_ftp_backup_status'] ?? 0) === 1 && $host !== '' && $host !== '1',
            'email' => (int) ($options['daily_email_backup_status'] ?? 0) === 1 && $email !== '' && $email !== '1',
        ]);
        if ($destinations === []) {
            return;
        }

        $date = $now->toDateString();
        $state = json_decode((string) configuration(self::STATE), true);
        if (($state['date'] ?? null) !== $date) {
            $state = ['date' => $date, 'filename' => '', 'completed' => [], 'retry_at' => 0];
        }
        $pending = array_diff(array_keys($destinations), $state['completed']);
        if ($pending === [] || $state['retry_at'] > $now->timestamp) {
            return;
        }

        $state['retry_at'] = $now->timestamp + 300;
        $this->save($state);
        $backup = app(Backup::class);
        $filename = $state['filename'];
        if (!preg_match('/^backup_\d{14}_[a-f0-9]{12}\.zip$/D', $filename) || !is_readable($backup->pathTo($filename))) {
            $filename = $backup->backupAll();
            if ($filename === false || !is_readable($backup->pathTo($filename))) {
                throw new RuntimeException('备份数据库失败：没有可发送的归档');
            }
            $state['filename'] = $filename;
            $this->save($state);
        }
        $path = $backup->pathTo($filename);

        $failed = [];
        foreach ($pending as $destination) {
            try {
                if ($destination === 'ftp') {
                    app(DatabaseBackupFtp::class)->upload($options, cmf_decrypt($options['ftp_backup_password'] ?? ''), $path, $filename);
                } else {
                    $this->sendEmail($email, $path, $filename);
                }
                $state['completed'][] = $destination;
                $this->save($state);
                Log::info('ZJMF database backup sent', ['destination' => $destination, 'archive' => $filename]);
            } catch (Throwable $error) {
                $failed[] = $destination;
                Log::warning('ZJMF database backup destination failed', ['destination' => $destination, 'error_type' => $error::class]);
            }
        }
        if ($failed !== []) {
            throw new RuntimeException('数据库备份发送失败：'.implode(', ', $failed));
        }
        $state['retry_at'] = 0;
        $this->save($state);
    }

    private function sendEmail(string $email, string $path, string $filename): void
    {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('数据库备份邮箱格式错误');
        }
        $mailer = app(Email::class);
        $mailer->is_admin = true;
        $message = now()->format('Y-m-d H:i:s').'：数据库备份已发送至您的邮箱，请妥善保存，用于数据恢复';
        $result = $mailer->sendEmailDirct($email, '数据库备份', $message, $path.'^'.$filename);
        if (($result['status'] ?? null) !== 'success') {
            throw new RuntimeException('数据库备份邮件发送失败');
        }
    }

    private function save(array $state): void
    {
        updateConfiguration(self::STATE, json_encode($state, JSON_THROW_ON_ERROR));
    }
}
