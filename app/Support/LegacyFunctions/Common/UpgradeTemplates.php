<?php

function unifyConfigOption()
{
	$gids = \App\Support\ThinkDbBridge::name("product_config_groups")->column("id");
	foreach ($gids as $gid) {
		$p_count = \App\Support\ThinkDbBridge::name("product_config_links")->where("gid", $gid)->count();
		if ($p_count == 0 || $p_count > 1) {
			\App\Support\ThinkDbBridge::name("product_config_groups")->where("id", $gid)->update(["global" => 1]);
		}
	}
	return true;
}

function updateMessageLink()
{
	$data = [["type" => 8, "title" => "发送验证码", "content" => "验证码{code}，勿泄漏于他人"], ["type" => "", "title" => "生成账单", "content" => "您好{name},您有一笔账单产生:账单号#{invoiceid},金额{total},请及时付款,以免账单失效。"], ["type" => 2, "title" => "账单支付", "content" => "您好{name},您有一笔账单产生:账单号#{invoiceid},金额{total},请及时付款,以免账单失效。"], ["type" => 3, "title" => "账单支付逾期", "content" => "您有一笔账单已过期,账单号{invoiceid},金额{total},请及时关注."], ["type" => 4, "title" => "提交工单", "content" => "您好,我们已经收到您提交的工单：{subject}.团队将火速处理您的问题.请耐心等待."], ["type" => 5, "title" => "工单回复", "content" => "您提交的工单{subject}有新的回复,请注意查收."], ["type" => 6, "title" => "产品暂停", "content" => "您好,您购买的产品{description}由于{description}的缘故,现已被暂停所有功能.如需恢复使用,请尽快处理."], ["type" => 7, "title" => "未支付账单", "content" => "您好,您已成功支付账单号#{invoiceid},账单金额{total}没有支付"], ["type" => 9, "title" => "登录短信提醒", "content" => "您好,您的账号{account}于{time}时间在以下{address}地址登录.如您未曾尝试登录,请立即更改登录密码,以防账号被盗."], ["type" => 10, "title" => "订单退款", "content" => "订单{order_id},金额{order_total_fee}已退款"], ["type" => 13, "title" => "订单支付提醒", "content" => "您的订单(编号{order_id})已经完成付款,付款金额为：{order_total_fee}"], ["type" => 14, "title" => "订单未付款提醒", "content" => "建议模板: 您购买的产品{product_name}(主机名{hostname})将于{product_end_time}到期.为了保证届时可以正常使用,请在产品到期之前先行续费"], ["type" => 15, "title" => "自动生成续费账单提醒", "content" => "您购买的产品{product_name}(主机名{hostname})将于{product_end_time}到期.为了保证届时可以正常使用,请在产品到期之前先行续费"], ["type" => 16, "title" => "第三次逾期提醒", "content" => "您在{product_first_time}订购的{product_name}产品(主机名：{hostname})支付尚未完成.暂时无法开通.为了避免订单过期,请您及时付款。"], ["type" => 17, "title" => "第二次逾期提醒", "content" => "您在{product_first_time}订购的{product_name}产品(主机名：{hostname})支付尚未完成.暂时无法开通.为了避免订单过期,请您及时付款。"], ["type" => 18, "title" => "第一次逾期提醒", "content" => "您在{product_first_time}订购的{product_name}产品(主机名：{hostname})支付尚未完成.暂时无法开通.为了避免订单过期,请您及时付款。"], ["type" => 19, "title" => "下单提醒", "content" => "您已成功下单{product_name}产品,为期{product_binlly_cycle}.请及时付款,以免订单失效.以下为账单信息产品名称:{product_name}产品单价:{product_price}付款周期:{product_binlly_cycle}订单创建时间:{order_create_time}"], ["type" => 24, "title" => "产品开通提醒", "content" => "您购买的产品{product_name}现已开通,感谢使用!ip地址:{product_mainip},操作系统用户名:{product_user},操作系统密码:{product_passwd},操作系统:{product_dcimbms_os},其他附加ip地址:{product_addonip},购买时间:{product_first_time},到期时间:{product_end_time},付款周期:{product_binlly_cycle}"], ["type" => 26, "title" => "未续期产品删除提醒", "content" => "您购买的产品{product_name}({hostname})由于未能在指定时间内续费,已于{product_terminate_time}自动删除.对因此而造成的不便我们表示歉意,希望您可以选择我们的其它产品."], ["type" => 27, "title" => "续费成功提醒", "content" => "您购买的产品({product_name})现已续费成功,服务将持续至{product_end_time}.感谢您对我们的信赖!"], ["type" => "", "title" => "工单关闭提醒", "content" => "您在{ticket_createtime}提交的工单{ticketnumber_tickettitle}由于长时间未获回复,已于{ticket_reply_time}自动关闭."], ["type" => 31, "title" => "工单开通提醒", "content" => "我们已经收到您在{ticket_createtime}(时间)提交的工单:({ticketnumber_tickettitle}).团队将火速处理您的问题.请耐心等待."], ["type" => 32, "title" => "绑定提醒", "content" => "您的账号{username}与此{epw_type}:({epw_account})已成功进行绑定.如有疑问,请联系客服."], ["type" => 33, "title" => "注册成功", "content" => "您已成功注册{system_companyname}账号,感谢您的使用.请完善账号个人信息并妥善保管.切勿向他人透漏登录密码!"]];
	$id = \App\Support\ThinkDbBridge::name("message_template")->field("id")->where("sms_operator", "smsbao")->find();
	if (empty($id)) {
		foreach ($data as $k => $v) {
			$dd = ["title" => $v["title"], "content" => $v["content"], "sms_operator" => "smsbao", "remark" => $v["title"], "status" => 2, "template_id" => "", "range_type" => 0];
			$idd = \App\Support\ThinkDbBridge::name("message_template")->insertGetId($dd);
			if (!empty($v["type"])) {
				$dds = ["sms_temp_id" => $idd, "type" => $v["type"], "sms_operator" => "smsbao", "is_use" => 1, "range_type" => 0];
				\App\Support\ThinkDbBridge::name("message_template_link")->insertGetId($dds);
			}
		}
	}
	return true;
}

