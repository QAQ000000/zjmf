<?php

use App\Services\Billing\Core\GatewayReceiptReviewSchema;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        GatewayReceiptReviewSchema::ensure();
        GatewayReceiptReviewSchema::verify();
    }

    public function down(): void
    {
        // A verified receipt awaiting reconciliation may have no other local record.
    }
};
