<?php

namespace App\Http\Controllers\Admin;

use App\Services\Security\AlternativeLoginPolicy;
use App\Services\Security\LoginPlugins;
use App\Services\Settings\ConfigurationStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * @title 后台设置三方登录
 * @description 三方登录接口说明
 */
class OauthController extends AdminBaseController
{
	private $modules = "oauth";
	public string $domain = "";
	public function __construct()
	{
		$this->domain = (string) (configuration("domain") ?? "");
	}
	/**
	 * @title 所有三方登录
	 * @description 接口说明:所有三方登录
	 * 时间 2020/11/30
	 * @author xionglingyuan
	 * @url /admin/oauth
	 * @method GET
	 * @return .id:id
	 * @return .status:'状态;1开启;0禁用,3未安装',
	 * @return .name:'插件标识名,英文字母(惟一)',
	 * @return .title:名称
	 * @return .description:描述
	 * @return .module:所属模块	 
	 * @return .img:图片	 
	 */
	public function listing()
	{
		$this->authorizeSettings(__FUNCTION__);
		$passkey = $this->modules === 'oauth' ? $this->passkey() : null;
		$oauth = array_map("basename", glob(plugin_root() . "{$this->modules}/*", GLOB_ONLYDIR));
		$oauth2 = array_map("basename", glob(WEB_ROOT . "plugins/{$this->modules}/*", GLOB_ONLYDIR));
		$oauth = array_unique(array_merge($oauth, $oauth2));
		$plugins = [];
		if (empty($oauth)) {
			return jsonrule(["data" => $passkey ? [$passkey] : [], "status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
		}
		$list = \App\Support\ThinkDbBridge::name("plugin")->where(["module" => $this->modules])->order("order", "asc")->select();
		foreach ($list as $plugin) {
			$plugins[$plugin["name"]] = $plugin;
			$plugins[$plugin["name"]]["dirName"] = $plugin["name"];
			$plugins[$plugin["name"]]["name"] = $plugin["title"];
		}
		foreach ($oauth as $k => $pluginDir) {
			$class = LoginPlugins::driverClass($pluginDir);
			if ($class === null) {
				unset($oauth[$k]);
				continue;
			}
			$obj = new $class();
			$meta = $obj->meta();
			if (!isset($plugins[$pluginDir])) {
				$plugins[$pluginDir] = $meta;
				$plugins[$pluginDir]["module"] = $this->modules;
				if ($plugins[$pluginDir]) {
					$plugins[$pluginDir]["status"] = 3;
					$plugins[$pluginDir]["title"] = $plugins[$pluginDir]["name"];
					$plugins[$pluginDir]["dirName"] = $pluginDir;
				}
			}
			$plugins[$pluginDir]["url"] = $meta["logo_url"];
		}
		$pluginsa = [];
		foreach ($plugins as $v) {
			if (!in_array($v["dirName"], $oauth, true)) {
				continue;
			}
			$root = in_array($v["dirName"], $oauth2, true) ? WEB_ROOT . 'plugins/' : plugin_root();
			$logo = $root . "{$this->modules}/{$v["dirName"]}/{$v["url"]}";
			if (is_file($logo)) {
				$v["img"] = stripos($logo, ".svg") === false
					? "<img width=30 height=30 src=\"" . base64EncodeImage($logo) . "\" />"
					: file_get_contents($logo);
			}
			unset($v["url"], $v["logo_url"], $v["config"]);
			$pluginsa[] = $v;
		}
		if ($passkey) {
			$pluginsa[] = $passkey;
		}
		return jsonrule(["data" => $pluginsa, "status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
	}
	/**
	 * @title 激活三方登录
	 * @description 接口说明:激活三方登录
	 * 时间 2020/11/30
	 * @author xionglingyuan
	 * @url /admin/oauth/active
	 * @method POST
	 * @param .name:dirName type:string require:1 default: other: desc:三方登录模块目录名称
	 */
	public function active(\think\Request $request)
	{
		$this->authorizeSettings(__FUNCTION__);
		$dirName = $this->providerName($request);
		if ($dirName === null || $dirName === 'passkey') {
			return jsonrule(["status" => 400, "msg" => lang("ILLEGAL_PARAM")]);
		}
		$class = LoginPlugins::driverClass($dirName);
		if ($class === null) {
			return jsonrule(["msg" => "三方登录{$dirName}不存在", "status" => 400]);
		}
		$installed = \App\Support\ThinkDbBridge::name("plugin")->where(["name" => $dirName, "module" => $this->modules])->find();
		if ($installed) {
			$title = $installed["title"] ?: $dirName;
			active_log("三方登录{$title}卸载成功");
			\App\Support\ThinkDbBridge::name("plugin")->where(["name" => $dirName, "module" => $this->modules])->delete();
			return jsonrule(["msg" => $title . "卸载成功", "status" => 200]);
		}
		$plugin = new $class();
		$methods = get_class_methods($plugin);
		$pluginName = $dirName;
		if (in_array(lcfirst($pluginName) . "idcsmartauthorize", $methods) || in_array($pluginName . "idcsmartauthorize", $methods)) {
			$res = pluginIdcsmartauthorize($pluginName);
			if ($res["status"] != 200) {
				return jsonrule($res);
			}
		}
		$meta = $plugin->meta();
		if (!$meta["name"]) {
			return jsonrule(["msg" => $meta["title"] . "信息缺失", "status" => 400]);
		}
		$plugin = ["status" => 1, "create_time" => time(), "name" => $dirName, "title" => $meta["name"], "description" => $meta["description"], "url" => $meta["logo_url"] ? $meta["logo_url"] : "", "author" => $meta["author"], "version" => $meta["version"] ?? 0, "config" => "", "module" => $this->modules];
		$sub_id = \App\Support\ThinkDbBridge::name("plugin")->insert($plugin);
		active_log("三方登录{$meta["name"]}激活成功");
		return jsonrule(["msg" => $meta["name"] . "激活成功", "status" => 200]);
	}
	/**
	 * @title 三方登录接口配置信息
	 * @description 接口说明:三方登录接口配置信息，返回在程序中自定义的配置项
	 * 时间 2020/11/30
	 * @author xionglingyuan
	 * @url /admin/oauth/config
	 * @method GET
	 */
	public function config(\think\Request $request)
	{
		$this->authorizeSettings(__FUNCTION__);
		$plugins = [];
		$loginPlugins = app(LoginPlugins::class);
		$pluginDbAll = \App\Support\ThinkDbBridge::name("plugin")->where(["module" => $this->modules])->select();
		foreach ($pluginDbAll as $pluginDbk => $pluginDb) {
			$configDb = json_decode($pluginDb["config"] ?? "", true);
			$configDb = is_array($configDb) ? $configDb : [];
			$class = LoginPlugins::driverClass($pluginDb["name"]);
			if ($class === null) {
				unset($pluginDbAll[$pluginDbk]);
				continue;
			}
			$obj = new $class();
			$config = $obj->config();
			$plugins[$pluginDbk]["dirName"] = $pluginDb["name"];
			$plugins[$pluginDbk]["name"] = $pluginDb["title"];
			$plugins[$pluginDbk]["status"] = $pluginDb["status"];
			$plugins[$pluginDbk]['admin_supported'] = $loginPlugins->supportsAdmin($pluginDb['name']);
			$plugins[$pluginDbk]['admin_login_enabled'] = (int) (($configDb[LoginPlugins::ADMIN_ENABLED] ?? null) === 1);
			$plugins[$pluginDbk]["config"] = [];
			$plugins[$pluginDbk]["callback_url"] = "回调地址：" . $this->domain . "/oauth/callback/{$pluginDb["name"]}";
			foreach ($config as $k => $v) {
				$plugins[$pluginDbk]["config"][$k]["value"] = $configDb[$v["name"]] ?? "";
				$plugins[$pluginDbk]["config"][$k]["type"] = $v["type"];
				$plugins[$pluginDbk]["config"][$k]["name"] = $v["name"];
				$plugins[$pluginDbk]["config"][$k]["desc"] = $v["desc"];
				if (isset($v["options"])) {
					$plugins[$pluginDbk]["config"][$k]["options"] = $v["options"];
				}
			}
		}
		if ($this->modules === 'oauth') {
			$passkey = $this->passkey();
			$passkey['config'] = [];
			foreach (['client_passkey_login', 'admin_passkey_login'] as $key) {
				$passkey['config'][AlternativeLoginPolicy::FIELDS[$key]] = [
					'name' => $key, 'type' => 'switch', 'value' => $passkey[$key],
				];
			}
			$plugins[] = $passkey;
		}
		return jsonrule(["data" => array_values($plugins), "status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
	}
	/**
	 * @title 保存三方登录接口参数
	 * @description 接口说明:保存三方登录接口参数
	 * 时间 2020/11/30
	 * @author xionglingyuan
	 * @url /admin/oauth/config_post
	 * @method POST
	 * @param .name:dirName type:string require:1 default: other: desc:三方登录名称
	 * @param .name:app[] type:array require:1 default: other: desc:三方登录接口参数一维数组，接口配置都提交过来
	 */
	public function configSave(\think\Request $request)
	{
		$this->authorizeSettings(__FUNCTION__);
		$dirName = $this->providerName($request);
		if ($dirName === null) {
			return jsonrule(["status" => 400, "msg" => lang("ILLEGAL_PARAM")]);
		}
		if ($dirName === 'passkey') {
			return $this->savePasskey($request->param('app'));
		}
		$config = $request->param('app', []);
		$adminFlag = $request->param('admin_login_enabled');
		if (!is_array($config) || !in_array($adminFlag, [null, 0, 1, '0', '1'], true)) {
			return jsonrule(["status" => 400, "msg" => lang("ILLEGAL_PARAM")]);
		}
		unset($config[LoginPlugins::ADMIN_ENABLED]);
		$class = LoginPlugins::driverClass($dirName);
		if ($class === null) {
			return jsonrule(["status" => 400, "msg" => "三方登录{$dirName}不存在"]);
		}
		$methods = get_class_methods($class);
		if (in_array(lcfirst($dirName) . "idcsmartauthorize", $methods) || in_array($dirName . "idcsmartauthorize", $methods)) {
			$res = pluginIdcsmartauthorize($dirName);
			if ($res["status"] != 200) {
				return jsonrule($res);
			}
		}
		$loginPlugins = app(LoginPlugins::class);
		if ((int) $adminFlag === 1 && !$loginPlugins->complete($dirName, $config)) {
			return jsonrule(["status" => 400, "msg" => "请配置完整的第三方登录凭据"]);
		}
		$saved = DB::transaction(function () use ($dirName, $config, $adminFlag, $loginPlugins) {
			$row = DB::table('plugin')->where('module', $this->modules)->where('name', $dirName)->lockForUpdate()->first(['id', 'config']);
			if (!$row) {
				return false;
			}
			$stored = json_decode($row->config ?? '', true);
			$enabled = $adminFlag === null ? ($stored[LoginPlugins::ADMIN_ENABLED] ?? null) === 1 : (int) $adminFlag === 1;
			if ($enabled && $loginPlugins->complete($dirName, $config)) {
				$config[LoginPlugins::ADMIN_ENABLED] = 1;
			}
			DB::table('plugin')->where('id', $row->id)->update(['config' => $config ? json_encode($config, JSON_THROW_ON_ERROR) : '']);
			return true;
		});
		if (!$saved) {
			return jsonrule(["msg" => "三方登录{$dirName}未激活", "status" => 400]);
		}
		active_log("三方登录{$dirName}接口参数保存成功");
		return jsonrule(["msg" => "三方登录{$dirName}接口参数保存成功", "status" => 200]);
	}
	/**
	 * @title 停用
	 * @description 接口说明:停用三方登录接口
	 * 时间 2020/11/30
	 * @author xionglingyuan
	 * @url /admin/oauth/suspend
	 * @method POST
	 * @param .name:dirName type:string require:1 default: other: desc:三方登录名称
	 */
	public function suspend(\think\Request $request)
	{
		$this->authorizeSettings(__FUNCTION__);
		$dirName = $this->providerName($request);
		if ($dirName === null || $dirName === 'passkey') {
			return jsonrule(["status" => 400, "msg" => lang("ILLEGAL_PARAM")]);
		}
		if (LoginPlugins::driverClass($dirName) === null) {
			return jsonrule(["msg" => "三方登录{$dirName}不存在", "status" => 400]);
		}
		$pluginDb = \App\Support\ThinkDbBridge::name("plugin")->where(["module" => $this->modules, "name" => $dirName])->field("id,status")->find();
		if (!$pluginDb) {
			return jsonrule(["msg" => "三方登录{$dirName}未激活", "status" => 400]);
		}
		if ($pluginDb["status"] == 1) {
			$update = ["status" => 0];
			$info = "三方登录{$dirName}接口暂停成功";
		} else {
			$info = "三方登录{$dirName}接口开启成功";
			$update = ["status" => 1];
		}
		\App\Support\ThinkDbBridge::name("plugin")->where(["module" => $this->modules, "name" => $dirName])->update($update);
		active_log($info);
		return jsonrule(["msg" => $info, "status" => 200]);
	}

	private function authorizeSettings(string $action): void
	{
		$adminId = (int) request()->attributes->get('admin_id');
		if (!cmf_auth_check($adminId, 'app\\admin\\controller\\oauthcontroller::' . $action)) {
			throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json(["status" => 401, "msg" => "您没有访问此页面的权限"]));
		}
	}

	private function providerName(\think\Request $request): ?string
	{
		$name = $request->param('dirName');
		$name = is_string($name) ? trim($name) : '';
		return preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/', $name) ? $name : null;
	}

	private function passkey(): array
	{
		$policy = app(AlternativeLoginPolicy::class)->values();
		return [
			'builtin' => true, 'dirName' => 'passkey', 'name' => 'Passkey',
			'client_passkey_login' => $policy['client_passkey_login'],
			'admin_passkey_login' => $policy['admin_passkey_login'],
			'status' => max($policy['client_passkey_login'], $policy['admin_passkey_login']),
		];
	}

	private function savePasskey(mixed $input)
	{
		$values = Validator::make(['app' => $input], [
			'app' => 'required|array:client_passkey_login,admin_passkey_login',
			'app.client_passkey_login' => 'required|integer|in:0,1',
			'app.admin_passkey_login' => 'required|integer|in:0,1',
		]);
		if ($values->fails()) {
			return jsonrule(["status" => 400, "msg" => lang("ILLEGAL_PARAM")]);
		}
		app(ConfigurationStore::class)->save($values->validated()['app']);
		active_log('修改 Passkey 登录设置');
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
	}
}
