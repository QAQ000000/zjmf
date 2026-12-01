<?php

namespace App\Http\Controllers\Admin;

class ViewController extends ViewAdminBaseController
{
	public function index(\think\Request $request)
	{
		$template = $request->html ?: "index";
		return $this->webview($template, [
			"viewName" => $template,
			"Themes" => cmf_get_root() . "/" . adminAddress() . "/themes/" . adminTheme(),
		]);
	}

	public function webview($tplName, $data)
	{
		return $this->view($tplName, $data);
	}
}
