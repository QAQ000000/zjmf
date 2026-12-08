<?php

namespace App\Services\Bots;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

final class BotDeliverySchema
{
    public function ensure(): void
    {
        if (Schema::hasTable('bot_deliveries')) {
            return;
        }
        Schema::create('bot_deliveries', static function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('dedupe_hash', 64)->unique();
            $table->unsignedBigInteger('binding_id');
            $table->unsignedInteger('binding_revision');
            $table->unsignedBigInteger('channel_id');
            $table->unsignedInteger('channel_revision');
            $table->string('platform', 32);
            $table->string('owner_type', 8);
            $table->unsignedInteger('owner_id');
            $table->string('category', 16);
            $table->string('event_key', 191);
            $table->string('template_name', 100);
            $table->longText('payload');
            $table->longText('content')->nullable();
            $table->string('status', 16)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedInteger('failures')->default(0);
            $table->unsignedInteger('part')->default(0);
            $table->unsignedInteger('next_attempt_at')->default(0);
            $table->unsignedInteger('lease_until')->default(0);
            $table->string('last_error', 255)->default('');
            $table->unsignedInteger('created_at');
            $table->unsignedInteger('updated_at');
            $table->unsignedInteger('sent_at')->default(0);
            $table->index(['status', 'next_attempt_at', 'id'], 'bot_delivery_pending');
            $table->index(['owner_type', 'owner_id', 'id'], 'bot_delivery_owner');
        });
    }

    public function verify(): void
    {
        if (!Schema::hasColumns('bot_deliveries', ['dedupe_hash', 'binding_revision', 'payload', 'content', 'part', 'lease_until'])) {
            throw new \RuntimeException('Robot delivery structure is incomplete.');
        }
    }
}
