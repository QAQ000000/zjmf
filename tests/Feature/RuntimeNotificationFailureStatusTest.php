<?php

namespace Tests\Feature;

use App\Services\System\RuntimeStatus;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class RuntimeNotificationFailureStatusTest extends TestCase
{
    public function test_runtime_status_counts_only_failures_within_the_past_24_hours(): void
    {
        $this->assertIsolatedTestDatabase();
        $now = $this->freezeSecond()->timestamp;
        $start = $now - 86400;
        $this->createLog('email_log');
        $this->createLog('message_log');
        Schema::create('bot_deliveries', function (Blueprint $table): void {
            $table->string('status');
            $table->unsignedInteger('created_at');
            $table->unsignedInteger('updated_at');
        });
        $runtime = app(RuntimeStatus::class);
        $this->assertSame(['mail' => 0, 'sms' => 0, 'bot' => 0], $runtime->read()['notification_failures']);

        $logRows = [
            ['status' => 0, 'create_time' => $start - 1],
            ['status' => 0, 'create_time' => $start],
            ['status' => 0, 'create_time' => $now],
            ['status' => 0, 'create_time' => $now + 1],
            ['status' => 1, 'create_time' => $now],
        ];
        DB::table('email_log')->insert($logRows);
        DB::table('message_log')->insert([...$logRows, ['status' => 0, 'create_time' => $start + 1]]);

        DB::table('bot_deliveries')->insert(array_map(
            fn (array $row): array => ['status' => $row[0], 'created_at' => $start - 3600, 'updated_at' => $row[1]],
            [
                ['failed', $start - 1], ['failed', $start], ['failed', $start + 1], ['failed', $now - 1],
                ['failed', $now], ['failed', $now + 1], ['sent', $now], ['skipped', $now],
                ['pending', $now], ['queued', $now], ['sending', $now],
            ],
        ));

        $this->assertSame(['mail' => 2, 'sms' => 3, 'bot' => 4], $runtime->read()['notification_failures']);
    }

    public function test_runtime_status_reports_unavailable_notification_logs_independently(): void
    {
        $this->assertIsolatedTestDatabase();
        $this->createLog('email_log');
        Schema::create('bot_deliveries', function (Blueprint $table): void {
            $table->string('status');
            $table->unsignedInteger('created_at');
        });
        DB::table('email_log')->insert(['status' => 0, 'create_time' => now()->timestamp]);

        $status = app(RuntimeStatus::class)->read();

        $this->assertSame(['mail' => 1, 'sms' => null, 'bot' => null], $status['notification_failures']);
        $this->assertArrayHasKey('operations', $status);
    }

    private function createLog(string $name): void
    {
        Schema::create($name, function (Blueprint $table): void {
            $table->unsignedTinyInteger('status');
            $table->unsignedInteger('create_time');
        });
    }
}