function replaceEmailTpl($table_name = "email_tpl_replace")
{
	try {
		return \App\Support\ThinkDbBridge::transaction(function () use($table_name) {
			$replace_model = \App\Support\ThinkDbBridge::name($table_name)->where("custom", 0)->select()->toArray();
			$ratio_model = \Illuminate\Support\Facades\Schema::hasTable("email_templates_ratio")
				? \App\Support\ThinkDbBridge::name("email_templates_ratio")->where("custom", 0)->select()->toArray()
				: [];
			$model = \App\Support\ThinkDbBridge::name("email_templates")->where("custom", 0)->select()->toArray();
			$arr = ["replace_model", "ratio_model", "model"];
			foreach ($arr as $val) {
				if (!empty(${$val})) {
					${$val} = array_column(${$val}, null, "id");
				}
			}
			foreach ($model as $k => $v) {
				if (isset($ratio_model[$k]) && $v["message"] == $ratio_model[$k]["message"]) {
					isset($replace_model[$k]) && \App\Support\ThinkDbBridge::name("email_templates")->where("id", $k)->update(["message" => $replace_model[$k]["message"]]);
					continue;
				}
				foreach ($replace_model as $r_key => $val) {
					if ($val["name"] == $v["name"] && $val["name_en"] == $v["name_en"]) {
						if ($val["message"] == $v["message"]) {
							break;
						}
						\App\Support\ThinkDbBridge::name("email_templates")->where("id", $k)->update(["message" => $val["message"]]);
						break;
					}
				}
			}
			return true;
		});
	} catch (Throwable $e) {
		return false;
	}
}

function updateSmsConfig()
{
	if (configuration("sms_operator_global") == "update") {
		updateconfiguration("sms_operator_global", configuration("sms_operator"));
	}
}

