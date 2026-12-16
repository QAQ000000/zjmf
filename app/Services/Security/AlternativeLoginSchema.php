<?php

namespace App\Services\Security;

use App\Support\SiteDataCache;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class AlternativeLoginSchema
{
    public function ensure(): void
    {
        $this->menu();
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

    private function menu(): void
    {
        if (! Schema::hasTable('auth_rule')) {
            return;
        }
        $securityParent = DB::table('auth_rule')->where('url', '/general-settings/captcha')->where('is_display', 1)->value('pid');
        $parents = DB::table('auth_rule')->where('name', 'app\\admin\\controller\\ConfigGeneralController')->where('is_display', 1);
        $parent = $securityParent ? $parents->where('id', $securityParent)->first() : $parents->orderByDesc('id')->first();
        $rule = DB::table('auth_rule')->where('name', 'app\\admin\\controller\\ConfigGeneralController::getSafe')
            ->orderBy('id')->first();
        if (! $parent || ! $rule) {
            return;
        }
        $languages = json_decode($rule->language_map ?? '', true) ?: [];
        $changes = ['pid' => $parent->id, 'is_display' => 1, 'url' => '/general-settings/safe',
            'title' => '安全设置', 'order' => (int) $parent->order + 1]
            + \App\Services\System\AdminNavigationMetadata::columns($rule->name, '/general-settings/safe');
        if (Schema::hasColumn('auth_rule', 'language_map')) {
            $changes['language_map'] = json_encode(array_replace($languages, ['CN' => '安全设置', 'HK' => '安全設置',
                'US' => 'Security Settings', 'zh-cn' => '安全设置', 'zh-hk' => '安全設置', 'en-us' => 'Security Settings']), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }
        if (DB::table('auth_rule')->where('id', $rule->id)->update($changes)) {
            app(SiteDataCache::class)->clear();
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
