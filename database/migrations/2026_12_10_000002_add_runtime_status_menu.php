<?php

use App\Services\System\RuntimeStatusMenu;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(RuntimeStatusMenu::class)->ensure();
    }

    public function down(): void
    {
        // Keep assigned permissions for a later re-upgrade.
    }
};
