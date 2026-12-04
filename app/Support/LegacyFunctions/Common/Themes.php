<?php

function adminTheme()
{
	return configuration("admin_default_theme") ?: "default";
}

function load_css($fileName, ?string $theme = null)
{
	$theme_name = $theme ?? \App\Services\Theme\ThemeSelection::current("clientarea");
	$url = \App\Services\Theme\BladeRenderer::assetUrl('/themes/clientarea/'.$theme_name, $fileName);
	return is_file(public_path(ltrim($url, '/'))) ? rtrim((string) configuration("domain"), '/').$url : false;
}

function getClientareaThemes()
{
	$theme = \App\Services\Theme\ThemeSelection::resolve("clientarea", configuration("clientarea_default_themes"));
	$parent = \App\Services\Theme\ThemeSelection::metadata("clientarea", $theme)["config-parent-theme"] ?? null;
	return \App\Services\Theme\ThemeSelection::exists("clientarea", $parent) ? $parent : $theme;
}

function getAdminThemesAll()
{
	$path = public_path(adminAddress() . "/themes");
	if (!is_dir($path)) {
		$path = public_path("admin/themes");
	}
	return array_map("basename", glob($path . "/*", GLOB_ONLYDIR) ?: []);
}
