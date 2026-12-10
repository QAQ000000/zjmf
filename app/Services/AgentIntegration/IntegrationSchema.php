<?php

namespace App\Services\AgentIntegration;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class IntegrationSchema
{
    public const TABLES = ['agent_credentials', 'agent_audit', 'agent_operations'];

    public function ensure(): void
    {
        if (!Schema::hasTable('agent_credentials')) {
            Schema::create('agent_credentials', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('admin_id')->index();
                $table->string('name', 80);
                $table->char('token_hash', 64)->unique();
                $table->json('ips');
                $table->json('tools');
                $table->unsignedBigInteger('expires_at');
                $table->unsignedBigInteger('revoked_at')->nullable();
                $table->unsignedBigInteger('created_at');
                $table->unsignedBigInteger('updated_at');
            });
        }
        if (!Schema::hasTable('agent_audit')) {
            Schema::create('agent_audit', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('credential_id')->index();
                $table->unsignedBigInteger('admin_id');
                $table->string('tool', 64);
                $table->unsignedBigInteger('resource_id')->nullable();
                $table->string('ip', 45);
                $table->string('outcome', 32);
                $table->string('request_id', 64);
                $table->unsignedBigInteger('created_at');
            });
        }
        if (!Schema::hasTable('agent_operations')) {
            Schema::create('agent_operations', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('credential_id');
                $table->char('key_hash', 64);
                $table->char('payload_hash', 64);
                $table->unsignedBigInteger('ticket_id');
                $table->unsignedBigInteger('note_id')->nullable();
                $table->unsignedBigInteger('created_at');
                $table->unique(['credential_id', 'key_hash'], 'agent_operation_key');
            });
        }
        app(IntegrationMenu::class)->ensure();
    }

    public static function available(): bool
    {
        foreach (self::TABLES as $table) {
            if (!Schema::hasTable($table)) {
                return false;
            }
        }

        return true;
    }

    public function verify(): void
    {
        foreach ([
            'agent_credentials' => ['admin_id', 'token_hash', 'ips', 'tools', 'expires_at', 'revoked_at'],
            'agent_audit' => ['credential_id', 'admin_id', 'tool', 'resource_id', 'ip', 'outcome', 'request_id'],
            'agent_operations' => ['credential_id', 'key_hash', 'payload_hash', 'ticket_id', 'note_id'],
        ] as $table => $columns) {
            if (!Schema::hasColumns($table, $columns)) {
                throw new RuntimeException("Agent integration structure is missing from $table.");
            }
        }
        foreach (['agent_credentials' => ['token_hash'], 'agent_operations' => ['credential_id', 'key_hash']] as $table => $columns) {
            if (!Schema::hasIndex($table, $columns, 'unique')) {
                throw new RuntimeException("Agent integration uniqueness constraint is missing from $table.");
            }
        }
        app(IntegrationMenu::class)->verify();
    }
}
