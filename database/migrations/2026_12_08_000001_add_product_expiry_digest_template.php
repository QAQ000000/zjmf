<?php

use App\Services\Notifications\Email\ProductExpiryDigest;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('email_templates') || DB::table('email_templates')
            ->where('type', 'notification')->where('name', ProductExpiryDigest::NAME)->exists()) {
            return;
        }
        DB::table('email_templates')->insert(array_intersect_key([
            'type' => 'notification', 'name' => ProductExpiryDigest::NAME, 'name_en' => 'ProductExpiryDigest',
            'subject' => '{SYSTEM_COMPANYNAME} - {PRODUCT_COUNT} 台机器到期提醒',
            'message' => '<p>{USERNAME}，以下 {PRODUCT_COUNT} 台机器即将或已经到期：</p>{PRODUCT_LIST}<p>请登录客户中心查看和续费。</p>',
            'attachments' => '', 'fromname' => '', 'fromemail' => '', 'copyto' => '', 'blind_copy_to' => '',
            'disabled' => 0, 'bot_disabled' => 1, 'custom' => 0, 'language' => '', 'plaintext' => 0,
            'create_time' => time(), 'update_time' => 0,
        ], array_flip(Schema::getColumnListing('email_templates'))));
    }

    public function down(): void
    {
        // Retain administrator edits and historical template references on rollback.
    }
};
