<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(static function (): void {
            $gateways = DB::table('plugin')->where('module', 'gateways')->whereRaw('LOWER(name) = ?', ['paypal']);
            $gatewayIds = $gateways->pluck('id')->map(static fn ($id): string => (string) $id)->all();
            $gateways->update(['status' => 0]);

            DB::table('clients')->where(static function ($query) use ($gatewayIds): void {
                $query->whereRaw('LOWER(defaultgateway) = ?', ['paypal'])->orWhereIn('defaultgateway', $gatewayIds);
            })->update(['defaultgateway' => '']);
        });
    }

    public function down(): void
    {
        // Retired gateway selections cannot be reconstructed on rollback.
    }
};
