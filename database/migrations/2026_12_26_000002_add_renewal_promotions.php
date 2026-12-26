<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promo_code', static function (Blueprint $table) {
            // Keep existing purchase and upgrade eligibility. Renewals require explicit opt-in.
            $table->unsignedTinyInteger('promotion_scope')->default(5);
        });
        Schema::create('promo_code_usage', static function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('promo_id');
            $table->string('code', 50);
            $table->unsignedBigInteger('uid');
            $table->unsignedBigInteger('invoice_id')->index();
            $table->decimal('discount', 16, 2);
            $table->unsignedInteger('created_at');
            $table->unsignedInteger('paid_at')->default(0);
            $table->index(['promo_id', 'paid_at', 'uid']);
        });
        Schema::table('invoices', static function (Blueprint $table) {
            $table->unsignedBigInteger('renewal_usage_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', static fn (Blueprint $table) => $table->dropColumn('renewal_usage_id'));
        Schema::dropIfExists('promo_code_usage');
        Schema::table('promo_code', static fn (Blueprint $table) => $table->dropColumn('promotion_scope'));
    }
};
