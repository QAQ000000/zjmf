<?php

namespace App\Http\Controllers\Admin;

class ViewAdminController extends ViewAdminBaseController
{
	public function index(\think\Request $request)
	{
		$data["Title"] = "首页";
		return $this->view("index", $data);
	}
}