function upgradeSmsTemplate(): array
{
	$data = ["resume_use", "realname_pass_remind", "binding_remind"];
	$now_sms_plugin = configuration("sms_operator");
	if (empty($now_sms_plugin)) {
		return [];
	}
	$plugin_class = cmf_get_plugin_class_shd($now_sms_plugin, "sms");
	if (!class_exists($plugin_class)) {
		throw new \RuntimeException("Configured SMS plugin is unavailable.");
	}
	$plugin = new $plugin_class();
	$data_install = $plugin->install();
	if (!is_array($data_install)) {
		throw new \RuntimeException("The SMS plugin returned invalid template definitions.");
	}
	$message_template_type = config("message_template_type");
	$message_template_type = array_column($message_template_type, "id", "name");
	if (is_array($message_template_type)) {
		foreach ($data_install as $k => $vi) {
			if (!in_array($vi["name"], $data)) {
				continue;
			}
			$message_template_typeid = $message_template_type[$vi["name"]];
			if (!empty($message_template_typeid)) {
				$data_install[$k]["id"] = $message_template_typeid;
			}
		}
	}
	$methods_global = false;
	$methods = get_class_methods($plugin_class);
	foreach ($methods as $m) {
		if (strpos($m, "GlobalTemplate") !== false || $m == "sendGlobalSms") {
			$methods_global = true;
			break;
		}
	}
	$ids = [];
	foreach ($data_install as $v) {
		$check = \App\Support\ThinkDbBridge::name("message_template")->where("sms_operator", $now_sms_plugin)->where("title", $v["type"])->value("id");
		if ($check) {
			continue;
		}
		$range_type = !empty($v["range_type"]) ? 1 : 0;
		$message_template["range_type"] = $range_type;
		$message_template["title"] = $v["type"];
		$message_template["content"] = $v["var"];
		$message_template["sms_operator"] = $now_sms_plugin;
		$message_template["remark"] = $v["type"];
		$message_template["template_id"] = $v["template_id"] ?? "";
		$message_template["status"] = 0;
		$message_template["create_time"] = time();
		$message_template["update_time"] = time();
		$message_template_link["type"] = $v["id"];
		$message_template_link["range_type"] = $range_type;
		$message_template_link["sms_operator"] = $now_sms_plugin;
		$message_template_link["is_use"] = 1;
		$sms_temp_id = \App\Support\ThinkDbBridge::name("message_template")->insertGetId($message_template);
		$message_template_link["sms_temp_id"] = $sms_temp_id;
		\App\Support\ThinkDbBridge::name("message_template_link")->insertGetId($message_template_link);
		array_push($ids, $sms_temp_id);
		if ($methods_global === true) {
			$message_template["range_type"] = 1;
			$sms_temp_id_global = \App\Support\ThinkDbBridge::name("message_template")->insertGetId($message_template);
			$message_template_link["sms_temp_id"] = $sms_temp_id_global;
			$message_template_link["range_type"] = 1;
			\App\Support\ThinkDbBridge::name("message_template_link")->insertGetId($message_template_link);
			array_push($ids, $sms_temp_id_global);
		}
		$message_template = $message_template_link = [];
	}
	return $ids;
}

