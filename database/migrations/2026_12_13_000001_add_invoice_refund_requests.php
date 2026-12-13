<?php

use App\Support\InvoiceRefundRequestSchema;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        InvoiceRefundRequestSchema::ensure();
    }

    public function down(): void
    {
        InvoiceRefundRequestSchema::remove();
    }
};
