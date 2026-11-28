<?php

namespace App\Services\Logic;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class LegacyLoginUpdates
{
    public function apply(): void
    {
        DB::transaction(function (): void {
            // Serialize runs on the baseline version row so each patch and its marker commit together.
            $version = DB::table('configuration')->where('setting', 'update_last_version')->lockForUpdate()->value('value');
            if (!$version) {
                throw new RuntimeException('The ZJMF baseline version is missing. Initialize or migrate the target database first.');
            }

            $menu = new Menu();
            $rebuildClientMenu = configuration('system_install_last') || !$this->activeMenuExists('client', 1);

            CompatibleOldVersionThree();
            $this->once('update_version_233', function () use ($menu, $rebuildClientMenu): void {
                if ($rebuildClientMenu) {
                    $menu->createMenus();
                }
            });
            $this->once('update_version_241', function () use ($menu, $rebuildClientMenu): void {
                if ($rebuildClientMenu) {
                    $menu->createMenus();
                }
                $menu->productMenu();
                if (Schema::hasTable('email_tpl_replace') && !replaceEmailTpl()) {
                    throw new RuntimeException('Could not update the legacy email templates.');
                }
                updateSmsConfig();
            });
            $this->once('update_version_261', $menu->addNavToMenus(...));
            $this->once('update_version_266', serversTransfer(...));
            $this->once('update_version_278', manualHostOld(...));
            systemInstallHandle();
            $this->once('update_version_288', updateConfigOptionUnit(...));
            $this->once('update_version_296', function () use ($menu): void {
                $menu->setNavSenior();
                $this->initializeWebsiteMenu($menu, 'www_top', 2, '官网头部导航', addWebDefaultNav(...));
                $this->initializeWebsiteMenu($menu, 'www_bottom', 3, '官网底部导航', addWebFootDefaultNav(...));
            });
            $this->once('update_version_320', function (): void {
                emailSmtpInstall();
                editEmailTplCompanName();
            });
            $this->once('update_version_323', editEmailTplNullLink(...));
            $this->once('update_version_330', smsReplaceParam(...));

            if (!configuration('updatebates')) {
                updateBates();
            }
            if (!configuration('updatepromobates')) {
                // The old combined patch converted promos before it set updatebates.
                updateConfiguration('updatepromobates', 1);
            }
            updateMessageLink();
            changeProductCycle();
            checkDefaultProductGroup();
            $this->syncSiteSettings();
        });
    }

    private function once(string $marker, callable $patch): void
    {
        if (configuration($marker)) {
            return;
        }
        if ($patch() === false) {
            throw new RuntimeException("Legacy login update {$marker} failed.");
        }
        updateConfiguration($marker, 1);
    }

    private function activeMenuExists(string $slot, int $type): bool
    {
        $menuId = DB::table('menu_active')->where('type', $slot)->value('menuid');

        return $menuId && DB::table('menus')->where('id', $menuId)->where('type', $type)->exists();
    }

    private function initializeWebsiteMenu(Menu $menu, string $slot, int $type, string $name, callable $seedNav): void
    {
        if ($this->activeMenuExists($slot, $type)) {
            return;
        }

        $menuId = DB::table('menus')->where('type', $type)->where('name', $name)->value('id');
        if (!$menuId) {
            if (!DB::table('nav')->where('menu_type', $type)->where('menuid', 1)->exists()) {
                $seedNav();
            }
            $menuId = $menu->addMenu(['name' => $name, 'menu_type' => $type]);
        }
        if (!$menuId) {
            throw new RuntimeException("Could not initialize the {$slot} menu.");
        }
        DB::table('menu_active')->where('type', $slot)->update(['menuid' => $menuId]);
    }

    private function syncSiteSettings(): void
    {
        $authcode = config('database.authcode');
        if ($authcode && !configuration('web_authcode')) {
            updateConfiguration('web_authcode', $authcode);
        }

        $domain = rtrim((string) configuration('domain'), '/');
        if ($domain !== '') {
            $url = $domain.'/'.adminAddress().'/plugins';
            DB::table('auth_rule')->whereIn('id', [2041, 2042])
                ->where(fn ($query) => $query->whereNull('url')->orWhere('url', '<>', $url))
                ->update(['url' => $url]);
        }
    }
}