function upgradeEmilTemplate()
{
	$data = [["name" => "解除暂停提醒(用户)", "name_en" => "Resume_Use", "type" => "product", "custom" => 0, "subject" => "[{SYSTEM_COMPANYNAME}]解除暂停成功，谢谢支持", "message" => "&lt;!DOCTYPE html&gt;
                        &lt;html&gt;
                        &lt;head&gt;
                        &lt;/head&gt;
                        &lt;body&gt;
                        &lt;p&gt;&amp;nbsp;&lt;/p&gt;
                        &lt;div class=&quot;logo_top&quot; style=&quot;padding: 20px 0px;&quot;&gt;&lt;img style=&quot;display: block; width: auto; margin: 0px auto;&quot; src=&quot;{SYSTEM_EMAIL_LOGO_URL}&quot; alt=&quot;&quot; /&gt;&lt;/div&gt;
                        &lt;div class=&quot;card&quot; style=&quot;width: 650px; margin: 0px auto; font-size: 0.8rem; line-height: 22px; padding: 40px 50px; box-sizing: border-box;&quot;&gt;
                        &lt;h2 style=&quot;text-align: center;&quot;&gt;{SYSTEM_COMPANYNAME}[{SYSTEM_COMPANYNAME}]续费成功，谢谢支持&lt;/h2&gt;
                        &lt;br /&gt;&lt;strong&gt;尊敬的用户{USERNAME}&lt;/strong&gt;&lt;br /&gt;&lt;br /&gt;&lt;span style=&quot;margin: 0; padding: 0; display: inline-block; margin-top: 55px;&quot;&gt;您拥有的产品&lt;span style=&quot;font-size: 12.8px;&quot;&gt;（{PRODUCT_NAME}）&lt;/span&gt;现已解除暂停恢复正常使用,感谢您的支持!&lt;/span&gt;&lt;span style=&quot;margin: 0; padding: 0; display: inline-block; margin-top: 60px;&quot;&gt;感谢您对我们的信赖！&lt;/span&gt;&lt;/div&gt;
                        &lt;div class=&quot;card&quot; style=&quot;width: 650px; margin: 0px auto; font-size: 0.8rem; line-height: 22px; padding: 40px 50px; box-sizing: border-box;&quot;&gt;&lt;br /&gt;&lt;span style=&quot;margin: 0; padding: 0; color: #303133; font-family: &#039;Alibaba PuHuiTi&#039;; font-size: 16px;&quot;&gt;&amp;nbsp;&lt;/span&gt;&amp;nbsp;&lt;span style=&quot;margin: 0; padding: 0; display: inline-block; width: 100%; text-align: right;&quot;&gt;&lt;strong&gt;{SYSTEM_COMPANYNAME}&lt;/strong&gt;&lt;/span&gt;&lt;span style=&quot;margin: 0; padding: 0; margin-top: 20px; display: inline-block; width: 100%; text-align: right;&quot;&gt;{SEND_TIME}&lt;/span&gt;&lt;/div&gt;
                        &lt;ul class=&quot;banquan&quot; style=&quot;display: flex; justify-content: center; flex-wrap: nowrap; color: #b7b8b9; font-size: 0.4rem; padding: 20px 0px; margin: 0px;&quot;&gt;
                        &lt;li style=&quot;list-style: none;&quot;&gt;{SYSTEM_COMPANYNAME}&lt;/li&gt;
                        &lt;/ul&gt;
                        &lt;/body&gt;
                        &lt;/html&gt;"]];
	foreach ($data as $v) {
		$isname = \App\Support\ThinkDbBridge::name("email_templates")->where("name_en", $v["name_en"])->find();
		if (!empty($isname)) {
			continue;
		}
		$newtemplate["name"] = $v["name"];
		$newtemplate["name_en"] = $v["name_en"];
		$newtemplate["type"] = $v["type"];
		$newtemplate["custom"] = $v["custom"];
		$newtemplate["subject"] = $v["subject"];
		$newtemplate["message"] = $v["message"];
		$newtemplate["create_time"] = time();
		$newtemplate["language"] = "";
		\App\Support\ThinkDbBridge::name("email_templates")->insertGetId($newtemplate);
		$allowedlanguage = get_language_list();
		$langs = \App\Support\ThinkDbBridge::name("email_templates")->field("language")->group("language")->select();
		if (!empty($langs)) {
			foreach ($langs as $key => $lang) {
				if (in_array($lang["language"], $allowedlanguage)) {
					$newtemplate["language"] = $lang["language"];
					\App\Support\ThinkDbBridge::name("email_templates")->insertGetId($newtemplate);
				}
			}
		}
	}
	return true;
}

function editEmailTplCompanName()
{
	$str = "{SYSTEM_COMPANYNAME}[{SYSTEM_COMPANYNAME}]";
	$data = \App\Support\ThinkDbBridge::name("email_templates")->cursor();
	foreach ($data as $key => $val) {
		if (strpos($val["message"], $str) === false) {
			continue;
		}
		$val["message"] = str_replace($str, "[{SYSTEM_COMPANYNAME}]", $val["message"]);
		\App\Support\ThinkDbBridge::name("email_templates")->where("id", $val["id"])->update(["message" => $val["message"]]);
	}
	return true;
}

function emailSmtpInstall()
{
	$pluginName = "Smtp";
	$type_dir = $module = "mail";
	$class = cmf_get_plugin_class_shd($pluginName, $type_dir);
	if (!class_exists($class)) {
		return false;
	}
	$pluginModel = new \app\admin\model\PluginModel();
	$pluginCount = $pluginModel->where("name", $pluginName)->where("module", $type_dir)->count();
	if ($pluginCount > 0) {
		return false;
	}
	$plugin = new $class();
	$info = $plugin->info;
	if (!$info || !$plugin->checkInfo()) {
		return false;
	}
	$info["module"] = ($info["module"] ?? "") ?: $module;
	$installSuccess = $plugin->install();
	if (!$installSuccess) {
		return false;
	}
	$methods = get_class_methods($plugin);
	foreach ($methods as $methodKey => $method) {
		$methods[$methodKey] = cmf_parse_name($method);
	}
	updateconfiguration("email_operator", strtolower($pluginName));
	$systemHooks = $pluginModel->getHooks(true);
	$pluginHooks = array_intersect($systemHooks, $methods);
	$info["hooks"] = implode(",", $pluginHooks);
	if (!empty($plugin->hasAdmin)) {
		$info["has_admin"] = 1;
	} else {
		$info["has_admin"] = 0;
	}
	$info["config"] = $plugin->getConfig();
	$info["config"]["charset"] = configuration("email_charset");
	$info["config"]["port"] = configuration("email_port");
	$info["config"]["host"] = configuration("email_host");
	$info["config"]["username"] = configuration("email_username");
	$info["config"]["password"] = aespassworddecode(configuration("email_password"));
	$info["config"]["smtpsecure"] = configuration("email_smtpsecure");
	$info["config"]["fromname"] = configuration("email_fromname");
	$info["config"]["systememail"] = configuration("email_systememail");
	$info["config"] = json_encode($info["config"]);
	$info["status"] = configuration("shd_allow_email_send");
	$pluginModel->data($info)->allowField(true)->save();
	updateconfiguration("shd_allow_email_send", 1);
	foreach ($pluginHooks as $pluginHook) {
		\App\Support\ThinkDbBridge::name("hook_plugin")->insert(["hook" => $pluginHook, "plugin" => $pluginName, "status" => 1, "module" => $module]);
	}
	\think\facade\Cache::clear("init_hook_plugins");
	\think\facade\Cache::clear("init_hook_plugins_system_hook_plugins");
	$menuClientarea = $pluginModel->menuClientarea($pluginName, $module);
	if (!$menuClientarea) {
		return false;
	}
	return true;
}

/**
 * 替换邮件模板中查看订单详情
 * @return mixed
 */
function editEmailTplNullLink()
{
	return \App\Support\ThinkDbBridge::transaction(function () {
		$str = "<span style=\"margin: 0; padding: 0; display: inline-block; margin-top: 55px;\">查看订单详情：<span style=\"color: blue;\">链接</span></span>";
		$str = htmlspecialchars($str);
		$data = \App\Support\ThinkDbBridge::name("email_templates")->whereLike("message", "%" . $str . "%")->cursor();
		foreach ($data as $key => $val) {
			if (strpos($val["message"], $str) === false) {
				continue;
			}
			$val["message"] = str_replace($str, "", $val["message"]);
			\App\Support\ThinkDbBridge::name("email_templates")->where("id", $val["id"])->update(["message" => $val["message"]]);
		}
		return true;
	});
}

function smsReplaceParam()
{
	$template = \App\Support\ThinkDbBridge::name("message_template_link")->field("mt.*")->alias("mtl")->leftJoin("message_template mt", "mt.id = mtl.sms_temp_id")->where("mtl.type", 8)->select()->toArray();
	foreach ($template as $v) {
		if (strpos($v["content"], "username") !== false) {
			$v["content"] = substr($v["content"], strpos($v["content"], "，") + 3);
			$type = $v["sms_operator"];
			$sms["config"] = pluginconfig(ucfirst($type), "sms");
			$sms["template_id"] = $v["template_id"];
			$sms["title"] = $v["title"];
			$sms["content"] = $v["content"];
			$sms["remark"] = $v["remark"];
			$param["content"] = $v["content"];
			if (!empty($v["template_id"]) && $v["status"] == 2) {
				if ($v["range_type"] == 0) {
					$putTemplate = "putCnTemplate";
				} elseif ($v["range_type"] == 1) {
					$putTemplate = "putGlobalTemplate";
				}
				$result = zjmfhook(ucfirst($type), "sms", $sms, $putTemplate);
				$param["status"] = 2;
				$res = \App\Support\ThinkDbBridge::name("message_template")->where("id", $v["id"])->update($param);
			} else {
				$res = \App\Support\ThinkDbBridge::name("message_template")->where("id", $v["id"])->update($param);
			}
		}
	}
}
