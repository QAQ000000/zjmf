<?php

use App\Services\Security\LoginCodeDelivery;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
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

    public function down(): void
    {
        // Preserve bound credentials and administrator template edits.
    }
};
