<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_reply_sync_nonces', function (Blueprint $table) {
            $table->char('nonce_key', 64)->primary();
            $table->char('event_key', 64);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_reply_sync_nonces');
    }
};
