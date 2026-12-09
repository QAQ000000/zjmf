<?php

namespace App\Services\Security;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class AlternativeLoginSchema
{
    public function ensure(): void
    {
        if (! Schema::hasTable('login_passkeys')) {
            Schema::create('login_passkeys', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->string('account_type', 16);
                $table->unsignedBigInteger('account_id');
                $table->string('name', 80);
                $table->char('credential_hash', 64)->unique();
                $table->text('credential');
                $table->unsignedInteger('created_at');
                $table->unsignedInteger('last_used_at')->default(0);
                $table->index(['account_type', 'account_id']);
            });
        }
        if (Schema::hasTable('email_templates') && ! DB::table('email_templates')->where('name', LoginCodeDelivery::TEMPLATE)->exists()) {
            DB::table('email_templates')->insert(array_intersect_key([
                'type' => 'general', 'name' => LoginCodeDelivery::TEMPLATE, 'name_en' => 'LoginVerificationCode',
                'subject' => '{SYSTEM_COMPANYNAME} - 登录验证码',
                'message' => '<p>{USERNAME}，您的登录验证码为：<strong>{CODE}</strong>，五分钟内有效。</p>',
                'attachments' => '', 'fromname' => '', 'fromemail' => '', 'copyto' => '', 'blind_copy_to' => '',
                'disabled' => 0, 'bot_disabled' => 1, 'custom' => 0, 'language' => '', 'plaintext' => 0,
                'create_time' => time(), 'update_time' => 0,
            ], array_flip(Schema::getColumnListing('email_templates'))));
        }
    }

    public function verify(): void
    {
        if (! Schema::hasColumns('login_passkeys', ['account_type', 'account_id', 'name', 'credential_hash', 'credential', 'created_at', 'last_used_at'])
            || ! collect(Schema::getIndexes('login_passkeys'))->contains(fn ($index) => $index['unique'] && $index['columns'] === ['credential_hash'])) {
            throw new RuntimeException('Alternative login credential structure is incomplete.');
        }
        if (Schema::hasTable('email_templates') && ! DB::table('email_templates')->where('name', LoginCodeDelivery::TEMPLATE)->exists()) {
            throw new RuntimeException('Login verification email template is missing.');
        }
    }
}
