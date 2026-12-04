<?php

function get_lang($display = "", $returndate = false)
{
	$path = CMF_ROOT . "public/language";
	$arr = [];
	$handler = opendir($path);
	while (($filename = readdir($handler)) !== false) {
		if ($filename != "." && $filename != "..") {
			$_LANG = [];
			include $path . "/" . $filename;
			if ($display == "all") {
				$arr[str_replace(".php", "", $filename)]["display_name"] = $_LANG["display_name"];
				$arr[str_replace(".php", "", $filename)]["display_flag"] = $_LANG["display_flag"];
			} else {
				$arr[str_replace(".php", "", $filename)] = $_LANG["display_name"];
			}
			$lang_data_now["display_name"] = $_LANG["display_name"];
			$lang_data_now["display_flag"] = $_LANG["display_flag"];
			$lang_data_now["display_lang"] = str_replace(".php", "", $filename);
			$lang_data_now_all[] = $lang_data_now;
			unset($_LANG);
		}
	}
	closedir($handler);
	if ($returndate) {
		$arr["lang_file_config"] = $lang_data_now_all;
		return $arr;
	}
	return $arr;
}

function get_custom_lang($_path = "web", $theme_name = "", $display = "")
{
	$path = public_path("themes/" . $_path . "/" . $theme_name . "/language");
	if (!is_dir($path)) {
		return [];
	}
	$arr = [];
	$handler = opendir($path);
	while (($filename = readdir($handler)) !== false) {
		if ($filename != "." && $filename != "..") {
			$_LANG = [];
			include $path . "/" . $filename;
			if ($display == "all") {
				$arr[str_replace(".php", "", $filename)]["display_name"] = $_LANG["display_name"];
				$arr[str_replace(".php", "", $filename)]["display_flag"] = $_LANG["display_flag"];
			} else {
				$arr[str_replace(".php", "", $filename)] = $_LANG["display_name"];
			}
			unset($_LANG);
		}
	}
	closedir($handler);
	return $arr;
}

function app_lang($name = "")
{
	$admin_prefix = trim((string) config("zjmf.admin_prefix", "admin"), "/");
	$get_lang = get_lang("all");
	if (request()->is($admin_prefix, $admin_prefix . "/*")) {
		$languagesys = request()->query("languagesys", "");
		if ($languagesys == "US") {
			$lang = "english";
		} elseif ($languagesys == "HK") {
			$lang = "chinese_tw";
		} else {
			$lang = "chinese";
		}
	} elseif (request()->route() !== null) {
		$lang = load_lang($get_lang);
	} else {
		// Legacy config files load before routing; do not query business tables at bootstrap.
		$lang = think_cookie("lang") ?: "chinese";
	}
	if (empty($lang) || empty($get_lang[$lang])) {
		$lang = "chinese";
	}
	include CMF_ROOT . "public/language/" . $lang . ".php";
	if (!empty($name)) {
		return $_LANG[$name];
	} else {
		return $_LANG;
	}
}

function get_title_lang($name)
{
	if (!defined("GET_TITLE_LANG_DEFAULT")) {
		$lang = get_lang("all");
		$language = load_lang($lang);
		define("GET_TITLE_LANG_DEFAULT", $language);
	}
	include CMF_ROOT . "public/language/" . GET_TITLE_LANG_DEFAULT . ".php";
	return $_LANG[$name] ?? $name;
}

function load_lang($lang)
{
	$cookieLanguage = think_cookie("lang");
	if (!empty($cookieLanguage) && !empty($lang[$cookieLanguage])) {
		return $cookieLanguage;
	}

	return resolveLegacyPublicLanguage($lang, configuration("language"));
}

function resolveLegacyPublicLanguage($lang, $configLanguage)
{
	if (!empty($lang[$configLanguage])) {
		return $configLanguage;
	}

	return match ($configLanguage) {
		"en-us" => "english",
		"zh-xg" => "chinese_tw",
		default => "chinese",
	};
}

function customload_lang($lang)
{
	$cookieLanguage = think_cookie("lang");
	if (!empty($cookieLanguage) && !empty($lang[$cookieLanguage])) {
		$language = $cookieLanguage;
	} else {
		$language = configuration("language");
		if (empty($lang[$language])) {
			$language = resolveLegacyPublicLanguage(get_lang("all"), $language);
		}
	}
	return $language;
}

/**
 * @title 获取语言列表
 */
function get_language_list()
{
	return config("language.list");
}

/**
 * @title 获取系统语言配置
 */
function get_system_lang()
{
	$lang = "zh-cn";
	return config("language.list.{$lang}");
}

/**
 * @title 获取系统语言配置
 */
function get_system_langs()
{
	$lang = "zh-cn";
	return config("lang.{$lang}");
}
