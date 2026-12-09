<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The authorization and license-check subsystem no longer reads these settings:
 * compareLicense() returns false before touching them, and the system page no
 * longer shows license state. Keeping the rows only misleads anyone inspecting
 * the configuration table.
 *
 * zjmf_authorize stays: ViewBaseController::zjmf_authorize() and
 * OpenApi\UserController::zjmf_authorize() still decode it, and both are covered
 * by OptionalHelperDefaultsTest.
 *
 * Clearing system_license changes the session cookie name, because
 * userCreateCookie() used it as a hash salt. Existing visitors are logged out
 * once; userCreateCookie() then stores the derived name in
 * cookie_clientarea_nmae and reuses it.
 */
return new class extends Migration
{
    private const RETIRED = [
        'system_license',
        'custom_system_license',
        'authsystemip',
        'last_license_time',
        'license_error_time',
    ];

    public function up(): void
    {
        DB::table('configuration')->whereIn('setting', self::RETIRED)->delete();
    }

    public function down(): void
    {
        // The values cannot be reconstructed: they were per-installation secrets.
        // Restoring empty rows keeps the settings addressable for older forms.
        foreach (self::RETIRED as $setting) {
            if (DB::table('configuration')->where('setting', $setting)->doesntExist()) {
                DB::table('configuration')->insert([
                    'setting' => $setting,
                    'value' => '',
                    'create_time' => time(),
                ]);
            }
        }
    }
};