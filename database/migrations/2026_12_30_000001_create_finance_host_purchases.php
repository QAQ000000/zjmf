<?php

use App\Services\Logic\FinancePurchaseSchema;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        FinancePurchaseSchema::ensure();
        FinancePurchaseSchema::verify();
    }

    public function down(): void
    {
        // Retain the only local evidence of an in-flight supplier debit.
    }
};
