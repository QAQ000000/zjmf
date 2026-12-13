<?php

namespace App\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

final class InvoiceRefundRequestSchema
{
    private const COLUMNS = ['refund_request_id', 'refund_request_hash'];
    private const INDEX = 'accounts_refund_request_unique';

    public static function ensure(): void
    {
        $hasId = Schema::hasColumn('accounts', self::COLUMNS[0]);
        $hasHash = Schema::hasColumn('accounts', self::COLUMNS[1]);
        $hasIndex = Schema::hasIndex('accounts', self::INDEX, 'unique');
        if ($hasId && $hasHash && $hasIndex) {
            return;
        }

        Schema::table('accounts', function (Blueprint $table) use ($hasId, $hasHash, $hasIndex): void {
            if (!$hasId) {
                $table->string(self::COLUMNS[0], 64)->nullable();
            }
            if (!$hasHash) {
                $table->char(self::COLUMNS[1], 64)->nullable();
            }
            if (!$hasIndex) {
                $table->unique(['refund', self::COLUMNS[0]], self::INDEX);
            }
        });
    }

    public static function isReady(): bool
    {
        return Schema::hasColumns('accounts', self::COLUMNS)
            && Schema::hasIndex('accounts', self::INDEX, 'unique');
    }

    public static function ensureWallet(): void
    {
        $hasColumn = Schema::hasColumn('credit', 'wallet_request_id');
        $hasIndex = Schema::hasIndex('credit', 'credit_wallet_request_unique', 'unique');
        if ($hasColumn && $hasIndex) {
            return;
        }
        Schema::table('credit', static function (Blueprint $table) use ($hasColumn, $hasIndex): void {
            if (!$hasColumn) {
                $table->string('wallet_request_id', 64)->nullable();
            }
            if (!$hasIndex) {
                $table->unique(['relid', 'wallet_request_id'], 'credit_wallet_request_unique');
            }
        });
    }

    public static function isWalletReady(): bool
    {
        return Schema::hasColumn('credit', 'wallet_request_id')
            && Schema::hasIndex('credit', 'credit_wallet_request_unique', 'unique');
    }

    public static function removeWallet(): void
    {
        Schema::table('credit', static function (Blueprint $table): void {
            $table->dropUnique('credit_wallet_request_unique');
            $table->dropColumn('wallet_request_id');
        });
    }

    public static function remove(): void
    {
        Schema::table('accounts', function (Blueprint $table): void {
            $table->dropUnique(self::INDEX);
            $table->dropColumn(self::COLUMNS);
        });
    }
}
