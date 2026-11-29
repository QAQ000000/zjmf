<?php

namespace App\Services\Logic;

use FTP\Connection;
use RuntimeException;

class DatabaseBackupFtp
{
    public function probe(array $options, string $password): void
    {
        $connection = $this->connect($options, $password, 5);
        ftp_close($connection);
    }

    public function upload(array $options, string $password, string $path, string $filename): void
    {
        $connection = $this->connect($options, $password, 10);
        try {
            if (!@ftp_put($connection, $filename, $path, FTP_BINARY)) {
                throw new RuntimeException('提交到远程FTP失败');
            }
        } finally {
            ftp_close($connection);
        }
    }

    private function connect(array $options, string $password, int $timeout): Connection
    {
        $host = trim((string) ($options['ftp_backup_hostname'] ?? ''));
        $port = filter_var($options['ftp_backup_port'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        $username = (string) ($options['ftp_backup_username'] ?? '');
        $directory = (string) ($options['ftp_backup_destination'] ?? '');
        $secure = (bool) ($options['ftp_secure_mode'] ?? false);
        $passive = (bool) ($options['ftp_passive_mode'] ?? false);
        if (!$secure && !$passive) {
            throw new RuntimeException('请选择连接模式');
        }
        if ($port === false || $username === '' || $password === '' || $directory === ''
            || (!filter_var($host, FILTER_VALIDATE_IP) && !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME))) {
            throw new RuntimeException('FTP服务器配置不完整');
        }
        if (!function_exists('ftp_connect') || ($secure && !function_exists('ftp_ssl_connect'))) {
            throw new RuntimeException('FTP连接扩展不可用');
        }
        $connection = $secure ? @ftp_ssl_connect($host, $port, $timeout) : @ftp_connect($host, $port, $timeout);
        if ($connection === false) {
            throw new RuntimeException('FTP服务器连接失败');
        }

        try {
            if (!@ftp_login($connection, $username, $password)) {
                throw new RuntimeException('FTP服务器登录失败');
            }
            if ($passive && !@ftp_pasv($connection, true)) {
                throw new RuntimeException('无法启用FTP被动模式');
            }
            if (!@ftp_chdir($connection, $directory)) {
                throw new RuntimeException('切换到目录失败');
            }
            return $connection;
        } catch (\Throwable $error) {
            ftp_close($connection);
            throw $error;
        }
    }
}
