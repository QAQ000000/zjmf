<?php

use App\Services\Settings\UnpaidOrderCancellationPolicy;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(UnpaidOrderCancellationPolicy::class)->ensureHistory();
    }

    public function down(): void
    {
        // Keep the audit record and any settings changed since the policy was applied.
        // Production rollback uses the database upgrade snapshot.
    }
};
