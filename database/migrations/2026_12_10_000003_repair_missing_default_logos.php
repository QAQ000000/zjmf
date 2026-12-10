<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('configuration')) {
            return;
        }

        foreach (['logo_url' => '/upload/logo.png', 'logo_url_home' => '/upload/logo-colours.png'] as $setting => $legacyPath) {
            $entry = DB::table('configuration')->where('setting', $setting);
            if ($entry->value('value') === $legacyPath && !is_file(public_path(ltrim($legacyPath, '/')))) {
                $entry->where('value', $legacyPath)->update(['value' => '/static/images/logo.png']);
            }
        }
    }

    public function down(): void
    {
        // Keep the working logo and any branding configured after the upgrade.
    }
};
