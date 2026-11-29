<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEX = 'ticket_reply_upstream_event_key_unique';

    public function up(): void
    {
        if (!Schema::hasTable('ticket_reply')) {
            return;
        }
        if (!Schema::hasColumn('ticket_reply', 'upstream_event_key')) {
            Schema::table('ticket_reply', fn (Blueprint $table) => $table->string('upstream_event_key', 64)->nullable());
        }
        if (!Schema::hasIndex('ticket_reply', self::INDEX)) {
            Schema::table('ticket_reply', fn (Blueprint $table) => $table->unique('upstream_event_key', self::INDEX));
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('ticket_reply', self::INDEX)) {
            Schema::table('ticket_reply', fn (Blueprint $table) => $table->dropUnique(self::INDEX));
        }
        if (Schema::hasColumn('ticket_reply', 'upstream_event_key')) {
            Schema::table('ticket_reply', fn (Blueprint $table) => $table->dropColumn('upstream_event_key'));
        }
    }
};
