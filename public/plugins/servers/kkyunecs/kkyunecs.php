<?php

use app\common\logic\Currencies;

require_once "tools/Aes.php";
require_once "tools/Sign.php";
require_once "tools/Curl.php";
require_once "tools/EcsConstant.php";

/**
 * 服务器模块
 * @return string[]
 */
function kkyunecs_MetaData()
{
    // 展示在服务器模块
	return ["DisplayName" => "kkecs", "APIVersion" => "1.0.6", "HelpDoc" => ""];
}

/**
 * 针对每个产品的配置
 * @return string[][]
 */
function kkyunecs_ConfigOptions()
{
	return [
		["type" => "text", "name" => "region_id", "description" => "*地域ID(必填)", "default" => "1", "key" => "region_id"],
		["type" => "text", "name" => "zone_id", "description" => "*可用区ID(必填)", "default" => "1", "key" => "zone_id"],
		["type" => "text", "name" => "line_id", "description" => "*线路ID(必填)", "key" => "line_id"],
		["type" => "text", "name" => "cpu_model_id", "description" => "*机型ID(必填)", "key" => "cpu_model_id"],
		["type" => "text", "name" => "net_type_id", "description" => "*网络类型ID(必填)", "key" => "net_type_id"],
		["type" => "text", "name" => "cpu_num", "description" => "*CPU核数(必填)", "key" => "cpu_num"],
		["type" => "text", "name" => "memory", "description" => "*内存(必填)", "key" => "memory"],
		["type" => "text", "name" => "bandwidth", "description" => "*带宽(必填)", "key" => "bandwidth"],
		["type" => "text", "name" => "protect", "description" => "*防护值(必填)", "key" => "protect"],
		["type" => "text", "name" => "system_id", "description" => "*镜像(必填)", "key" => "system_id"],
		["type" => "text", "name" => "system_disk_data", "description" => "*系统盘(必填)", "key" => "system_disk_data"],
		["type" => "text", "name" => "data_disks_data", "description" => "*数据盘(必填)", "key" => "data_disks_data"],
	];
}

/**
 * 通用接口连通性测试
 * @param array $params
 * @return mixed
 */
function kkyunecs_TestLink($params)
{
    $header = ["Content-Type" => "application/json; charset=utf-8", "Identity" => $params["server_username"]];
    $url    = $params["server_host"] . "/api/v1/region/list";
    $args   = Sign::BuildRequestArgs([], $params["server_password"]);
    $res    = kkyunecs_Curl($url, $args, $header);
    if (isset($res["code"]) && $res["code"] == 200) {
        $result["status"]                = 200;
        $result["data"]["server_status"] = 1;
    } else {
        $result["status"]                = 200;
        $result["data"]["server_status"] = 0;
        $result["data"]["msg"]           = $res["msg"] ?? "未知错误";
    }
    return $result;
}

/**
 * 开通产品
 * @param $params
 * @return array
 * @author hyr
 * @copyright https://www.kkidc.com 2024
 * @version 1.0
 * @modified at 2024/6/21 11:41
 */
function kkyunecs_CreateAccount($params)
{

    $vserverid = kkyunecs_GetInstanceID($params);
    if (!empty($vserverid)) {
        return "已开通,不能重复开通";
    }
    $header   = ["Content-Type" => "application/json; charset=utf-8", "Identity" => $params["server_username"]];
    $url      = $params["server_host"] . "/api/v1/buy";
    $pey_type = json_decode($params['pay_type'], true);
    $sDisk    = [
        'type' => "SSD",
        'size' => (int)$params['configoptions']['system_disk_data'],
    ];
    $dDisk = [];
    if (!empty($params['configoptions']['data_disks_data'])) {
        $dDisk = [
            [
                'type' => "SSD",
                'size' => (int)$params['configoptions']['data_disks_data'],
            ],
        ];
    }
    // 购买时长
    if ($params["billingcycle"] == "monthly") {
        $duration = "1";
    } elseif ($params["billingcycle"] == "quarterly") {
        $duration = "3";
    } elseif ($params["billingcycle"] == "semiannually") {
        $duration = "6";
    } elseif ($params["billingcycle"] == "annually") {
        $duration = "12";
    } elseif ($params["billingcycle"] == "biennially") {
        $duration = "24";
    } elseif ($params["billingcycle"] == "triennially") {
        $duration = "36";
    } elseif ($params["billingcycle"] == "fourly") {
        $duration = "48";
    } elseif ($params["billingcycle"] == "fively") {
        $duration = "60";
    } elseif ($params["billingcycle"] == "ontrial") { // 试用
        $duration = "1";
        $try = "true";
    } else {
        $result["status"] = 'error';
        $result["msg"]    = "付款周期最多支持5年！";
        return $result;
    }

    // 生成token
    mt_srand(10000000 * (double)microtime());
    $chars = "abcdefghijklmnopqrstuvwxyz0123456789";
    for ($i = 0, $token = '', $lc = strlen($chars) - 1; $i < 64; $i++) {
        $token .= $chars[mt_rand(0, $lc)];
    }
    $param = [
        'region_id'        => (int)$params['configoptions']['region_id'], // 地域ID
        'zone_id'          => (int)$params['configoptions']['zone_id'],// 可用区ID
        'line_id'          => (int)$params['configoptions']['line_id'], // 线路ID
        'cpu_model_id'     => (int)$params['configoptions']['cpu_model_id'], // 机型ID
        'net_type_id'      => (int)$params['configoptions']['net_type_id'], // 网络类型ID
        'cpu_num'          => (int)$params['configoptions']['cpu_num'], // CPU核数
        'memory'           => (int)$params['configoptions']['memory'], // 内存
        'bandwidth'        => (int)$params['configoptions']['bandwidth'], // 带宽
        'protect'          => (int)$params['configoptions']['protect'], // 防护
        'system_id'        => $params['configoptions']['system_id'], // 镜像ID
        'local_image_id'   => isset($params['configoptions']['local_image_id']) ? (int)$params['configoptions']['local_image_id'] : 0, // 本地镜像ID
        'system_disk_data' => json_encode($sDisk, 320), // 系统盘数据
        'data_disks_data'  => json_encode($dDisk, 320), // 数据盘数据
        'client_token'     => $token, // token
        'months'           => (int)$duration, // 购买月份
        'buy_num'          => 1, // 购买数量
        'add_type'         => EcsConstant::ADD_TYPE_MOFANG, // 添加类型-魔方
        'allocate_intranet_ip' => (int)($params['configoptions']['allocate_intranet_ip'] ?? 1), // 是否分配内网ip 默认分配
    ];

    // 新增自定义字段
    $customid = \think\Db::name("customfields")->where("type", "product")->where("relid", $params["productid"])->where("fieldname", "vserverid")->value("id");
    if (empty($customid)) {
        $customfields = ["type" => "product", "relid" => $params["productid"], "fieldname" => "vserverid", "fieldtype" => "text", "adminonly" => 1, "create_time" => time()];
        $customid = \think\Db::name("customfields")->insertGetId($customfields);
    }

    $args = Sign::BuildRequestArgs($param, $params["server_password"]);
    $res  = kkyunecs_Curl($url, $args, $header);
    if (isset($res["code"]) && $res["code"] == 200) {
        $result["status"]                = 200;
        $result["data"]["server_status"] = 1;
        $instance_id = $res["data"][0]??"";

        $exist = \think\Db::name("customfieldsvalues")->where("fieldid", $customid)->where("relid", $params["hostid"])->find();
        if (empty($exist)) {
            $data = ["fieldid" => $customid, "relid" => $params["hostid"], "value" => $instance_id, "create_time" => time()];
            \think\Db::name("customfieldsvalues")->insert($data);
        } else {
            \think\Db::name("customfieldsvalues")->where("id", $exist["id"])->update(["value" => $instance_id]);
        }
    } else {
        $result["status"]                = 'error';
        $result["data"]["server_status"] = 0;
        $result["data"]["msg"]           = $res["msg"] ?? "未知错误";
        $result["msg"]                   = $res["msg"] ?? "未知错误";
    }
    return $result;
}

/**
 * 监控图表
 * @return array
 */
//function kkyunecs_Chart(){
//	return [
//		'cpu'=>[
//			'title'=>'CPU 占用',
//		],
//		'ram'=>[
//			'title'=>'剩余内存',
//		],
//		'disk'=>[
//			'title'=>'磁盘读写',
//			'select'=>[
//				[
//					'name'=>'系统盘',
//					'value'=>'vda'
//				],
//				// [
//				// 	'name'=>'数据盘',
//				// 	'value'=>'vdb'
//				// ],
//				// 暂时注释了 因为好像雨云就给一个 -
//			]
//		],
//		'flow'=>[
//			'title'=>'网络流量'
//		],
//	];
//}

/**
 * 图表数据
 * @param $params
 * @return string[]
 */
function kkyunecs_ChartData($params){
	$vserverid = kkyunecs_GetInstanceID($params);
	if(empty($vserverid)){ return ['status'=>'error', 'msg'=>'数据获取失败']; }

	// 请求数据
	$start = $_GET["start"]/1000 ? $_GET["start"]/1000 : strtotime('-10 days');
	$end = $_GET["end"]/1000 ? $_GET["end"]/1000 : time();
	$url = $params["server_host"] . "/product/rcs/" . $vserverid . "/monitor/?start_date=".$start."&end_date=".$end;
	$header = ["Content-Type: application/json; charset=utf-8", "x-api-key: " . $params["server_password"]];
	$res = kkyunecs_Curl($url, null, 30, "GET", $header);

	// var_dump($res);
    if ($res['code'] == 200) {
        $result['status'] = 'success';
        $result['data']   = [];

        $data      = $res["data"]["Values"];
        $timeIndex = array_search("time", $res["data"]["Columns"]);
        usort($data, function ($a, $b) use ($timeIndex) {
            return $a[$timeIndex] - $b[$timeIndex];
        });

        // 获取cpu数据 - 我cpu烧了
        if ($params['chart']['type'] == 'cpu') {
            // 给前端传数据单位
            $result['data']['unit']       = '%';
            $result['data']['chart_type'] = 'line';
            $result['data']['list']       = [];
            $result['data']['label']      = ['CPU使用率(%)'];
            // 获取数据
            $cpuIndex = array_search("cpu", $res["data"]["Columns"]);
            foreach ($data as $dataInfo) {
                // 取得这坨的时间戳
                $timestamp = $dataInfo[$timeIndex];
                // 添加数据
                $result['data']['list'][0][] = [
                    'time'  => date('Y-m-d H:i:s', $timestamp),
                    'value' => round($dataInfo[$cpuIndex] * 1000) / 10
                ];
            }
        }

        // 获取硬盘io数据
        if ($params['chart']['type'] == 'disk') {
            // 给前端传数据单位
            $result['data']['unit']       = 'kb/s';
            $result['data']['chart_type'] = 'line';
            $result['data']['list']       = [];
            $result['data']['label']      = ['读取 (kb/s)', '写入 (kb/s)'];
            // 获取数据
            $writeIndex = array_search("diskwrite", $res["data"]["Columns"]);
            $readIndex  = array_search("diskread", $res["data"]["Columns"]);
            foreach ($data as $dataInfo) {
                // 取得这坨的时间戳
                $timestamp = $dataInfo[$timeIndex];
                // 添加数据
                $result['data']['list'][0][] = [
                    'time'  => date('Y-m-d H:i:s', $timestamp),
                    'value' => round($dataInfo[$readIndex] * 100 / 1024) / 100
                ];
                $result['data']['list'][1][] = [
                    'time'  => date('Y-m-d H:i:s', $timestamp),
                    'value' => round($dataInfo[$writeIndex] * 100 / 1024) / 100
                ];
            }
        }

        // 获取流量数据
        if ($params['chart']['type'] == 'flow') {
            // 给前端传数据单位
            $result['data']['unit']       = 'KB/s';
            $result['data']['chart_type'] = 'line';
            $result['data']['list']       = [];
            $result['data']['label']      = ['进(KB/s)', '出(KB/s)'];
            // 获取数据
            $inIndex  = array_search("netin", $res["data"]["Columns"]);
            $outIndex = array_search("netout", $res["data"]["Columns"]);
            foreach ($data as $dataInfo) {
                // 取得这坨的时间戳
                $timestamp = $dataInfo[$timeIndex];
                // 添加数据
                $result['data']['list'][0][] = [
                    'time'  => date('Y-m-d H:i:s', $timestamp),
                    'value' => round(($dataInfo[$inIndex] * 100 - 1) / 1024) / 100
                ];
                $result['data']['list'][1][] = [
                    'time'  => date('Y-m-d H:i:s', $timestamp),
                    'value' => round(($dataInfo[$outIndex] * 100 - 1) / 1024) / 100
                ];
            }
        }

        // 获取内存数据
        if ($params['chart']['type'] == 'ram') {
            // 给前端传数据单位
            $result['data']['unit']       = 'GB';
            $result['data']['chart_type'] = 'line';
            $result['data']['list']       = [];
            $result['data']['label']      = ['剩余内存 (GB)'];
            // 获取数据
            $memIndex = array_search("freemem", $res["data"]["Columns"]);
            foreach ($data as $dataInfo) {
                // 取得这坨的时间戳
                $timestamp = $dataInfo[$timeIndex];
                // 添加数据
                if ($dataInfo[$memIndex]) $result['data']['list'][0][] = [
                    'time'  => date('Y-m-d H:i:s', $timestamp),
                    'value' => round($dataInfo[$memIndex] * 100 / 1024 / 1024 / 1024) / 100
                ];
            }
        }

        return $result;
    } else {
        return ['status' => 'error', 'msg' => '数据获取失败'];
    }
}

/**
 * 控制台扩展功能
 * @param $params
 * @return string[][]
 */
function kkyunecs_ClientArea($params)
{
    $panel = [
//        'disk'           => [
//            'name' => '磁盘',
//        ],
//        'snapshot'       => [
//            'name' => '快照',
//        ],
//        'security_group' => [
//            'name' => '安全组',
//        ],
        'ins_upgrade' => [
            'name' => '实例升配',
        ],
        'monitor' => [
            'name' => '监控',
        ],
        'list_disk' => [
            'name' => '磁盘列表',
        ],
        'domain_white' => [
            'name' => '域名白名单',
        ],
    ];
    // tab页展示
    if (!kkyunecs_GetInstanceStatus($params)) {
        unset($panel['ins_upgrade']);
        unset($panel['list_disk']);
        unset($panel['domain_white']);
        unset($panel['monitor']);
        unset($panel['test']);
    }
    return $panel;
}

function kkyunecs_GetInstanceStatus($params)
{
    $instance_id = kkyunecs_GetInstanceID($params);
    if (empty($instance_id)) {
        return false;
    }
    $instanceInfo = kkyunecs_getInfo($instance_id, $params);
    if (empty($instanceInfo)) {
        return false;
    }
    $status = kkyunecs_Status($params);
    if (empty($status) || $status['status'] != 'success') {
        return false;
    }
    if (!empty($status['data']['des']) && in_array($status['data']['des'], ["未知", "已回收", "异常不可用"])) {
        return false;
    }
    return true;
}

/**
 * 控制台扩展功能显示
 * @param $params
 * @return string[][]
 */
function kkyunecs_ClientAreaOutput($params, $key)
{
    // $params["configoptions"]["disk_ssd_unit_price"]  ---高级配置内容
	$vserverid = kkyunecs_GetInstanceID($params);
	if (empty($vserverid)) {
//		return "产品参数错误";
	}
	switch ($key) {
        case 'disk':
            $return  = [
                'template'=>'templates/DiskList.html',
                'vars'=>[
                    "list"                 => [],
                    "disk_ssd_unit_price"  => 0.4,
                    "disk_hdd_unit_price"  => 0.1,
                    "disk_chdd_unit_price" => 0.2,
                    "disk_bak"             => 0.4
                ]
            ];
            break;
        case 'snapshot':
            $return  = [
                'template'=>'templates/DiskList.html',
                'vars'=>[
                    "list"                 => [],
                    "disk_ssd_unit_price"  => 0.4,
                    "disk_hdd_unit_price"  => 0.1,
                    "disk_chdd_unit_price" => 0.2,
                    "disk_bak"             => 0.1
                ]
            ];
            break;
        case 'security_group':
            $return  = [
                'template'=>'templates/DiskList.html',
                'vars'=>[
                    "list"                 => [],
                    "disk_ssd_unit_price"  => 0.4,
                    "disk_hdd_unit_price"  => 0.1,
                    "disk_chdd_unit_price" => 0.2,
                    "disk_bak"             => 0.2
                ]
            ];
            break;
        case 'domain_white': // 域名白名单
            $instance_id = kkyunecs_GetInstanceID($params);
            if (empty($instance_id)) {
                return "服务器不存在";
            }
            $instanceInfo = kkyunecs_getInfo($instance_id, $params);

            $return  = [
                'template'=>'templates/Domainwhite.html',
                'vars'=>[
                    "instance_id" => $instanceInfo['instance_id'],
                    "host_ip"     => $instanceInfo['ip'],
                ]
            ];
            break;
        case 'ins_upgrade': // 实例升级
            $instance_id = kkyunecs_GetInstanceID($params);
            if (empty($instance_id)) {
                return "服务器不存在";
            }
            $instanceInfo = kkyunecs_getInfo($instance_id, $params);
            if (empty($instanceInfo)) {
                return "服务器不存在";
            }

            // 获取机器对应的商品机型配置 判断是否是层级联动
            $isLinkageUpgrade = 1;
            $configOption = \think\Db::name("host")->alias("h")
                ->field("pco.option_type,pco.option_name,pco.gid")
                ->leftJoin("host_config_options hco", "h.id = hco.relid")
                ->leftJoin("product_config_options pco", "pco.id = hco.configid")
                ->leftJoin("product_config_options_sub pcos", "pcos.id = hco.optionid")
                ->leftJoin("pricing pri", "pri.relid = pcos.id")
                ->where("h.id", $params['hostid'])
                ->where("h.uid", $params['uid'])
                ->where("pri.type", "configoptions")
                ->where("pco.option_name", 'like', 'cpu_model_id%')
                ->find();
            if (empty($configOption) || $configOption['option_type'] == 20) {
                $isLinkageUpgrade = 0;
            }

            $gid = $configOption['gid'] ?? 0;
            $hostid = $params['hostid'];

            // 检查是否已有内网IP
            $hasIntranetIp = false;

            if (!empty($instanceInfo['intranet_ip'])) {
                $hasIntranetIp = true;
                $hostConfigOptionInfo = [];
                $productConfigOptionInfo = \think\Db::name("product_config_options")
                    ->where("gid", $gid)
                    ->where("option_name", "like", "allocate_intranet_ip%")
                    ->order("id desc")
                    ->limit(1)
                    ->find();
                if (!empty($productConfigOptionInfo)) {
                    // 新增判断：检查指定配置是否存在
                    $hostConfigOptionInfo = \think\Db::name("host_config_options")
                        ->where("relid", $hostid)
                        ->where("configid", $productConfigOptionInfo['id'])
                        ->order("id desc")
                        ->find();
                }
                $productConfigOptionSubInfo = \think\Db::name("product_config_options_sub")
                    ->where("config_id", $productConfigOptionInfo['id'])
                    ->where("option_name", "1|是")
                    ->order("id desc")
                    ->limit(1)
                    ->find();

                if (!empty($productConfigOptionSubInfo) && !empty($hostConfigOptionInfo)) {
                    \think\Db::name("host_config_options")
                        ->where("relid", $hostid)
                        ->where("configid", $productConfigOptionInfo['id'])
                        ->update(
                            ["optionid" => $productConfigOptionSubInfo['id'] ?? 0]
                        );
                }

            }

            $return  = [
                'template'=>'templates/UpgradeEntry.html',
                'vars'=>[
                    "instance_id"    => $instanceInfo['instance_id'],
                    "host_ip"        => $instanceInfo['ip'],
                    "config_options" => $params['configoptions'] ?? [],
                    'is_linkage'     => $isLinkageUpgrade,
                    'has_intranet_ip' => $hasIntranetIp,
                ]
            ];
            break;
        case 'list_disk': // 磁盘列表
            $instance_id = kkyunecs_GetInstanceID($params);
            if (empty($instance_id)) {
                return "服务器不存在";
            }
            $instanceInfo = kkyunecs_getInfo($instance_id, $params);
            if (empty($instanceInfo)) {
                return "未找到服务器";
            }

            $return = [
                'template' => 'templates/DiskList.html',
                'vars'     => [
                    "instance_info"  => $instanceInfo,
                ]
            ];
            break;
        case 'add_intranet_ip': // 添加内网IP
            // 如果是POST请求，执行添加内网IP操作
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && (
                (isset($_POST['action']) && $_POST['action'] === 'add_intranet_ip') ||
                (isset($_POST['func']) && $_POST['func'] === 'add_intranet_ip')
            )) {
                $result = kkyunecs_AddIntranetIp($params);
                if (is_array($result) && isset($result['status']) && $result['status'] === 'success') {
                    // 返回JSON格式的成功响应
                    header('Content-Type: application/json');
                    echo json_encode($result);
                    exit;
                } else {
                    // 返回JSON格式的错误响应
                    $error_msg = is_string($result) ? $result : (isset($result['msg']) ? $result['msg'] : '操作失败');
                    header('Content-Type: application/json');
                    echo json_encode(['status' => 'error', 'msg' => $error_msg]);
                    exit;
                }
            } else {
                // GET请求，显示添加内网IP的表单
                $instance_id = kkyunecs_GetInstanceID($params);
                if (empty($instance_id)) {
                    return "服务器不存在";
                }
                $instanceInfo = kkyunecs_getInfo($instance_id, $params);
                if (empty($instanceInfo)) {
                    return "未找到服务器";
                }

                $return = [
                    'template' => 'templates/AddIntranetIp.html',
                    'vars'     => [
                        "instance_id"   => $instanceInfo['instance_id'],
                        "host_ip"       => $instanceInfo['ip'],
                        "instance_info" => $instanceInfo,
                    ]
                ];
            }
            break;
        case 'monitor': // 监控
            $instance_id = kkyunecs_GetInstanceID($params);
            if (empty($instance_id)) {
                return "服务器不存在";
            }
            $instanceInfo = kkyunecs_getInfo($instance_id, $params);
            if (empty($instanceInfo)) {
                return "未找到服务器";
            }

            $return = [
                'template' => 'templates/product_monitoring.html',
                'vars'     => [
                    'product' => [
                        'status' => $instanceInfo['zjmf_status'] ?? 'unknown',
                    ]
                ]
            ];
            break;
        default:
            $return = [];break;
    }
	return $return;
}

/**
 * 自定义方法
 * @return string[][]
 */
function kkyunecs_AllowFunction()
{
    return [
        "client" => [
            "CreateSnap",
            "DeleteSnap",
            "RestoreSnap",
            "CreateBackup",
            "DeleteBackup",
            "RestoreBackup",
            "CreateSecurityGroup",
            "DeleteSecurityGroup",
            "ApplySecurityGroup",
            "ShowSecurityGroupAcl",
            "CreateSecurityGroupAcl",
            "DeleteSecurityGroupAcl",
            "MountCdRom",
            "UnmountCdRom",
            "addNatAcl",
            "delNatAcl",
            "addNatWeb",
            "delNatWeb", "addNat", "delNat",
            "getCloudMonthFee",
            "edisk",
            "getCloudtzMonthFee",
            "trafficlimit",
            "trafficcharge",
            "domainWhiteList", // 域名白名单列表
            "domainWhiteAdd", // 域名白名单添加
            "domainWhiteDel", // 域名白名单删除
            "upgradeConfig", // 升级配置
            "upgradePrice", // 获取升级价格
            "upgradeInsOrder", // 升级实例下单
            "upgradeBandwidthOrder", // 升级带宽下单
            "upgradeProtectOrder", // 升级防护下单
            'upgradeExpandDiskOrder', // 升级磁盘订单
            'addDiskOrder', // 添加磁盘订单
            'diskList', // 磁盘列表
            'AddIntranetIp',
            'getProductMonitoring', // 获取监控数据
        ]
    ];
}

/**
 * 重置密码
 * @param $params
 * @param $new_pass
 * @return array|string|string[]
 */
function kkyunecs_CrackPassword($params, $new_pass)
{
    $instance_id = kkyunecs_GetInstanceID($params);
	if (empty($instance_id)) {
		return "服务器不存在";
	}

    // 获取服务器当前状态
    $status = kkyunecs_Status($params);
    if ($status["data"]["status"] != "on") {
        return "重置密码失败，当前非开机状态无法重置密码";
    }

	// 密码加密
    $aes = new Aes();
    $new_pass = $aes->EcbEncrypt($new_pass, $params["server_password"]);

    $header = ["Content-Type" => "application/json; charset=utf-8", "Identity" => $params["server_username"]];
    $url    = $params["server_host"] . "/api/v1/instance/reset_pwd";
    $args   = Sign::BuildRequestArgs([
        'instance_id' => $instance_id,
        'password' => $new_pass,
        'type' => 1,
    ], $params["server_password"]);
    $res    = kkyunecs_Curl($url, $args, $header);
    if (isset($res["code"]) && $res["code"] == 200) {
        return ["status" => "success", "msg" => "重置密码成功"];
    }
    return ["status" => "error", "msg" => $res["msg"] ?: "重置密码失败"];
}

//function kkyunecs_TerminateAccount()
//{
//
//}

/**
 * 续费
 * @param $params
 * @return array
 */
function kkyunecs_Renew($params)
{
    $instance_id = kkyunecs_GetInstanceID($params);
    if (empty($instance_id)) {
        return [
            "status"  => "error",
            "message" => "请先开通！",
        ];
    }
    if (!in_array($params['billingcycle'], ['monthly', 'quarterly', 'semiannually', 'annually',
        'biennially', 'triennially', 'fourly', 'fively'])) {
        $result["status"] = 'error';
        $result["msg"]    = "付款周期最多支持5年！";
        return $result;
    }
    if ($params["billingcycle"] == "monthly") {
        $duration = "1";
    } elseif ($params["billingcycle"] == "quarterly") {
        $duration = "3";
    } elseif ($params["billingcycle"] == "semiannually") {
        $duration = "6";
    } elseif ($params["billingcycle"] == "annually") {
        $duration = "12";
    } elseif ($params["billingcycle"] == "biennially") {
        $duration = "24";
    } elseif ($params["billingcycle"] == "triennially") {
        $duration = "36";
    } elseif ($params["billingcycle"] == "fourly") {
        $duration = "48";
    } elseif ($params["billingcycle"] == "fively") {
        $duration = "60";
    } else {
        $result["status"] = 'error';
        $result["msg"]    = "付款周期最多支持5年！";
        return $result;
    }
    $header = ["Content-Type" => "application/json; charset=utf-8", "Identity" => $params["server_username"]];
    $url    = $params["server_host"] . "/api/v1/renew";
    $args   = Sign::BuildRequestArgs([
        'instance_id' => $instance_id,
        'months'      => intval($duration),
    ], $params["server_password"]);
    $res    = kkyunecs_Curl($url, $args, $header);
    if (isset($res["code"]) && $res["code"] == 200) {
        $end_time = $res["data"]["end_time"] ?? '';
        if (!empty($end_time)) {
            $end_time .= ' 23:59:59';
        }
        $log = [
            "status"         => "success",
            "message"        => "到期时间：{$end_time}",
            "timestamp"      => time(),
            "vserver_id"     => $instance_id,
            "billing_cycle"  => $params["billingcycle"],
            "renew_duration" => $duration,
        ];
        kkyunecs_writeLog($log);
        return $log;
    } else {
        $log = [
            "status"         => "error",
            "message"        => $res["message"] ?? ($res['msg'] ?? ''),
            "timestamp"      => date("Y-m-d H:i:s", time()),
            "vserver_id"     => $instance_id,
            "billing_cycle"  => $params["billingcycle"],
            "renew_duration" => $duration,
        ];
        kkyunecs_writeLog($log);
        return $log;
    }
}

/**
 * 日志信息
 * @param $log
 */
function kkyunecs_writeLog($log)
{
    // 获取当前运行目录
    $currentDir = getcwd();
    // 创建日志文件路径
    $logFile = $currentDir . "/rcs-log.json";
    // 读取现有日志内容
    $existingLogs = [];
    if (file_exists($logFile)) {
        $existingLogs = json_decode(file_get_contents($logFile), true);
    }
    // 添加新日志
    $existingLogs[] = $log;
    // 写入日志文件
    file_put_contents($logFile, json_encode($existingLogs, JSON_PRETTY_PRINT));
}

/**
 * 重装系统
 * @param $params
 * @return array|string|string[]
 * @throws \think\Exception
 * @throws \think\exception\PDOException
 */
function kkyunecs_Reinstall($params)
{
    $instance_id = kkyunecs_GetInstanceID($params);
    if (empty($instance_id)) {
        return "实例不存在";
    }
    if (empty($params["reinstall_os"])) {
        return "操作系统错误";
    }

    $header = ["Content-Type" => "application/json; charset=utf-8", "Identity" => $params["server_username"]];
    $url    = $params["server_host"] . "/api/v1/instance/reinstall";
    $arg = [
        'instance_id' => $instance_id,
        'install_type' => 1, // 默认格C
    ];
    if (strlen($params["reinstall_os"]) < 4) {
        $arg['local_image_id'] = (int)$params["reinstall_os"]; // 本地镜像ID
    } elseif (strlen($params["reinstall_os"]) > 11) {
        $arg['image_id'] = $params["reinstall_os"];
    } else {
        $arg['mirror_id'] = $params["reinstall_os"];
    }
    $args   = Sign::BuildRequestArgs($arg, $params["server_password"]);
    $res    = kkyunecs_Curl($url, $args, $header);
    if (isset($res["code"]) && $res["code"] == 200) {
        \think\Db::name('host')->where('id', $params['hostid'])->update([
            'password' => '',
        ]);
        return ["status" => "success", "msg" => "系统重装异步执行中，请等待重装完成后，再次刷新页面同步"];
    }
    return ["status" => "error", "msg" => $res["message"] ?? ($res['msg'] ?? '重装失败')];
}

/**
 * 机器状态查询
 * @param $params
 * @return array
 */
function kkyunecs_Status($params)
{
	$instance_id = kkyunecs_GetInstanceID($params);
    $result['status'] = 'success';
    $result['data']['status'] = 'unknown';  // 状态标识支持 on,off,suspend,waiting,process,unknown
    $result['data']['des'] = '未知';
	if (empty($instance_id)) {
        return $result;
	}
    $info = kkyunecs_getInfo($instance_id, $params);
    if (empty($info)) {
        return $result;
    }
    $result["status"]         = "success";
    $result["data"]["status"] = $info['zjmf_status'] ?? 'unknown';
    $result["data"]["des"]    = $info['zjmf_status_text'] ?? '未知';
    kkyunecs_updateInfo($info, $params);
    return $result;
}

/**
 * 同步信息
 * @param $params
 * @return string|string[]
 * @throws \think\Exception
 * @throws \think\exception\PDOException
 * @author tuhx
 * @copyright https://www.kkidc.com 2024
 * @version 1.0
 * @modified at 2024/6/21 17:20
 */
function kkyunecs_Sync($params)
{
    $instance_id = kkyunecs_GetInstanceID($params);
    if (empty($instance_id)) {
        return '产品参数错误';
    }
    $info = kkyunecs_getInfo($instance_id, $params);
    if (empty($info)) {
        return ['status' => 'error', 'msg' => '同步失败，实例不存在'];
    }
    kkyunecs_updateInfo($info, $params);
    return ['status' => 'success', 'msg' => '同步成功'];
}

function kkyunecs_On($params)
{
    $vserverid = kkyunecs_GetInstanceID($params);
    if (empty($vserverid)) {
        return "产品参数错误";
    }

    // 获取服务器当前状态
    $status = kkyunecs_Status($params);
    if ($status["data"]["status"] != "off") {
        return "开机失败，当前机器状态为{$status['data']['des']}无法开机";
    }

    $header = ["Content-Type: application/json; charset=utf-8", "Identity" => $params["server_username"]];
    $url = $params["server_host"] . "/api/v1/instance/control";
    $post_data = Sign::BuildRequestArgs([
        "instance_id" => $vserverid,
        "operate"     => 1 // 开机
    ], $params["server_password"]);

    $res = kkyunecs_Curl($url, $post_data, $header);
    if (isset($res["code"]) && $res["code"] == 200) {
        return ["status" => "success", "msg" => "开机成功"];
    } else {
        $errorMessage = isset($res["msg"]) ? $res["msg"] : "";
        if (strpos($errorMessage, "此产品已过期") !== false) {
            return ["status" => "error", "msg" => "开机失败，请联系工单处理"];
        } else {
            return ["status" => "error", "msg" => "开机失败，原因：" . $errorMessage];
        }
    }
}

function kkyunecs_Off($params)
{
	$vserverid = kkyunecs_GetInstanceID($params);
	if (empty($vserverid)) {
		return "产品参数错误";
	}

    // 获取服务器当前状态
    $status = kkyunecs_Status($params);
    if ($status["data"]["status"] != "on") {
        return "关机失败，当前机器状态为{$status['data']['des']}无法关机";
    }

    $header = ["Content-Type: application/json; charset=utf-8", "Identity" => $params["server_username"]];
    $url = $params["server_host"] . "/api/v1/instance/control";
    $post_data = Sign::BuildRequestArgs([
        "instance_id" => $vserverid,
        "operate"     => 2 // 关机
    ], $params["server_password"]);

    $res = kkyunecs_Curl($url, $post_data, $header);
	if (isset($res["code"]) && $res["code"] == 200) {
		return ["status" => "success", "msg" => "关机成功"];
	} else {
		return ["status" => "error", "msg" => "关机失败，原因：" . $res["msg"]];
	}
}
function kkyunecs_Reboot($params)
{
	$vserverid = kkyunecs_GetInstanceID($params);
	if(empty($vserverid)){
        return '产品参数错误';
	}

    // 获取服务器当前状态
    $status = kkyunecs_Status($params);
    if ($status["data"]["status"] != "on") {
        return "重启失败，当前机器状态为{$status['data']['des']}无法重启";
    }

    $header = ["Content-Type: application/json; charset=utf-8", "Identity" => $params["server_username"]];
    $url = $params["server_host"] . "/api/v1/instance/control";
    $post_data = Sign::BuildRequestArgs([
        "instance_id" => $vserverid,
        "operate"     => 3 // 重启
    ], $params["server_password"]);

	$res = kkyunecs_Curl($url, $post_data, $header);
	if (isset($res["code"]) && $res["code"] == 200) {
		return ["status" => "success", "msg" => "重启成功"];
	} else {
		return ["status" => "error", "msg" => "重启失败，原因：" . $res["msg"]];
	}
}

function kkyunecs_ChangePackage($params)
{
	$vserverid = kkyunecs_GetInstanceID($params);
	if (empty($vserverid)) {
		return "产品参数错误";
	}
    $canUpgradeIns = $canUpgradeBandwidth = $canUpgradeProtect = $canUpgradeAddDisk = false;
    $canUpgradeExpandSystemDisk = $canUpgradeExpandDataDisk = false;
    $disks = [];
    $systemDiskId = $dataDiskId = '';
    // 旧配置
    $oldConfigOptions = $params['old_configoptions']['configoptions'] ?? [];
    // 新配置
    $configOptions = $params['configoptions'] ?? [];

    $header = ["Content-Type" => "application/json; charset=utf-8", "Identity" => $params["server_username"]];
    if (!empty($configOptions['cpu_num']) && !empty($configOptions['memory']) && !empty($oldConfigOptions['cpu_num']) && !empty($oldConfigOptions['memory'])) {
        if ($configOptions['cpu_num'] >= $oldConfigOptions['cpu_num'] && $configOptions['memory'] >= $oldConfigOptions['memory']
            && ($configOptions['cpu_num'] > $oldConfigOptions['cpu_num'] || $configOptions['memory'] > $oldConfigOptions['memory'])
        ) {
            // 检查是否允许升级
            $checkRes = kkyunecs_upgradeCheck($vserverid, $configOptions['cpu_num'], $configOptions['memory'], $params);
            if (!isset($checkRes["code"]) || $checkRes["code"] != 200) {
                return ['status' => 'error', 'msg' => "实例升级失败：" . ($checkRes["msg"] ?? "升级失败")];
            } else {
                $canUpgradeIns = true;
            }
        } elseif ($configOptions['cpu_num'] == $oldConfigOptions['cpu_num'] && $configOptions['memory'] == $oldConfigOptions['memory']) {

        } else {
            return ['status' => 'error', 'msg' => "实例升级失败：CPU或者内存不能小于当前配置"];
        }
    }
    // 升级带宽
    if (!empty($configOptions['bandwidth']) && !empty($oldConfigOptions['bandwidth']) && $configOptions['bandwidth'] != $oldConfigOptions['bandwidth']) {
        // 检测是否允许升级
        if ($configOptions['bandwidth'] < $oldConfigOptions['bandwidth']) {
            return ['status' => 'error', 'msg' => "带宽升级失败：不能小于当前带宽" . $oldConfigOptions['bandwidth']];
        } else {
            $checkRes = kkyunecs_upgradeBandwidthCheck($vserverid, (int)$configOptions['bandwidth'], $params);
            if (!isset($checkRes["code"]) || $checkRes["code"] != 200) {
                return ['status' => 'error', 'msg' => "带宽升级失败：" . ($checkRes["msg"] ?? "升级失败")];
            } else {
                $canUpgradeBandwidth = true;
            }
        }
    }
    // 升级防护
    if (!empty($configOptions['protect']) && !empty($oldConfigOptions['protect']) && $configOptions['protect'] != $oldConfigOptions['protect']) {
        if ($configOptions['protect'] < $oldConfigOptions['protect']) {
            return ['status' => 'error', 'msg' => "防护升级失败：不能小于当前防护" . $oldConfigOptions['protect']];
        } else {
            $checkRes = kkyunecs_upgradeProtectCheck($vserverid, (int)$configOptions['protect'], $params);
            if (!isset($checkRes["code"]) || $checkRes["code"] != 200) {
                return ['status' => 'error', 'msg' => "防护升级失败：" . ($checkRes["msg"] ?? "升级失败")];
            } else {
                $canUpgradeProtect = true;
            }
        }
    }
    // 磁盘
    if (!empty($configOptions['data_disks_data']) && isset($oldConfigOptions['data_disks_data']) && $configOptions['data_disks_data'] != $oldConfigOptions['data_disks_data']) {
        if ($oldConfigOptions['data_disks_data'] == 0) {
            // 新增数据盘
            $disks[] = [
                'type' => 'SSD',
                'size' => (int)$configOptions['data_disks_data'],
            ];
            // 检测是否允许升级
            $checkRes = kkyunecs_addDiskCheck($vserverid, json_encode($disks, 320), $params);
            if (!isset($checkRes["code"]) || $checkRes["code"] != 200) {
                return ['status' => 'error', 'msg' => "新增磁盘失败：" . ($checkRes["msg"] ?? "升级失败")];
            } else {
                $canUpgradeAddDisk = true;
            }
        } else {
            // 数据盘扩容
            $dataDiskId = kkyunecs_getDataDiskId($params);
            if (empty($dataDiskId)) {
                return ['status' => 'error', 'msg' => "数据盘扩容失败：数据盘信息不存在"];
            }
            $checkRes = kkyunecs_upgradeExpandDiskCheck($vserverid, $dataDiskId, $configOptions['data_disks_data'], $params);
            if (!isset($checkRes["code"]) || $checkRes["code"] != 200) {
                return ['status' => 'error', 'msg' => "数据盘扩容失败：" . ($checkRes["msg"] ?? "升级失败")];
            } else {
                $canUpgradeExpandSystemDisk = true;
            }
        }
    }
    // 系统盘扩容
    if (!empty($configOptions['system_disk_data']) && isset($oldConfigOptions['system_disk_data']) && $configOptions['system_disk_data'] != $oldConfigOptions['system_disk_data']) {
        $systemDiskId = kkyunecs_getSystemDiskId($params);
        if (empty($systemDiskId)) {
            return ['status' => 'error', 'msg' => "系统盘扩容失败：系统盘信息不存在"];
        }
        $checkRes = kkyunecs_upgradeExpandDiskCheck($vserverid, $systemDiskId, $configOptions['system_disk_data'], $params);
        if (!isset($checkRes["code"]) || $checkRes["code"] != 200) {
            return ['status' => 'error', 'msg' => "系统盘扩容失败：" . ($checkRes["msg"] ?? "升级失败")];
        } else {
            $canUpgradeExpandDataDisk = true;
        }
    }

    // 实例升级
    if ($canUpgradeIns) {
        $url    = $params["server_host"] . "/api/v1/upgrade";
        $args   = Sign::BuildRequestArgs([
            'instance_id' => $vserverid,
            'cpu_num'     => (int)$configOptions['cpu_num'],
            'memory'      => (int)$configOptions['memory'],
        ], $params["server_password"]);
        $res    = kkyunecs_Curl($url, $args, $header);
        kkyunecs_writeLog($res);
    }
    // 带宽升级
    if ($canUpgradeBandwidth) {
        $url  = $params["server_host"] . "/api/v1/upgrade/upgrade_bandwidth";
        $args = Sign::BuildRequestArgs([
            'instance_id' => $vserverid,
            'size'        => (int)$configOptions['bandwidth'],
        ], $params["server_password"]);
        $res  = kkyunecs_Curl($url, $args, $header);
        kkyunecs_writeLog($res);
    }
    // 防护升级
    if ($canUpgradeProtect) {
        $url  = $params["server_host"] . "/api/v1/upgrade/upgrade_protect";
        $args = Sign::BuildRequestArgs([
            'instance_id' => $vserverid,
            'size'        => (int)$configOptions['protect'],
        ], $params["server_password"]);
        $res  = kkyunecs_Curl($url, $args, $header);
        kkyunecs_writeLog($res);
    }
    // 新增数据盘
    if ($canUpgradeAddDisk) {
        $url  = $params["server_host"] . "/api/v1/upgrade/add_disk";
        $args = Sign::BuildRequestArgs([
            'instance_id' => $vserverid,
            'disks'       => json_encode($disks, 320),
        ], $params["server_password"]);
        $res  = kkyunecs_Curl($url, $args, $header);
        kkyunecs_writeLog($res);
    }
    // 系统盘扩容
    if ($canUpgradeExpandSystemDisk) {
        $url  = $params["server_host"] . "/api/v1/upgrade/expand_disk";
        $args = Sign::BuildRequestArgs([
            'instance_id'   => $vserverid,
            'disk_identify' => trim($dataDiskId),
            'size'          => (int)$configOptions['data_disks_data'],
        ], $params["server_password"]);
        $res  = kkyunecs_Curl($url, $args, $header);
        kkyunecs_writeLog($res);
    }
    // 数据盘扩容
    if ($canUpgradeExpandDataDisk) {
        $url  = $params["server_host"] . "/api/v1/upgrade/expand_disk";
        $args = Sign::BuildRequestArgs([
            'instance_id'   => $vserverid,
            'disk_identify' => trim($systemDiskId),
            'size'          => (int)$configOptions['system_disk_data'],
        ], $params["server_password"]);
        $res  = kkyunecs_Curl($url, $args, $header);
        kkyunecs_writeLog($res);
    }

    $result['status'] = 'success';
    $result['msg'] = '请求成功';
	return $result;
}

// VNC部分
function kkyunecs_Vnc($params)
{
    $instance_id = kkyunecs_GetInstanceID($params);
    if (empty($instance_id)) {
        return ["status" => "error", "msg" => "实例不存在"];
    }
    $info = kkyunecs_getInfo($instance_id, $params);
    if (empty($info)) {
        return ["status" => "error", "msg" => "实例不存在"];
    }
    $header = ["Content-Type" => "application/json; charset=utf-8", "Identity" => $params["server_username"]];
    $url    = $params["server_host"] . "/api/v1/instance/console";
    $args   = Sign::BuildRequestArgs([
        'instance_id' => $instance_id,
        'password'    => "",
    ], $params["server_password"]);
    $res    = kkyunecs_Curl($url, $args, $header);
    if (!isset($res["code"]) || $res["code"] != 200) {
        return ["status" => "error", "msg" => "连接 VNC 请求失败，请稍后再试"];
    }
    $data = $res["data"];
    if (empty($data['url'])) {
        return ["status" => "error", "msg" => "连接 VNC 请求失败，请稍后再试"];
    } else {
        return ["status" => "success", "url" => $data["url"]];
    }
}

function kkyunecs_ClientButton($params){
    $os_info = \think\Db::name("host_config_options")->alias("a")->field("c.option_name")->leftJoin("product_config_options b", "a.configid=b.id")->leftJoin("product_config_options_sub c", "a.optionid=c.id")->where("a.relid", $params["hostid"])->where("b.option_type", 5)->find();
    if (stripos($os_info["option_name"], "win") === false) {
         $button = [];
         return $button;
    }
    $buttons = [];

    return $buttons;
}

function kkyunecs_getCloudMonthFee($params){
	$vserverid = kkyunecs_GetInstanceID($params);
	if (empty($vserverid)) {
	    return ["status" => "error", "msg" => "产品参数错误"];
	}
	$header = ["Content-Type: application/json; charset=utf-8", "x-api-key: " . $params["server_password"]];
	$detail_url = $params["server_host"] . "/product/" . $params["configoptions"]["type"] . "/" . $vserverid;
	$res = kkyunecs_Curl($detail_url, [], 10, "GET", $header);
	$disk_ssd_unit_price = $params["configoptions"]["disk_ssd_unit_price"] ?: 0.4;
	$disk_hdd_unit_price = $params["configoptions"]["disk_hdd_unit_price"] ?: 0.1;
	$disk_chdd_unit_price = $params["configoptions"]["disk_chdd_unit_price"] ?: 0.2;
	$disk_bak = $params["configoptions"]["disk_bak"] ?: 0.1;
foreach ($res["data"]["EDiskList"] as $disk) {
    $disk_type = $disk['DiskType'];
    $slot = $disk['Slot'];
    $backup = $disk['Backup'];
    if($slot == 0){
        $size = $disk['Size'] - 30;
    }else{
        $size = $disk['Size'];
    }
    if($disk_type == 'ssd'){
        if($backup == true){
            $cost = $size * ($disk_ssd_unit_price + $disk_bak);
        }else{
            $cost = $size * $disk_ssd_unit_price;
        }
    }elseif($disk_type == 'hdd'){
        if($backup == true){
            $cost = $size * ($disk_hdd_unit_price + $disk_bak);
        }else{
            $cost = $size * $disk_hdd_unit_price;
        }
    }elseif($disk_type == 'chdd'){
        if($backup == true){
            $cost = $size * ($disk_chdd_unit_price + $disk_bak);
        }else{
            $cost = $size * $disk_chdd_unit_price;
        }
    }
    $total_cost += $cost;
}
    return ["status" => "success", "cost"=>$total_cost, "msg" => "获取成功"];
}

function kkyunecs_getCloudtzMonthFee($params){
	$vserverid = kkyunecs_GetInstanceID($params);
	if (empty($vserverid)) {
	    return ["status" => "error", "msg" => "产品参数错误"];
	}
	$header = ["Content-Type: application/json; charset=utf-8", "x-api-key: " . $params["server_password"]];
	$detail_url = $params["server_host"] . "/product/" . $params["configoptions"]["type"] . "/" . $vserverid;
	$res = kkyunecs_Curl($detail_url, [], 10, "GET", $header);
	$disk_ssd_unit_price = $params["configoptions"]["disk_ssd_unit_price"] ?: 0.4;
	$disk_hdd_unit_price = $params["configoptions"]["disk_hdd_unit_price"] ?: 0.1;
	$disk_chdd_unit_price = $params["configoptions"]["disk_chdd_unit_price"] ?: 0.2;
	$disk_bak = $params["configoptions"]["disk_bak"] ?: 0.1;
foreach ($res["data"]["EDiskList"] as $disk) {
    $disk_type = $disk['DiskType'];
    $slot = $disk['Slot'];
    $backup = $disk['Backup'];
    if($slot == 0){
        $size = $disk['Size'] - 30;
    }else{
        $size = $disk['Size'];
    }
    if($disk_type == 'ssd'){
        if($backup == true){
            $cost = $size * ($disk_ssd_unit_price + $disk_bak);
        }else{
            $cost = $size * $disk_ssd_unit_price;
        }
    }elseif($disk_type == 'hdd'){
        if($backup == true){
            $cost = $size * ($disk_hdd_unit_price + $disk_bak);
        }else{
            $cost = $size * $disk_hdd_unit_price;
        }
    }elseif($disk_type == 'chdd'){
        if($backup == true){
            $cost = $size * ($disk_chdd_unit_price + $disk_bak);
        }else{
            $cost = $size * $disk_chdd_unit_price;
        }
    }
    $total_cost += $cost;
}
    $post = input('post.');
    unset($post['func']);
    $output = [];
    foreach ($post as $key => $value) {
        [$id, $attribute] = explode('_', $key, 2);
        if (!isset($output[$id])) {
            $output[$id] = [];
        }
        if ($attribute === 'Size') {
            $output[$id][$attribute] = (int)$value;
        } elseif (strpos($attribute, 'bak') !== false) {
            $output[$id][$attribute] = ($value === 'on')? true : false;
        }elseif ($attribute === 'status') {
            $output[$id][$attribute] = $value;
        }elseif ($attribute === 'type') {
            $output[$id][$attribute] = $value;
        }
    }
foreach ($output as $key => $value) {
    if ($value['status'] === "true") {
        //echo "键: " . $key . ", Size: " . $value['Size'] . "\n";
        if(strpos($key,'new-') !== false){
            if($value['type'] == 'ssd'){
                $unit_price = $disk_ssd_unit_price;
            }elseif($value['type'] == 'hdd'){
                $unit_price = $disk_hdd_unit_price;
            }elseif($value['type'] == 'chdd'){
                $unit_price = $disk_chdd_unit_price;
            }
            if(isset($value['bak']) && $value['bak'] == true){
                $newcost = $value['Size'] * ($unit_price + $disk_bak);
            }else{
                $newcost = $value['Size'] * $unit_price;
            }
        }elseif(is_numeric($key)){
            $keys = array_column($res["data"]["EDiskList"], 'ID');
            $index = array_search($key, $keys);
            if($res["data"]["EDiskList"][$index]['DiskType'] == 'ssd'){
                $unit_price = $disk_ssd_unit_price;
            }elseif($res["data"]["EDiskList"][$index]['DiskType'] == 'hdd'){
                $unit_price = $disk_hdd_unit_price;
            }elseif($res["data"]["EDiskList"][$index]['DiskType'] == 'chdd'){
                $unit_price = $disk_chdd_unit_price;
            }
            if($res["data"]["EDiskList"][$index]['Slot'] == 0){
                $value['Size'] = $value['Size']-30;
            }
            if($res["data"]["EDiskList"][$index]["Backup"] == true){
                $newcost = $value['Size'] * ($unit_price + $disk_bak);
            }else{
                $newcost = $value['Size'] * $unit_price;
            }
        }else{
            return ["status" => "error", "msg" => "出现未知ID,请重试"];
        }
    }
    $new_total_cost += $newcost;
}
$daysLeft = ($params['nextduedate'] - time()) / (60 * 60 * 24);
if($daysLeft < 0){
    $day = 0;
}else{
    $day = $daysLeft;
}
$zzcost = ($new_total_cost/31)*$day-($total_cost/31)*$day;
    return ["status" => "success", "cost"=>round($zzcost, 1), "msg" => "获取成功"];
}

function kkyunecs_edisk($params){
	$vserverid = kkyunecs_GetInstanceID($params);
	if (empty($vserverid)) {
	    return ["status" => "error", "msg" => "产品参数错误"];
	}
	if ($params["billingcycle"] == "ontrial"){
	    return ["status" => "error", "msg" => "试用无法调整硬盘"];
	}
	$header = ["Content-Type: application/json; charset=utf-8", "x-api-key: " . $params["server_password"]];
	$detail_url = $params["server_host"] . "/product/" . $params["configoptions"]["type"] . "/" . $vserverid;
	$res = kkyunecs_Curl($detail_url, [], 10, "GET", $header);
	$disk_ssd_unit_price = $params["configoptions"]["disk_ssd_unit_price"] ?: 0.4;
	$disk_hdd_unit_price = $params["configoptions"]["disk_hdd_unit_price"] ?: 0.1;
	$disk_chdd_unit_price = $params["configoptions"]["disk_chdd_unit_price"] ?: 0.2;
	$disk_bak = $params["configoptions"]["disk_bak"] ?: 0.1;
foreach ($res["data"]["EDiskList"] as $disk) {
    $disk_type = $disk['DiskType'];
    $slot = $disk['Slot'];
    $backup = $disk['Backup'];
    if($slot == 0){
        $size = $disk['Size'] - 30;
    }else{
        $size = $disk['Size'];
    }
    if($disk_type == 'ssd'){
        if($backup == true){
            $cost = $size * ($disk_ssd_unit_price + $disk_bak);
        }else{
            $cost = $size * $disk_ssd_unit_price;
        }
    }elseif($disk_type == 'hdd'){
        if($backup == true){
            $cost = $size * ($disk_hdd_unit_price + $disk_bak);
        }else{
            $cost = $size * $disk_hdd_unit_price;
        }
    }elseif($disk_type == 'chdd'){
        if($backup == true){
            $cost = $size * ($disk_chdd_unit_price + $disk_bak);
        }else{
            $cost = $size * $disk_chdd_unit_price;
        }
    }
    $total_cost += $cost;
}
    $post = input('post.');
    unset($post['func']);
    $output = [];
    foreach ($post as $key => $value) {
        [$id, $attribute] = explode('_', $key, 2);
        if (!isset($output[$id])) {
            $output[$id] = [];
        }
        if ($attribute === 'Size') {
            $output[$id][$attribute] = (int)$value;
        } elseif (strpos($attribute, 'bak') !== false) {
            $output[$id][$attribute] = ($value === 'on')? true : false;
        }elseif ($attribute === 'status') {
            $output[$id][$attribute] = $value;
        }elseif ($attribute === 'type') {
            $output[$id][$attribute] = $value;
        }
    }
foreach ($output as $key => $value) {
    if ($value['status'] === "true") {
        if(strpos($key,'new-') !== false){
            if($value['type'] == 'ssd'){
                $unit_price = $disk_ssd_unit_price;
            }elseif($value['type'] == 'hdd'){
                $unit_price = $disk_hdd_unit_price;
            }elseif($value['type'] == 'chdd'){
                $unit_price = $disk_chdd_unit_price;
            }
            if(isset($value['bak']) && $value['bak'] == true){
                $newcost = $value['Size'] * ($unit_price + $disk_bak);
            }else{
                $newcost = $value['Size'] * $unit_price;
            }
        }elseif(is_numeric($key)){
            $keys = array_column($res["data"]["EDiskList"], 'ID');
            $index = array_search($key, $keys);
            if($res["data"]["EDiskList"][$index]['DiskType'] == 'ssd'){
                $unit_price = $disk_ssd_unit_price;
            }elseif($res["data"]["EDiskList"][$index]['DiskType'] == 'hdd'){
                $unit_price = $disk_hdd_unit_price;
            }elseif($res["data"]["EDiskList"][$index]['DiskType'] == 'chdd'){
                $unit_price = $disk_chdd_unit_price;
            }
            if($res["data"]["EDiskList"][$index]['Slot'] == 0){
                $value['Size'] = $value['Size']-30;
            }
            if($res["data"]["EDiskList"][$index]["Backup"] == true){
                $newcost = $value['Size'] * ($unit_price + $disk_bak);
            }else{
                $newcost = $value['Size'] * $unit_price;
            }
        }else{
            return ["status" => "error", "msg" => "出现未知ID,请重试"];
        }
    }
    $new_total_cost += $newcost;
}
$daysLeft = ($params['nextduedate'] - time()) / (60 * 60 * 24);
if($daysLeft < 0){
    $day = 0;
}else{
    $day = $daysLeft;
}
$zzcost = ($new_total_cost/31)*$day-($total_cost/31)*$day;
$zzcost = round($zzcost, 1);
$credit = Db::name('clients')
            ->where('id', $params['uid'])
            ->value('credit');
if($credit < $zzcost){
    return ['status'=>'error', 'msg'=>"余额不足，请先充值余额"];
}
$ml = [];
    foreach ($output as $key => $value){
        if ($value['status'] === "true"){
            if(strpos($key,'new-') !== false){
                $ml[] = ["type"=>"create","action"=>["size_in_gb"=>$value['Size'],"disk_type"=>$value['type'],"backup"=>$value['bak'] ?: false ,"tag"=>""]];
            }elseif(is_numeric($key)){
                $keys = array_column($res["data"]["EDiskList"], 'ID');
                $index = array_search($key, $keys);
                if($value['Size'] != $res["data"]["EDiskList"][$index]["Size"] || $value['bak'] != $res["data"]["EDiskList"][$index]["Backup"]){
                    $size_in_gb = $value['Size'] - $res["data"]["EDiskList"][$index]["Size"];
                    $ml[] = ["type"=>"expand","action"=>["edisk_id"=>$key,"size_in_gb"=>$size_in_gb ?: 0,"backup"=>$value['bak'] ?: false]];
                }
            }else{
                return ["status" => "error", "msg" => "出现未知ID,请重试"];
            }
        }else{
            if(is_numeric($key)){
                $ml[] = ["type"=>"delete","action"=>["edisk_id"=>$key]];
            }
        }
    }
    if(empty($ml)){
        return ["status" => "error", "msg" => "调整了个寂寞"];
    }
    $wzml = ["actions"=>$ml];
	$url = $params["server_host"] . "/product/" . $params["configoptions"]["type"] . "/" . $vserverid ."/edisk";
	$res = kkyunecs_Curl($url, json_encode($wzml), 10, "POST", $header);
	if($res["code"] == 200){
	    Db::table(config('database.prefix') . 'clients')->where('id', $params['uid'])->setDec('credit', $zzcost);
        if ($params["billingcycle"] == "monthly") {
            $duration = 1;
        } elseif ($params["billingcycle"] == "annually") {
            $duration = 12;
        } elseif ($params["billingcycle"] == "quarterly") {
            $duration = 3;
        } elseif ($params["billingcycle"] == "semiannually") {
            $duration = 6;
        }
        $xxj = ($new_total_cost-$total_cost)*$duration;
        Db::table(config('database.prefix') . 'host')->where('id', $params['hostid'])->setInc('amount', $xxj);
	    return ["status" => "success", "msg" => "调整成功"];
	}else{
	    return ["status" => "error", "msg" => $res["message"]];
	}
}

function kkyunecs_trafficlimit($params){
	$vserverid = kkyunecs_GetInstanceID($params);
	if (empty($vserverid)) {
	    return ["status" => "error", "msg" => "产品参数错误"];
	}
    $post = input('post.');
	$header = ["Content-Type: application/json; charset=utf-8", "x-api-key: " . $params["server_password"]];
	$url = $params["server_host"] . "/product/" . $params["configoptions"]["type"] . "/" . $vserverid ."/traffic/limit";
	$data = ["day_traffic_in_gb"=>(int)$post["day_traffic_in_gb"],"traffic_limit"=>(int)$post["traffic_limit"]];
	$res = kkyunecs_Curl($url, json_encode($data), 10, "POST", $header);
	if($res["code"] == 200){
	    return ["status" => "success", "msg" => "成功"];
	}else{
	    return ["status" => "error", "msg" => $res["message"]];
	}
}

function kkyunecs_trafficcharge($params){
	$vserverid = kkyunecs_GetInstanceID($params);
	if (empty($vserverid)) {
	    return ["status" => "error", "msg" => "产品参数错误"];
	}
    $post = input('post.');
    $traffic300 = $params["configoptions"]["traffic300"] ?: 10;
    $traffic1024 = $params["configoptions"]["traffic1024"] ?: 20;
    $traffic_in_gb = (int)$post["traffic_in_gb"];
    if($traffic_in_gb == 300){
        $money = $traffic300;
    }elseif($traffic_in_gb == 1024){
        $money = $traffic1024;
    }else{
        return ["status" => "error", "msg" => "输入参数错误"];
    }
    $credit = Db::name('clients')
                ->where('id', $params['uid'])
                ->value('credit');
    if($credit < $money){
        return ['status'=>'error', 'msg'=>"余额不足，请先充值余额"];
    }
	$header = ["Content-Type: application/json; charset=utf-8", "x-api-key: " . $params["server_password"]];
	$url = $params["server_host"] . "/product/" . $params["configoptions"]["type"] . "/" . $vserverid ."/traffic/charge";
	$data = ["traffic_in_gb"=>$traffic_in_gb];
	$res = kkyunecs_Curl($url, json_encode($data), 10, "POST", $header);
	if($res["code"] == 200){
	    Db::table(config('database.prefix') . 'clients')->where('id', $params['uid'])->setDec('credit', $money);
	    return ["status" => "success", "msg" => "成功"];
	}else{
	    return ["status" => "error", "msg" => $res["message"]];
	}
}

function kkyunecs_FiveMinuteCron() {
	$serverRows = \think\Db::name('servers')
	            ->where('type', 'rainyunrcs')
	            ->field('hostname, password, gid')
	            ->select();
	$result = [];
	foreach ($serverRows as $serverRow) {
		$productRows = \think\Db::name('products')
		                ->where('server_group', $serverRow['gid'])
		                ->field('id, config_option3')
		                ->select();
		if (!empty($productRows)) {
			$result[] = [
			                    'server' => [
			                        'host' => $serverRow['hostname'],
			                        'password' => $serverRow['password'],
			                    ],
			                    'products' => $productRows,
			                ];
		}
	}
	foreach ($result as $item) {
		$server = $item['server'];
		$host = $server['host'];
		$password = $server['password'];
		$gid = $server['gid'];
		foreach ($item['products'] as $product) {
			$id = $product['id'];
			$pid = $product['config_option3'];
			$url = $host . "/product/rcs/plans";
			$header = ["Content-Type: application/json; charset=utf-8", "x-api-key: " . $password];
			$res = kkyunecs_Curl($url, null, 30, "GET", $header)['data'];
			foreach ($res as $product) {
				if ($product['id'] == $pid) {
					$availableStock = $product['available_stock'];
					$cpu = $product['cpu'];
					$memory = $product['memory'];
					$net_in = $product['net_in'];
					$net_out = $product['net_out'];
					break;
				}
			}
			\think\Db::name("products")->where("id", $id)->update(["qty" => $availableStock]);
		}
	}
}

function kkyunecs_GetInstanceID($params)
{
	return $params["customfields"]["vserverid"];
}

/**
 * 接口请求
 * @param string $url 接口地址
 * @param array $data 请求参数
 * @param array $header 请求头
 * @param int $timeout 超时时间
 * @param string $method 请求方法
 * @return array|mixed
 */
function kkyunecs_Curl($url = "", $data = [], $header = [], $timeout = 30, $method = "POST")
{
    $http = new Curl();
    if (!empty($header)) {
        foreach ($header as $key => $val) {
            $http->setHeader($key, $val);
        }
    }
    $http->setOpt(CURLOPT_FOLLOWLOCATION, true);
    $http->setOpt(CURLOPT_TIMEOUT, $timeout);

    if ($method == "POST") {
        $res = $http->post($url, $data);
    } else {
        $res = $http->get($url, $data);
    }
    if (empty($res->response)) {
        return ["status" => 500, "message" => '接口请求失败'];
    }
    $resp = json_decode($res->response, true);
    if (empty($resp)) {
        return ["status" => 500, "message" => '接口请求失败'];
    }
    return $resp;
}

/**
 * 域名白名单列表
 * @param $params
 * @return array|mixed
 * @author linyj
 * @since 2024/6/21
 */
function kkyunecs_domainWhiteList($params)
{
    $vserverid = kkyunecs_GetInstanceID($params);
    if (empty($vserverid)) {
        return "产品参数错误";
    }

    $post = input('post.');
    $header = ["Content-Type" => "application/json; charset=utf-8", "Identity" => $params["server_username"]];
    $url = $params["server_host"] . "/api/v1/domain_white/list";
    $post['page'] = empty($post['page']) ? 1 : (int)$post['page'];
    $post['instance_id'] = $vserverid;
    $args = Sign::BuildRequestArgs($post, $params["server_password"]);
    $result = kkyunecs_Curl($url, $args, $header);
    if (isset($result['code']) && $result['code'] == 200) {
        $pager = "";
        $totalPage = ceil($result['data']['total'] / 10);
        for ($i = 1; $i <= $totalPage; $i++) {
            $active = $i == $result['data']['current_page'] ? 'active' : '';
            $pager .= "<li class='page-item {$active}'><a class='page-link' href='javascript:;' data-page='{$i}'>{$i}</a></li>";
        }

        $result['status'] = "success";
        $result['data']['pager'] = $pager;
        return $result;
    } else {
        $errorMessage = $result["msg"] ?? "";
        return ["status" => "error", "msg" => "白名单列表获取失败：" . $errorMessage];
    }
}

/**
 * 域名白名单删除
 * @param $params
 * @return array|mixed
 * @author linyj
 * @since 2024/6/21
 */
function kkyunecs_domainWhiteDel($params)
{
    $post = input('post.');
    if (empty($post['id'])) {
        return ["status" => "error", "msg" => "域名白名单ID异常"];
    }
    $header = ["Content-Type" => "application/json; charset=utf-8", "Identity" => $params["server_username"]];
    $url = $params["server_host"] . "/api/v1/domain_white/delete";
    $args = Sign::BuildRequestArgs([
        'host_white_id' => (int)$post['id']
    ], $params["server_password"]);

    $result = kkyunecs_Curl($url, $args, $header);
    if (isset($result['code']) && $result['code'] == 200) {
        return ["status" => "success", "msg" => "请求成功"];
    } else {
        $errorMessage = $result["msg"] ?? "";
        return ["status" => "error", "msg" => "白名单删除失败：" . $errorMessage];
    }
}

/**
 * 域名白名单添加
 * @param $params
 * @return array|mixed
 * @author linyj
 * @since 2024/6/21
 */
function kkyunecs_domainWhiteAdd($params)
{
    $post = input('post.');
    // 常规参数验证
    if (empty($post['instance_id'])) {
        return ["status" => "error", "msg" => "实例ID不能为空"];
    }
    if (mb_strlen($post['instance_id']) > 64) {
        return ["status" => "error", "msg" => "实例ID填写超限制"];
    }
    if (empty($post['ip'])) {
        return ["status" => "error", "msg" => "IP不能为空"];
    }
    if (mb_strlen($post['ip']) > 64) {
        return ["status" => "error", "msg" => "IP填写超限制"];
    }
    if (empty($post['name'])) {
        return ["status" => "error", "msg" => "姓名不能为空"];
    }
    if (mb_strlen($post['name']) > 10) {
        return ["status" => "error", "msg" => "姓名填写超限制"];
    }
    if (empty($post['card'])) {
        return ["status" => "error", "msg" => "身份证不能为空"];
    }
    if (mb_strlen($post['card']) > 18) {
        return ["status" => "error", "msg" => "身份证号填写超限制"];
    }
    if (empty($post['mobile'])) {
        return ["status" => "error", "msg" => "手机号不能为空"];
    }
    if (mb_strlen($post['mobile']) > 11) {
        return ["status" => "error", "msg" => "手机号填写超限制"];
    }
    if (empty($post['province'])) {
        return ["status" => "error", "msg" => "请选择所在的省"];
    }
    if (mb_strlen($post['province']) > 64) {
        return ["status" => "error", "msg" => "省填写超限制"];
    }
    if (empty($post['city'])) {
        return ["status" => "error", "msg" => "请选择所在的市"];
    }
    if (mb_strlen($post['city']) > 64) {
        return ["status" => "error", "msg" => "市填写超限制"];
    }
    if (empty($post['address'])) {
        return ["status" => "error", "msg" => "地址不能为空"];
    }
    if (mb_strlen($post['address']) > 255) {
        return ["status" => "error", "msg" => "地址填写超限制"];
    }
    if (!empty($post['remark']) && mb_strlen($post['remark']) > 128) {
        return ["status" => "error", "msg" => "备注填写超限制"];
    }

    $domainArr = preg_split("/[\s,]+/", $post['domain']);
    $domainArr = array_unique($domainArr);
    if (count($domainArr) > 5) {
        return ["status" => "error", "msg" => "请输入白名单域名，且批量不能超过5个！"];
    }

    $header = ["Content-Type" => "application/json; charset=utf-8", "Identity" => $params["server_username"]];
    $url = $params["server_host"] . "/api/v1/domain_white/add";
    $args = Sign::BuildRequestArgs([
        'instance_id' => $post['instance_id'],
        'ip' => $post['ip'],
        'name' => $post['name'],
        'card' => $post['card'],
        'mobile' => $post['mobile'],
        'province' => $post['province'],
        'city' => $post['city'],
        'district' => $post['district'],
        'address' => $post['address'],
        'remark' => $post['remark'],
        'domain' => $post['domain']
    ], $params["server_password"]);

    $result = kkyunecs_Curl($url, $args, $header);
    if (isset($result['code']) && $result['code'] == 200) {
        return ["status" => "success", "msg" => "请求成功"];
    } else {
        $errorMessage = $result["msg"] ?? "";
        return ["status" => "error", "msg" => "白名单添加失败：" . $errorMessage];
    }
}

/**
 * 实例信息查询
 * @param $instance_id
 * @param $params
 * @return array|mixed
 * @author tuhx
 * @copyright https://www.kkidc.com 2024
 * @version 1.0
 * @modified at 2024/6/21 17:03
 */
function kkyunecs_getInfo($instance_id, $params)
{
    $header = ["Content-Type" => "application/json; charset=utf-8", "Identity" => $params["server_username"]];
    $url    = $params["server_host"] . "/api/v1/instance/info";
    $args   = Sign::BuildRequestArgs([
        'instance_id' => $instance_id,
    ], $params["server_password"]);
    $res    = kkyunecs_Curl($url, $args, $header);
    if (isset($res["code"]) && $res["code"] == 200) {
        return $res['data'];
    }
    return [];
}

/**
 * 更新数据
 * @param $info
 * @param $params
 * @throws \think\Exception
 * @throws \think\exception\PDOException
 * @author tuhx
 * @copyright https://www.kkidc.com 2024
 * @version 1.0
 * @modified at 2024/6/21 18:30
 */
function kkyunecs_updateInfo($info, $params)
{
    $ip                    = [];
    $ip[]                  = $info['intranet_ip'];
    $update["dedicatedip"] = $info['ip'];
    $update['assignedips'] = implode(',', $ip);
    $update['password']    = cmf_encrypt(Aes::EcbDecrypt($info['pwd'], $params["server_password"]));
    if (!empty($info['end_time'])) {
        $update['nextduedate'] = strtotime("{$info['end_time']}");
    }
    $update['username'] = $info['username'];
    $update['os']       = $info['system_name'];
    \think\Db::name('host')->where('id', $params['hostid'])->update($update);
}

/**
 * 升级配置
 * @param $params
 * @return array|mixed
 * @author linyj
 * @since 2025/5/11
 */
function kkyunecs_upgradeConfig($params)
{
    $post = input('post.');
    if (empty($post['type'])) { // 升级类型
        return ["status" => "error", "msg" => "获取升级参数错误"];
    }
    // 获取当前实例配置信息
    $field = [
        'hco.configid,hco.optionid,hco.qty',
        'pco.linkage_pid,pco.linkage_top_pid,pco.option_name as option_name,pco.id as oid,pco.option_type,pco.qty_maximum',
        'pcos.option_name as suboption_name,pcos.id as subid,h.billingcycle,h.flag,pri.*,pco.qty_stage,pco.unit',
    ];
    $insConfigOption = \think\Db::name("host")->alias("h")
        ->field($field)
        ->leftJoin("host_config_options hco", "h.id = hco.relid")
        ->leftJoin("product_config_options pco", "pco.id = hco.configid")
        ->leftJoin("product_config_options_sub pcos", "pcos.id = hco.optionid")
        ->leftJoin("pricing pri", "pri.relid = pcos.id")
        ->where("h.id", $params['hostid'])
        ->where("h.uid", $params['uid'])
        ->where("pri.type", "configoptions")
        ->select()
        ->toArray();
    // 获取机器对应商品的所有配置
    $configoptions_logic = new \app\common\logic\ConfigOptions();
    $configOption = $configoptions_logic->getConfigInfo($params['productid']);

    // 获取机器配置
    $dataDiskCount = $sysDiskSize = $dataDiskSize = 0;
    $cpuModel = $cpuNum = $memory = $bandwidth = $protect = $sysDisk = $dataDisk = [];
    foreach( $insConfigOption as $value) {
        $optionName = isset($value['option_name']) ? explode('|', $value['option_name']) : [];
        if (empty($optionName[0])) {
            continue;
        }
        // 机器的当前配置
        if ($optionName[0] == "cpu_model_id") {
            $cpuModel = $value;
        }
        if ($optionName[0] == "cpu_num") {
            $cpuNum = $value;
        }
        if ($optionName[0] == "memory") {
            $memory = $value;
        }
        if ($optionName[0] == "bandwidth") {
            $bandwidth = $value;
        }
        if ($optionName[0] == "protect") {
            $protect = $value;
        }
        if ($optionName[0] == "system_disk_data") {
            $sysDisk = $value;
            $subOptionName = isset($value['suboption_name']) ? explode('|', $value['suboption_name']) : [];
            if (isset($subOptionName[0]) && $subOptionName[0] > 0) {
                $sysDiskSize = intval($subOptionName[0]);
            }
        }
        if ($optionName[0] == "data_disks_data") {
            $dataDisk = $value;
            $subOptionName = isset($value['suboption_name']) ? explode('|', $value['suboption_name']) : [];
            if (isset($subOptionName[0]) && $subOptionName[0] > 0) {
                $dataDiskCount++;
                $dataDiskSize = intval($subOptionName[0]);
            }
        }
    }

    $config = [];
    if ($post['type'] == "upgrade_ins") {
        if (empty($cpuModel) || empty($cpuNum) || empty($memory)) {
            return ["status" => "error", "msg" => "机器信息错误"];
        }

        $insCpuNum = $params['configoptions']['cpu_num'] ?? 0; // 当前机型核心数
        $insMemory = $params['configoptions']['memory'] ?? 0; // 当前机型内存
        // 判断机型是单选还是层级联动
        if ($cpuModel['option_type'] == 6) { // 单选 todo 是否有其他类型的单选
            foreach ($configOption as $value) {
                if ($value['id'] == $memory['oid']) {
                    foreach ($value['sub'] as $subOption) { // 获取内存下的单选项
                        if ($subOption['option_name_first'] >= $insMemory) {
                            if (!isset($config[$insCpuNum])) {
                                $config[$insCpuNum] = [
                                    'id'          => $cpuNum['subid'],
                                    'config_id'   => $cpuNum['oid'],
                                    'cpu_num'     => $insCpuNum,
                                    'option_name' => $insCpuNum . '核',
                                    'memory'      => [],
                                ];
                            }
                            $config[$insCpuNum]['memory'][] = [
                                'id'          => $subOption['id'],
                                'config_id'   => $subOption['config_id'],
                                'memory'      => $subOption['option_name_first'],
                                'option_name' => $subOption['option_name'],
                            ];
                        }
                    }
                }
            }
            $config = array_merge($config);
        } else if ($cpuModel['option_type'] == 20) { // 机型联动
            foreach ($configOption as $value) {
                if ($value['linkage_pid'] == $cpuModel['oid']) { // 当前机器对应机型下的核心数
                    foreach ($value['sub'] as $subOption) {
                        if ($subOption['option_name_first'] >= $insCpuNum) {
                            if (!isset($config[$subOption['option_name_first']])) {
                                $config[$subOption['option_name_first']] = [
                                    'id'          => $subOption['id'], // product_config_options_sub.id
                                    'config_id'   => $subOption['config_id'], // product_config_options.id
                                    'cpu_num'     => $subOption['option_name_first'],
                                    'option_name' => $subOption['option_name'],
                                    'memory'      => [],
                                ];
                            }
                        }
                    }
                }
            }
            foreach ($config as $key => $conf) {
                foreach ($configOption as $value) {
                    if ($value['linkage_pid'] == $conf['config_id']) { // 核心数下的内存
                        foreach ($value['sub'] as $subOption) {
                            if ($subOption['linkage_pid'] == $conf['id'] && $subOption['option_name_first'] >= $insMemory) {
                                $config[$key]['memory'][] = [
                                    'id'          => $subOption['id'],
                                    'config_id'   => $subOption['config_id'],
                                    'memory'      => $subOption['option_name_first'],
                                    'option_name' => $subOption['option_name'],
                                ];
                            }
                        }
                    }
                }
            }
            $config = array_merge($config);
        }
    } elseif ($post['type'] == "upgrade_bandwidth") {
        if (empty($bandwidth)) {
            return ["status" => "error", "msg" => "机器信息错误"];
        }
        $insBandwidth = $params['configoptions']['bandwidth'] ?? 0; // 当前实例带宽
        $minBandwidth = max($insBandwidth, $bandwidth['qty_minimum']);
        if ($bandwidth['option_type'] == 15 || $bandwidth['option_type'] == 11) {
            // 15-数量（阶梯计费）、11-带宽范围
            $config = [
                'min'       => $minBandwidth,
                'max'       => $bandwidth['qty_maximum'],
                'step'      => $bandwidth['qty_stage'] <= 0 ? 1 : $bandwidth['qty_stage'],
                'id'        => $bandwidth['optionid'],
                'config_id' => $bandwidth['configid'],
            ];
        }
    } elseif ($post['type'] == "upgrade_protect") {
        if (empty($protect)) {
            return ["status" => "error", "msg" => "机器信息错误"];
        }
        if ($protect['option_type'] != 10) {
            // todo 除了10还有其他单选配置吗
            return ["status" => "error", "msg" => "机器信息错误"];
        }
        $insProtect = $params['configoptions']['protect'] ?? 0; // 当前实例防护
        // 获取防护配置
        foreach ($configOption as $value) {
            if ($value['id'] == $protect['oid']) {
                foreach ($value['sub'] as $subOption) {
                    if ($subOption['option_name_first'] > $insProtect) {
                        $config[] = [
                            'id'          => $subOption['id'],
                            'config_id'   => $subOption['config_id'],
                            'protect'     => $subOption['option_name_first'],
                            'option_name' => $subOption['option_name'],
                        ];
                    }
                }
            }
        }
    } elseif ($post['type'] == "upgrade_add_disk") {
        if ($dataDisk['option_type'] == 15 || $dataDisk['option_type'] == 11 || $dataDisk['option_type'] == 19) {
            return ["status" => "error", "msg" => "暂不支持磁盘梯度配置升级"];
        }

        $limitCount = 1; // todo 魔方财务只支持1个数据盘
        if ($limitCount <= $dataDiskCount) {
            return ["status" => "error", "msg" => "数据盘已达上限，不可添加"];
        }
        $_res = kkyunecs_diskList($params, false);
        if (empty($_res) || $_res['status'] != 'success' || empty($_res['data']) || empty($_res['data']['list'])) {
            return ["status" => "error", "msg" => "磁盘配置错误，请联系管理员"];
        }
        if ($_res['data']['total'] >= 2) {
            return ["status" => "error", "msg" => "平台已添加数据盘，请联系管理员"];
        }
        if ($dataDisk['option_type'] == 15 || $dataDisk['option_type'] == 11 || $dataDisk['option_type'] == 19) {
            $optionId = 0;
            foreach ($configOption as $value) {
                if ($value['id'] == $dataDisk['oid']) {
                    $optionId = $value['id'];
                    $configData = [
                        'min'         => 0,
                        'max'         => 0,
                        'step'        => $value['qty_stage'] <= 0 ? 1 : $value['qty_stage'],
                        'id'          => 0,
                        'config_id'   => $value['id'],
                    ];
                    $configList = [];
                    for ($i=0; $i < count($value['sub']); $i++) {
                        if ($value['sub'][$i]['qty_maximum'] == 0) {
                            continue;
                        }
                        if (!isset($configList[$i-1])) {
                            $configList[$i] = [
                                'qty_minimum' => $value['sub'][$i]['qty_minimum'],
                                'qty_maximum' => $value['sub'][$i]['qty_maximum'],
                            ];
                        } else {
                            $lastConfig = &$configList[$i-1];
                            if ($lastConfig['qty_maximum'] + 1 == $value['sub'][$i]['qty_minimum']) {
                                $lastConfig['qty_maximum'] = $value['sub'][$i]['qty_maximum'];
                            } else {
                                $configList[$i] = [
                                    'qty_minimum' => $value['sub'][$i]['qty_minimum'],
                                    'qty_maximum' => $value['sub'][$i]['qty_maximum'],
                                ];
                            }
                        }
                    }
                    if (count($configList) != 1) {
                        return ["status" => "error", "msg" => "磁盘配置错误，请联系管理员"];
                    }
                    $configList = current($configList);
                    // 获取磁盘配置的最大值和最小值
                    $configData['min'] = $configList['qty_minimum'];
                    $configData['max'] = $configList['qty_maximum'];
                }
            }
            if (!empty($configData)) {
                $config = [
                    'type'       => 2,
                    'config_id'  => $optionId,
                    'disk_count' => $dataDiskCount,
                    'max_count'  => $limitCount,
                    'list'       => $configData,
                ];
            }
        } elseif ($dataDisk['option_type'] == 13) { // 单选按钮
            $list = [];
            $optionId = 0;
            foreach ($configOption as $value) {
                if ($value['id'] == $dataDisk['oid']) {
                    $optionId = $value['id'];
                    foreach ($value['sub'] as $subOption) {
                        if ($subOption['option_name_first'] == 0) {
                            continue;
                        }
                        $list[] = [
                            'id'    => $subOption['id'],
                            'value' => $subOption['option_name'],
                        ];
                    }
                }
            }
            $config = [
                'type'       => 1, // 1-单选，2-阶梯
                'config_id'  => $optionId,
                'disk_count' => $dataDiskCount,
                'max_count'  => $limitCount,
                'list'       => $list,
            ];
        }
    } elseif ($post['type'] == "upgrade_expand_disk") {
        if (empty($post['identity'])) {
            return ["status" => "error", "msg" => "请选择升级的磁盘"];
        }
        // 获取磁盘信息
        $diskRes = kkyunecs_diskInfo($params,$post['identity']);
        if (!isset($diskRes["code"]) || $diskRes["code"] != 200) {
            return ["status" => "error", "msg" => $diskRes["msg"] ?? "磁盘信息不存在"];
        }
        $diskInfo   = $diskRes['data'];
        $diskSize   = $diskInfo['disk_size'] ?? 0; // 当前磁盘大小
        $configId   = $diskInfo['disk_property'] == 1 ? $sysDisk['configid'] : $dataDisk['configid'];
        $diskConfig = $diskInfo['disk_property'] == 1 ? $sysDisk : $dataDisk;
        if (empty($sysDisk) && $diskInfo['disk_property'] == 1) {
            return ["status" => "error", "msg" => "暂无可升级的配置"];
        }
        if (empty($dataDisk) && $diskInfo['disk_property'] == 2) {
            return ["status" => "error", "msg" => "暂无可升级的配置"];
        }
        if ($diskInfo['disk_property'] == 2 && $dataDiskCount == 0) {
            return ["status" => "error", "msg" => "暂无可升级的磁盘"];
        }
        if ($diskInfo['disk_property'] == 1 && $diskInfo['disk_size'] != $sysDiskSize) {
            return ["status" => "error", "msg" => "暂无可升级的磁盘"];
        }
        if ($diskInfo['disk_property'] == 2 && $diskInfo['disk_size'] != $dataDiskSize) {
            return ["status" => "error", "msg" => "暂无可升级的磁盘"];
        }
        if ($diskConfig['option_type'] == 13) {
            // 13-系统盘单选容量
            $list = [];
            $subOptions = \think\Db::name("product_config_options_sub")->where("config_id", $configId)
                ->where("hidden", 0)->order("sort_order", "ASC")->order("id asc")->select()->toArray();
            foreach ($subOptions as $s) {
                if ($s['config_id'] == $configId) {
                    $sName = isset($s['option_name']) ? explode('|', $s['option_name']) : [];
                    if (empty($sName) || ($diskInfo['disk_property'] == 1 && $sName[0] <= $diskSize) ||
                        ($diskInfo['disk_property'] == 2 && $sName[0] <= $diskSize)) {
                        continue;
                    }
                    $list[] = [
                        'id'    => $s['id'],
                        'value' => (int)$sName[0],
                    ];
                }
            }
            $config = [
                'type'      => 1, // 1-固定 2-阶梯范围
                'list'      => $list,
                'config_id' => $diskConfig['configid'],
            ];
        }
    }

    if (empty($config)) {
        return ["status" => "error", "msg" => "暂无可升级的配置"];
    }

    return ["status" => "success", "msg" => "请求成功", 'data' => $config];
}

/**
 * 获取升级价格
 * @param $params
 * @return array|mixed
 * @author linyj
 * @since 2025/5/11
 */
function kkyunecs_upgradePrice($params)
{
    $post = input('post.');
    if (empty($post['type'])) {
        return ["status" => "error", "msg" => "获取升级参数错误"];
    }
    if (empty($post['config_options'])) {
        return ["status" => "error", "msg" => "获取升级参数错误"];
    }

    $configOptions = $post['config_options'];
    $optionData = [];
    if ($post['type'] == "upgrade_ins" || $post['type'] == "upgrade_protect" || $post['type'] == "upgrade_add_disk") {
        foreach ($configOptions as $key => $value) {
            $optionData = \think\Db::name("product_config_options")->alias("pco")
                ->leftJoin("product_config_options_sub pcos", "pcos.config_id = pco.id")
                ->leftJoin("pricing pri", "pri.relid = pcos.id")
                ->field("pco.linkage_pid,pco.linkage_top_pid")
                ->field("pco.option_name as option_name,pco.id as oid,pco.option_type,pcos.option_name as suboption_name,pcos.id as subid,pri.*,pco.qty_stage,pco.unit")
                ->where("pco.id", $key)
                ->where("pcos.id", $value)
                ->where("pri.type", "configoptions")
                ->find();
        }
    }
    if ($post['type'] == "upgrade_bandwidth") {
        $optionData = kkyunecs_upgradeBandwidthParamsCheck($configOptions, $params);
        if (empty($optionData['status'])) {
            return ["status" => "error", "msg" => $optionData['msg'] ?? "升级配置不存在"];
        }
    }
    if ($post['type'] == "upgrade_expand_disk") {
        if (empty($post['identity'])) {
            return ["status" => "error", "msg" => "请选择升级的磁盘"];
        }
        $optionData = kkyunecs_upgradeExpandDiskParamsCheck($configOptions, $params, $post['identity']);
        if (empty($optionData['status'])) {
            return ["status" => "error", "msg" => $optionData['msg'] ?? "升级配置不存在"];
        }
    }
    if (empty($optionData)) {
        return ["status" => "error", "msg" => "升级配置不存在"];
    }

    $promo_code = $post["promo_code"] ?? "";
    $percent_value = $post["resource_percent_value"] ?: "";
    $currencyid = isset($data["currencyid"]) ? intval($data["currencyid"]) : 1;
    $payment = \think\Db::name("host")->where("id", $params['hostid'])->value("payment");

    // 获取升级价格
    $upgrade_logic = new \app\common\logic\Upgrade();
    $res = upgradeConfigCommon($params['hostid'], $configOptions, $currencyid, false, $promo_code, $payment, false, $percent_value);
    if ($res['status'] != 200) {
        return ["status" => "error", "msg" => $res['msg'] ?? "升级价格获取失败"];
    }

    $data = [
        'price' => round($res['data']['total'], 2),
    ];

    return ["status" => "success", "msg" => "请求成功", 'data' => $data];
}

/**
 * 生成实例升级订单
 * @param $params
 * @return array|mixed
 * @author linyj
 * @since 2025/5/11
 */
function kkyunecs_upgradeInsOrder($params)
{
    $post = input('post.');
    $instance_id = kkyunecs_GetInstanceID($params);
    if (empty($instance_id)) {
        return ["status" => "error", "msg" => "服务器信息错误"];
    }
    if (empty($post['config_options'])) {
        return ["status" => "error", "msg" => "获取升级参数错误"];
    }

    $cpuNum = $memory = 0;
    $configOptions = $post['config_options'];
    foreach ($configOptions as $key => $value) {
        $optionData = \think\Db::name("product_config_options")->alias("pco")
            ->leftJoin("product_config_options_sub pcos", "pcos.config_id = pco.id")
            ->leftJoin("pricing pri", "pri.relid = pcos.id")
            ->field("pco.linkage_pid,pco.linkage_top_pid")
            ->field("pco.option_name as option_name,pco.id as oid,pco.option_type,pcos.option_name as suboption_name,pcos.id as subid,pri.*,pco.qty_stage,pco.unit")
            ->where("pco.id", $key)
            ->where("pcos.id", $value)
            ->where("pri.type", "configoptions")
            ->find();
        if (empty($optionData)) {
            return ["status" => "error", "msg" => "升级配置不存在"];
        }
        $optionName = explode("|", $optionData['option_name']);
        $subOptionName = explode("|", $optionData['suboption_name']);
        if (empty($optionName[0]) || empty($subOptionName[0])) {
            return ["status" => "error", "msg" => "升级配置不存在"];
        }
        if ($optionName[0] == 'cpu_num') {
            $cpuNum = $subOptionName[0];
        }
        if ($optionName[0] == 'memory') {
            $memory = $subOptionName[0];
        }
    }
    if (empty($cpuNum) || empty($memory)) {
        return ["status" => "error", "msg" => "升级配置不存在"];
    }
    // 判断是否有升级
    $insCpuNum = $params['configoptions']['cpu_num'] ?? 0; // 当前机型核心数
    $insMemory = $params['configoptions']['memory'] ?? 0; // 当前机型内存
    if (empty($insMemory) || empty($insCpuNum)) {
        return ["status" => "error", "msg" => "服务器信息错误"];
    }
    if (($cpuNum == $insCpuNum && $memory == $insMemory) || ($cpuNum < $insCpuNum || $memory < $insMemory)) {
        return ["status" => "error", "msg" => "请正确选择升级配置"];
    }

    // 检测是否允许升级
    $checkRes = kkyunecs_upgradeCheck($instance_id, $cpuNum,  $memory, $params);
    if (!isset($checkRes["code"]) || $checkRes["code"] != 200) {
        return ["status" => "error", "msg" => $checkRes["msg"] ?? "升级失败"];
    }

    $promo_code = $post["promo_code"] ?? "";
    $percent_value = $post["resource_percent_value"] ?: "";
    $currencyId = 1; // 货币类型
    $payment = \think\Db::name("host")->where("id", $params['hostid'])->value("payment");

    try {
        // 添加升级订单
        $upgrade_logic = new \app\common\logic\Upgrade();
        $re = upgradeConfigCommon($params['hostid'], $configOptions, $currencyId, false, $promo_code, $payment, true, $percent_value);
        if (!isset($re['status']) || $re['status'] != 200) {
            return ["status" => "error", "msg" => $re['msg'] ?? "提交失败"];
        }
        return ["status" => "success", "msg" => "提交成功，去支付", 'data' => $re['data'] ?? []];
    } catch (\Exception $ex) {
        return ["status" => "error", "msg" => $ex->getMessage()];
    }
}

/**
 * 升级校验
 * @param $params
 * @return array|mixed
 * @author linyj
 * @since 2025/5/11
 */
function kkyunecs_upgradeCheck($instance_id, $cpuNum, $memory, $params)
{
    $header = ["Content-Type" => "application/json; charset=utf-8", "Identity" => $params["server_username"]];
    $url    = $params["server_host"] . "/api/v1/upgrade_check";
    $args   = Sign::BuildRequestArgs([
        'instance_id' => $instance_id,
        'cpu_num'     => (int)$cpuNum,
        'memory'      => (int)$memory,
    ], $params["server_password"]);
    return kkyunecs_Curl($url, $args, $header);
}

/**
 * 获取价格/下单
 * @param $hid
 * @param $configoptions
 * @param $currencyid
 * @param $admin
 * @param $promo_code
 * @param $payment
 * @param $checkout
 * @param $percent_value
 * @return array
 * @throws \think\db\exception\DataNotFoundException
 * @throws \think\db\exception\ModelNotFoundException
 * @throws \think\exception\DbException
 */
function upgradeConfigCommon($hid, $configoptions, $currencyid, $admin = false, $promo_code = "", $payment = "", $checkout = false, $percent_value = "")
{
    $upgrade_logic = new \app\common\logic\Upgrade();
    $gateways = array_column(gateway_list(), "name");
    if (!in_array($payment, $gateways)) {
        $payment = $gateways[0];
    }
    $data = [];
    $desc = "";
    $currency = (new Currencies())->getCurrencies("id,code,prefix,suffix", $currencyid)[0];
    $host = \think\Db::name("host")->alias("h")->field("concat(pg.name, \"-\" , p.name) as name,p.name as pname,h.uid,h.regdate,h.billingcycle,h.flag,
            p.pay_type,h.firstpaymentamount,h.amount,h.domain,h.nextduedate,h.payment,p.id as pid,p.down_configoption_refund,p.api_type,p.upstream_price_type,p.upstream_price_value,p.upstream_pid")->leftJoin("products p", "h.productid = p.id")->leftJoin("product_groups pg", "pg.id = p.gid")->where("h.id", $hid)->find();
    if ($host["api_type"] == "zjmf_api" && $host["upstream_pid"] > 0 && $host["upstream_price_type"] == "percent") {
        $is_zjmf_api = true;
    } else {
        $is_zjmf_api = false;
    }
    $uid = $host["uid"];
    if ($checkout && !$admin && request()->uid != $uid) {
        return ["status" => 400, "msg" => "非法操作"];
    }
    $regdate = $host["regdate"];
    $old_paytype = json_decode($host["pay_type"], true);
    $billingcycle = $host["billingcycle"];
    $product_name = $host["pname"];
    $pid = $host["pid"];
    $duetime = $host["nextduedate"];
    $surplustime = $duetime - time();
    $surplusDay = ceil($surplustime / 86400); // 剩余服务天数
    // 计算付款周期总服务天数
    $periodDay = 30;
    if ($billingcycle == "monthly") {
        $periodDay = $periodDay*1;
    } elseif ($billingcycle == "quarterly") {
        $periodDay = $periodDay*3;
    } elseif ($billingcycle == "annually") {
        $periodDay = $periodDay*12;
    } else {
        return ["status" => 400, "msg" => "暂不支持当前付费周期商品升级"];
    }

    $surplusProportion = round($surplusDay / $periodDay, 5); // 剩余天数占比
    if ($checkout && $old_paytype["pay_type"] != "free" && $old_paytype["pay_type"] != "onetime") {
        if ($surplustime < 0) {
            $surplustime = 0;
        }
    }
    if ($host["api_type"] == "resource" && function_exists("resourceUserGradePercent")) {
        $old_grade = \think\Db::name("host")->where("id", $hid)->value("agent_grade");
        $old_grade = bcdiv($old_grade, 100, 20);
        $grade = resourceUserGradePercent($uid, $pid);
        $grade = bcdiv($grade, 100, 20);
    }
    $base_configoptions = $configoptions;
    $configoptions = filterConfigOptions($pid, $configoptions);
    $diff_configoptions = array_keys(array_diff($configoptions, $base_configoptions));
    if (!empty($diff_configoptions)) {
        return ["status" => 400, "msg" => "升级参数错误"];
    }
    $diff_configoptions_yes = array_keys($base_configoptions);
//    $configoptions = filterDelConfigOptions($base_configoptions, $configoptions, $hid);
    $configoptions = subjoinConfigOptions($hid, $configoptions);

    bcscale(20);
    $alloption = [];
    $diff_pricing = 0;
    $product_pricings = \think\Db::name("pricing")->where("type", "product")->where("currency", $currencyid)->where("relid", $pid)->find();
    $product_pricing = bcadd($product_pricings[$billingcycle], $product_pricings[config("price_type")[$billingcycle][1]], 2);
    $old_option_total = $new_option_total = $product_pricing > 0 ? $product_pricing : 0;
    foreach ($configoptions as $k => $v) {
        $options1 = \think\Db::name("product_config_options")->where("id", $k)->find();
        $option_type = $options1["option_type"];
        $desc .= "-" . $options1["option_name"] . "-";
        // 判断层级联动且是核心数时 获取对应的核心的子项
        $tempOptionName = explode('|', $options1["option_name"])[0];

        if (judgeQuantity($option_type)) {
            $old_sub = \think\Db::name("host_config_options")->field("optionid,qty")->where("relid", $hid)->where("configid", $k)->find();
            if (!empty($old_sub)) {
                $old_subid = $old_sub["optionid"];
                $old_sub_option = \think\Db::name("product_config_options_sub")->where("id", $old_subid)->value("option_name");
                $qty = $old_sub["qty"];
                if (judgeQuantityStage($option_type)) {
                    $sum = quantityStagePrice($k, $currencyid, $qty, $billingcycle);
                    $old_sub_pricing = $sum[0];
                    $old_pricing_base = 0;
                } else {
                    $old_pricing = \think\Db::name("pricing")->where("type", "configoptions")->where("currency", $currencyid)->where("relid", $old_subid)->find();
                    $old_pricing_base = floatval($old_pricing[$billingcycle]);
                    $old_sub_pricing = bcmul($old_pricing_base, $qty, 20);
                }
            } else {
                $qty = 0;
                $old_sub_option = "";
                $old_sub_pricing = 0;
                $old_pricing_base = 0;
            }
            $options = \think\Db::name("product_config_options_sub")->alias("pcos")->field("pco.id as oid,pcos.id as sub_id,pcos.option_name as suboption_name,pcos.qty_minimum,pcos.qty_maximum,pco.option_type,pco.option_name as option_name,pco.qty_minimum as min,pco.qty_maximum as max,pco.is_discount,p.*,pco.is_rebate,pco.qty_stage,pco.unit")->leftJoin("product_config_options pco", "pco.id = pcos.config_id")->leftJoin("pricing p", "p.relid = pcos.id")->where("pcos.config_id", $k)->where("p.type", "configoptions")->where("currency", $currencyid)->where("pcos.hidden", 0)->where("pco.hidden", 0)->select()->toArray();
            $option_filter = [];
            $diff_sub = $diff_sub_surplustime = 0;
            if (!empty($options[0])) {
                foreach ($options as $option) {
                    $min = $option["qty_minimum"];
                    $max = $option["qty_maximum"];
                    if ($v >= 0 && $option["min"] <= $v && $v <= $option["max"] && $min <= $v && $v <= $max) {
                        $new_sub_pricing = $option[$billingcycle] <= 0 ? 0 : $option[$billingcycle];
                        if (judgeQuantityStage($option["option_type"])) {
                            $sum = quantityStagePrice($option["oid"], $currencyid, $v, $billingcycle);
                            $new_sub_pricing_total = $sum[0];
                        } else {
                            if ($qty <= $v) {
                                $new_sub_pricing_total = bcmul($new_sub_pricing, $v - $qty) + $old_sub_pricing;
                            } else {
                                $new_sub_pricing_total = bcmul($old_pricing_base, $v - $qty) + $old_sub_pricing;
                            }
                        }
                        if ($is_zjmf_api) {
                            $old_sub_pricing = $old_sub_pricing * $host["upstream_price_value"] / 100;
                            $new_sub_pricing_total = $new_sub_pricing_total * $host["upstream_price_value"] / 100;
                        }
                        if ($host["api_type"] == "resource") {
                            $old_sub_pricing = $old_sub_pricing * $old_grade;
                            $new_sub_pricing_total = $new_sub_pricing_total * $grade;
                        }
                        if (!empty($percent_value)) {
                            $old_sub_pricing = $old_sub_pricing * $percent_value;
                            $new_sub_pricing_total = $new_sub_pricing_total * $percent_value;
                        }
                        $diff_sub = bcsub($new_sub_pricing_total, $old_sub_pricing, 20);
                        $old_option_total += $old_sub_pricing;
                        $new_option_total += $new_sub_pricing_total;
                        $option_filter["old_sub_pricing"] = $old_sub_pricing;
                        $option_filter["old_sub_pricing_base"] = $old_sub_pricing;
                        $option_filter["new_sub_pricing"] = $new_sub_pricing_total;
                        $option_filter["new_sub_pricing_base"] = $new_sub_pricing_total;
                        $option_filter["diff_sub"] = $diff_sub;
                        if ($billingcycle == "onetime" || $billingcycle == "free") {
                            $diff_sub_surplustime = $diff_sub;
                        } else {
                            $diff_sub_surplustime = bcdiv(bcmul($diff_sub, $surplusDay, 3), $periodDay, 2);
                        }
                        $diff_sub_surplustime = bcsub($diff_sub_surplustime, 0, 2);
                        $suboption_name = $option["suboption_name"];
                        $option_name = $option["option_name"];
                        $option_filter["id"] = $option["oid"];
                        $option_filter["option_name"] = explode("|", $option_name)[1] ? explode("|", $option_name)[1] : $option_name;
                        $option_filter["suboption_name"] = explode("|", $suboption_name)[1] ? explode("|", $suboption_name)[1] : $suboption_name;
                        $option_filter["old_qty"] = $qty . $option["unit"];
                        $option_filter["qty"] = $v;
                        $option_filter["option_type"] = $option["option_type"];
                        $option_filter["is_discount"] = $option["is_discount"];
                        $option_filter["suboption_price"] = $new_sub_pricing;
                        $new_suboption_id = $option["sub_id"];
                        $option_filter["suboption_id"] = $new_suboption_id;
                        $option_filter["diff_sub_pricing"] = $diff_sub_surplustime;
                        $option_filter["old_suboption_id"] = $old_subid;
                        $option_filter["is_rebate"] = $option["is_rebate"];
                        $option_filter["qty_stage"] = $option["qty_stage"];
                        $option_filter["unit"] = $option["unit"];
                        $option_filter["oid"] = $option["oid"];
                        break;
                    }
                }
            }
            if (!empty($option_filter)) {
                if ($v != $qty) {
                    $paid = $diff_sub_surplustime <= 0 ? "Y" : "N";
                    $upgrade_item = ["original_value" => $k . "=>" . $old_subid . ":" . $qty, "new_value" => $new_suboption_id . ":" . $v, "recurring_change" => $diff_sub, "paid" => $paid, "amountdue" => $diff_sub_surplustime, "invoices_item_description" => lang("OPTIONS_UPGRADE") . ":" . $product_name . "(" . $host["domain"] . ")" . "\n" . $option_filter["option_name"] . "数量:" . $qty . " => " . $v, "upgrade_description" => $option_name . ":" . $old_sub_option . "(" . $qty . ")=>" . $suboption_name . "(" . $v . ")"];
                    $option_filter["upgrade_item"] = $upgrade_item;
                    $diff_pricing = bcadd($diff_pricing, $diff_sub_surplustime, 2);
                    $alloption[] = $option_filter;
                } else {
                    $option_filter["upgrade_item"] = [];
                }
            }
        } else {
            $old_sub = \think\Db::name("host_config_options")->field("optionid,qty")->where("relid", $hid)->where("configid", $k)->find();
            if (!empty($old_sub)) {
                $old_subid = $old_sub["optionid"];
                $old_sub_option = \think\Db::name("product_config_options_sub")->where("id", $old_subid)->value("option_name");
                $old_pricing = \think\Db::name("pricing")->where("type", "configoptions")->where("currency", $currencyid)->where("relid", $old_subid)->find();
                $old_sub_pricing = floatval($old_pricing[$billingcycle]);
                $is_yes = false;
                if (judgeYesNo($option_type) && in_array($k, $diff_configoptions_yes) && $old_sub["qty"] == 0) {
                    $old_sub_pricing = 0;
                    $is_yes = true;
                }
            } else {
                $old_sub_option = "";
                $old_sub_pricing = 0;
            }

            if ($v) {
                $option = \think\Db::name("product_config_options_sub")->alias("pcos")->field("pco.id as oid,pcos.option_name as suboption_name,pco.option_type,pco.option_name as option_name,pcos.id as suboption_id,pco.is_discount,p.*,pco.is_rebate,pco.qty_stage,pco.unit")->leftJoin("product_config_options pco", "pco.id = pcos.config_id")->leftJoin("pricing p", "p.relid = pcos.id")->where("pcos.id", $v)->where("pcos.config_id", $k)->where("p.type", "configoptions")->where("p.currency", $currencyid)->where("pcos.hidden", 0)->where("pco.hidden", 0)->find();
                if ($option) {
                    $new_sub_pricing = $option[$billingcycle] <= 0 ? 0 : $option[$billingcycle];
                    $is_no = false;
                    if (judgeYesNo($option_type) && in_array($k, $diff_configoptions) && $old_sub["qty"] == 1) {
                        $new_sub_pricing = 0;
                        $is_no = true;
                    }
                    if ($is_zjmf_api) {
                        $old_sub_pricing = $old_sub_pricing * $host["upstream_price_value"] / 100;
                        $new_sub_pricing = $new_sub_pricing * $host["upstream_price_value"] / 100;
                    }
                    if ($host["api_type"] == "resource") {
                        $old_sub_pricing = $old_sub_pricing * $old_grade;
                        $new_sub_pricing = $new_sub_pricing * $grade;
                    }
                    if (!empty($percent_value)) {
                        $old_sub_pricing = $old_sub_pricing * $percent_value;
                        $new_sub_pricing = $new_sub_pricing * $percent_value;
                    }
                    $diff_sub = bcsub($new_sub_pricing, $old_sub_pricing, 2);
                    $old_option_total += $old_sub_pricing;
                    $new_option_total += $new_sub_pricing;
                    $option["old_sub_pricing"] = $old_sub_pricing;
                    $option["old_sub_pricing_base"] = $old_sub_pricing;
                    $option["new_sub_pricing"] = $new_sub_pricing;
                    $option["new_sub_pricing_base"] = $new_sub_pricing;
                    $option["diff_sub"] = $diff_sub;
                    if ($billingcycle == "onetime" || $billingcycle == "free") {
                        $diff_sub_surplustime = $diff_sub;
                    } else {
                        $diff_sub_surplustime = bcdiv(bcmul($diff_sub, $surplusDay, 3), $periodDay, 2);
                    }
                    $diff_sub_surplustime = bcsub($diff_sub_surplustime, 0, 2);
                    $suboption_name = $option["suboption_name"];
                    $suboption_name = explode("|", $suboption_name)[1] ? explode("|", $suboption_name)[1] : $suboption_name;
                    $option["suboption_name"] = $is_no ? "否" : (judgeYesNo($option_type) ? "是" : implode(" ", explode("^", $suboption_name)));
                    $option_name = $option["option_name"];
                    $option_name = explode("|", $option_name)[1] ? explode("|", $option_name)[1] : $option_name;
                    $option["option_name"] = implode(" ", explode("^", $option_name));
                    $option["diff_sub_pricing"] = $diff_sub_surplustime;
                    $option["old_suboption_id"] = $old_subid;
                    $option["suboption_price"] = $new_sub_pricing;
                    unset($option[$billingcycle]);

                    if ($v != $old_subid || $is_no || $is_yes) {
                        $paid = $diff_sub_surplustime <= 0 ? "Y" : "N";
                        $upgrade_item = ["original_value" => $k . "=>" . $old_subid, "new_value" => judgeYesNo($option_type) ? $v . ":" . ($is_yes ? 1 : 0) : $v, "recurring_change" => $diff_sub, "paid" => $paid, "amountdue" => $diff_sub_surplustime, "invoices_item_description" => lang("OPTIONS_UPGRADE") . ":" . $product_name . "\n" . $option["option_name"] . ":" . $old_sub_option . "(" . $old_subid . ") => " . $suboption_name . "(" . $v . ")", "upgrade_description" => $option_name . ":" . $old_sub_option . "=>" . $suboption_name];
                        $option["upgrade_item"] = $upgrade_item;
                        $old_sub_option = explode("|", $old_sub_option)[1] ? explode("|", $old_sub_option)[1] : $old_sub_option;
                        $option["old_suboption_name"] = $is_yes ? "否" : (judgeYesNo($option_type) ? "是" : implode(" ", explode("^", $old_sub_option)));
                        $diff_pricing = bcadd($diff_pricing, $diff_sub_surplustime, 2);
                    } else {
                        $option["upgrade_item"] = [];
                    }
                    $alloption[] = $option;
                }
            } else {
                // todo 层级联动 变更核心 $v为0
                $diff_sub = bcsub(0, $old_sub_pricing, 2);
                if ($billingcycle == "onetime" || $billingcycle == "free") {
                    $diff_sub_surplustime = $diff_sub;
                } else {
                    $diff_sub_surplustime = bcdiv(bcmul($diff_sub, $surplusDay, 3), $periodDay, 2);
                }
                $tmp = \think\Db::name("product_config_options")->field("option_type,option_name,is_discount,is_rebate,qty_stage,unit")->where("id", $k)->find();
                $option_name = $tmp["option_name"];
                $option_name = explode("|", $option_name)[1] ? explode("|", $option_name)[1] : $option_name;
                $option = [];
                $option["old_sub_pricing"] = $old_sub_pricing;
                $option["old_sub_pricing_base"] = $old_sub_pricing;
                $option["new_sub_pricing"] = 0;
                $option["new_sub_pricing_base"] = 0;
                $option["diff_sub"] = $diff_sub;
                $option["id"] = $k;
                $option["option_type"] = $tmp["option_type"];
                $option["option_name"] = implode(" ", explode("^", $option_name)) ?? "";
                $option["suboption_name"] = "";
                $option["suboption_id"] = "";
                $option["diff_sub_pricing"] = $diff_sub_surplustime;
                $option["old_suboption_id"] = $old_subid ?? "";
                $option["suboption_price"] = number_format(0, 2);
                $option["is_discount"] = $tmp["is_discount"];
                $option["is_rebate"] = $tmp["is_rebate"];
                $option["qty_stage"] = $tmp["qty_stage"];
                $option["unit"] = $tmp["unit"];
                $upgrade_item = ["original_value" => $k . "=>" . $old_subid, "new_value" => $v, "recurring_change" => $diff_sub, "paid" => "Y", "amountdue" => $diff_sub_surplustime, "invoices_item_description" => lang("OPTIONS_UPGRADE") . ":" . $product_name . "\n" . $option["option_name"] . ":" . $old_sub_option . "(" . $old_subid . ") => " . $option["suboption_name"] . "(" . $v . ")", "upgrade_description" => $option_name . ":" . $old_sub_option . "=>" . $option["suboption_name"]];
                $option["upgrade_item"] = $upgrade_item;
                $option["old_suboption_name"] = $old_sub_option;
                $alloption[] = $option;
                $diff_pricing = bcadd($diff_pricing, $diff_sub_surplustime, 2);
            }
        }
    }
    $edition = getEdition();
    $flag = getSaleProductUser($host["pid"], $uid);
    $saleproducts = 0;
    if ($flag) {
        foreach ($alloption as $km => $m) {
            if (!$m["is_rebate"] && $edition) {
                continue;
            }
            if (judgeQuantity($m["option_type"]) && intval($m["old_qty"]) != intval($m["qty"]) || !judgeQuantity($m["option_type"]) && $m["old_suboption_id"] != $m["suboption_id"]) {
                if ($flag["type"] == 1) {
                    $bates = $flag["bates"] / 100;
                    if ($m["is_rebate"] || !$edition) {
                        $old_sub_pricing_sale = $m["old_sub_pricing"] * $bates;
                        $old_sub_pricing_sale_base = $m["old_sub_pricing_base"];
                        $new_sub_pricing_sale = $m["new_sub_pricing"] * $bates;
                        $new_sub_pricing_sale_base = $m["new_sub_pricing_base"];
                    } else {
                        $old_sub_pricing_sale = $m["old_sub_pricing_base"];
                        $old_sub_pricing_sale_base = $m["old_sub_pricing_base"];
                        $new_sub_pricing_sale_base = $m["new_sub_pricing_base"];
                        $new_sub_pricing_sale = 0;
                    }
                } else {
                    if ($m["is_rebate"] || !$edition) {
                        $bates = $flag["bates"] > 0 ? $flag["bates"] : 0;
                        if ($old_option_total < $bates && $bates < $new_option_total) {
                            $old_sub_pricing_sale = 0;
                            $old_sub_pricing_sale_base = 0;
                            $new_sub_pricing_sale = $m["new_sub_pricing"] - $bates * $m["new_sub_pricing"] / $new_option_total;
                            $new_sub_pricing_sale_base = $m["new_sub_pricing_base"] - $bates * $m["new_sub_pricing_base"] / $new_option_total;
                        } else {
                            if ($new_option_total < $bates) {
                                $old_sub_pricing_sale = 0;
                                $new_sub_pricing_sale = 0;
                            } else {
                                $old_sub_pricing_sale = $m["old_sub_pricing"] - $bates * $m["old_sub_pricing"] / $old_option_total;
                                $old_sub_pricing_sale_base = $m["old_sub_pricing_base"];
                                $new_sub_pricing_sale = $m["new_sub_pricing"] - $bates * $m["new_sub_pricing"] / $new_option_total;
                                $new_sub_pricing_sale_base = $m["new_sub_pricing_base"];
                            }
                        }
                    } else {
                        $old_sub_pricing_sale = $m["old_sub_pricing_base"];
                        $new_sub_pricing_sale_base = $m["new_sub_pricing_base"];
                        $new_sub_pricing_sale = 0;
                    }
                }
                $diff_sub_sale = bcsub($new_sub_pricing_sale, $old_sub_pricing_sale, 2);
                $diff_sub = $m["diff_sub"] ?? 0;
                $diff = $diff_sub - $diff_sub_sale;
                if ($billingcycle == "onetime" || $billingcycle == "free") {
                    $diff_sub_surplustime = $diff_sub_sale;
                } else {
                    $diff_sub_surplustime = bcdiv(bcmul($diff_sub_sale, $surplusDay, 3), $periodDay, 2);
                    $diff = bcdiv(bcmul($diff, $surplusDay, 3), $periodDay, 2);
                }
                $saleproducts += $diff;
                $diff_sub_surplustime = bcsub($diff_sub_surplustime, 0, 2);
                $alloption[$km]["diff_sub_pricing"] = $diff_sub_surplustime;
                $alloption[$km]["old_sub_pricing"] = $old_sub_pricing_sale;
                $alloption[$km]["old_sub_pricing_base"] = $old_sub_pricing_sale_base;
                $alloption[$km]["new_sub_pricing"] = $new_sub_pricing_sale;
                $alloption[$km]["new_sub_pricing_base"] = $new_sub_pricing_sale_base;
                if (isset($m["upgrade_item"]["recurring_change"])) {
                    $alloption[$km]["upgrade_item"]["recurring_change"] = $diff_sub_sale;
                }
            }
        }
    }
    $diff_pricing = bcsub($diff_pricing, $saleproducts, 2);
    $promoqualifies = $old_promoqualifies = false;
    $total = $discount_total = 0;
    $host_promo = \think\Db::name("host")->alias("a")->field("b.code")->leftJoin("promo_code b", "a.promoid = b.id")->where("a.id", $hid)->find();
    $old_promo = $host_promo["code"] ?: "";
    if ($old_promo) {
        $res1 = $upgrade_logic->checkUpgradePromo($old_promo, $hid, "", "", "option", true);
        if ($res1["status"] == 200) {
            $old_upgrade_value = $res1["data"]["value"];
            $old_upgrade_value_type = $res1["data"]["type"];
            $old_promo_data = $res1["data"];
            $old_promoqualifies = true;
            if (!empty($alloption)) {
                foreach ($alloption as &$v6) {
                    if ($v6["is_discount"]) {
                        if (judgeQuantity($v6["option_type"]) && intval($v6["old_qty"]) != intval($v6["qty"]) || !judgeQuantity($v6["option_type"]) && $v6["old_suboption_id"] != $v6["suboption_id"]) {
                            if ($old_upgrade_value_type == "percent") {
                                $v6["old_sub_pricing"] = $v6["old_sub_pricing"] * $old_upgrade_value / 100;
                            } elseif ($old_upgrade_value_type == "fixed") {
                                $v6["old_sub_pricing"] = $v6["old_sub_pricing"] - $old_upgrade_value > 0 ? $v6["old_sub_pricing"] - $old_upgrade_value : 0;
                            }
                        }
                    }
                    if ($old_promo_data) {
                        if (isset($v6["upgrade_item"]["recurring_change"])) {
                            $v6["upgrade_item"]["recurring_change"] = bcsub($v6["new_sub_pricing"], $v6["old_sub_pricing"], 2);
                        }
                    }
                }
            }
        }
    }
    if ($promo_code) {
        $result = $upgrade_logic->checkUpgradePromo($promo_code, $hid);
        if ($result["status"] == 200) {
            $promo = $result["data"];
            $upgrade_value = $promo["value"] >= 100 ? 100 : ($promo["value"] > 0 ? $promo["value"] : 0);
            $upgrade_value_type = $promo["type"];
            $promoqualifies = true;
            if (!empty($alloption)) {
                foreach ($alloption as &$v7) {
                    if ($v7["is_discount"]) {
                        if (judgeQuantity($v7["option_type"]) && intval($v7["old_qty"]) != intval($v7["qty"]) || !judgeQuantity($v7["option_type"]) && $v7["old_suboption_id"] != $v7["suboption_id"]) {
                            if ($upgrade_value_type == "percent") {
                                $v7["new_promo_price"] = $v7["new_sub_pricing"] * (1 - $upgrade_value / 100);
                                $v7["new_sub_pricing"] = $v7["new_sub_pricing"] * $upgrade_value / 100;
                            } else {
                                if ($upgrade_value_type = "fixed") {
                                    $v7["new_promo_price"] = bcsub($v7["new_sub_pricing"], $upgrade_value) <= 0 ? $v7["new_sub_pricing"] : $upgrade_value;
                                    $v7["new_sub_pricing"] = bcsub($v7["new_sub_pricing"], $upgrade_value) <= 0 ? 0 : bcsub($v7["new_sub_pricing"], $upgrade_value);
                                }
                            }
                        }
                    }
                    if ($promo && $promo["recurring"] == 1) {
                        if (isset($v7["upgrade_item"]["recurring_change"])) {
                            $v7["upgrade_item"]["recurring_change"] = bcsub($v7["new_sub_pricing"], $v7["old_sub_pricing"], 2);
                        }
                    }
                }
            }
        }
    }
    if ($promoqualifies || $old_promoqualifies) {
        if (!empty($alloption)) {
            foreach ($alloption as $k3 => $v3) {
                $sub_discount = $v3["new_sub_pricing"] - $v3["old_sub_pricing"];
                if ($billingcycle == "onetime" || $billingcycle == "free") {
                } else {
                    $alloption[$k3]["new_promo_price"] = bcdiv(bcmul($v3["new_promo_price"], $surplusDay, 3), $periodDay, 2);
                    $sub_discount = bcdiv(bcmul($sub_discount, $surplusDay, 3), $periodDay, 2);
                }
                $total = bcadd($total, $sub_discount);
                $discount_total = bcadd($discount_total, $alloption[$k3]["new_promo_price"]);
                $res_is_discount = \think\Db::name("product_config_options")->where("id", $v3["oid"])->where("is_discount", 1)->value("id");
                if ($res_is_discount) {
                    if (($promoqualifies || $old_promoqualifies) && !empty($v3["upgrade_item"])) {
                        $alloption[$k3]["upgrade_item"]["amountdue"] = $sub_discount;
                        $alloption[$k3]["upgrade_item"]["amount"] = $v3["suboption_price"] - $alloption[$k3]["new_promo_price"];
                        $alloption[$k3]["upgrade_item"]["item_discount"] = $alloption[$k3]["new_promo_price"];
                        $alloption[$k3]["upgrade_item"]["discount_description"] = $v3["option_name"] . lang("OPTIONS_UPGRADE_USE_PROMO") . ":" . $promo_code;
                    }
                }
            }
        }
    } else {
        $total = $diff_pricing;
    }
    $alloption_filter = [];
    $new_description = "配置项降级:";
    foreach ($alloption as $kk => $vv) {
        $vv["old_sub_pricing"] = bcsub($vv["old_sub_pricing"], 0, 2);
        $vv["new_sub_pricing"] = bcsub($vv["new_sub_pricing"], 0, 2);
        $vv["old_sub_pricing_base"] = bcsub($vv["old_sub_pricing_base"], 0, 2);
        $vv["new_sub_pricing_base"] = bcsub($vv["new_sub_pricing_base"], 0, 2);
        if (!empty($vv["upgrade_item"])) {
            $vv["qty"] = $vv["qty"] . $vv["unit"];
            $alloption_filter[] = $vv;
            $new_description .= $vv["upgrade_item"]["upgrade_description"] . "\n";
        }
    }
    $data["currency"] = $currency;
    $data["name"] = $host["name"] . "(" . $host["domain"] . ")";
    $data["payment"] = $host["payment"];
    $data["flag"] = $host["flag"];
    $data["gateway"] = gateway_list();
    $saleproducts = $saleproducts > 0 ? bcsub($saleproducts, 0, 2) : 0;
    $data["saleproducts"] = $saleproducts;
    $data["discount"] = bcsub($discount_total, 0, 2);
    $subtotal = bcadd($diff_pricing, $saleproducts, 2);
    $total = bcsub($total, 0, 2);
    $data["subtotal"] = max($subtotal, 0);
    $data["total"] = max($total, 0);
    $data["promo_code"] = $promo_code ?: "";
    $data["configoptions"] = $configoptions;
    $data["alloption"] = $alloption_filter;
    $data["billingcycle"] = $billingcycle;
    $data["billingcycle_zh"] = config("billing_cycle")[$billingcycle];
    $data["has_renew"] = $upgrade_logic->renewInvoices($hid);
    $desc .= "周期:" . $data["billingcycle_zh"];
    if ($checkout) {
        \think\Db::startTrans();
        try {
            $upgrade_logic->deleteUpgradeInvoices($hid);
            if ($promo_code && !$promoqualifies) {
                $promo_code = "";
            }
            if ($promo_code && $promoqualifies) {
                $upgradepromo = \think\Db::name("promo_code")->field("upgrade_config")->where("code", $promo_code)->find();
                $upgradeconfig = unserialize($upgradepromo["upgrade_config"]);
                $promotype = $upgradeconfig["upgrade_value_type"] ?? "";
                $promovalue = $upgradeconfig["upgrade_value"] ?? "";
                \think\Db::name("promo_code")->where("code", $promo_code)->setInc("used");
            } else {
                $promotype = "";
                $promovalue = "";
            }
            $order_data = ["uid" => $uid, "ordernum" => cmf_get_order_sn(), "status" => "Pending", "create_time" => time(), "amount" => $total <= 0 ? 0 : $total, "promo_code" => $promo_code ?? "", "promo_type" => $promotype, "promo_value" => $promovalue, "payment" => $payment];
            $invoice_data = ["uid" => $uid, "create_time" => time(), "due_time" => time(), "subtotal" => $total <= 0 ? 0 : $total, "credit" => "", "total" => $total <= 0 ? 0 : $total, "status" => $total <= 0 ? "Paid" : "Unpaid", "payment" => $payment, "type" => "upgrade", "url" => "servicedetail?id=" . $hid];
            if ($total >= 0) {
                $invoice_id = \think\Db::name("invoices")->insertGetId($invoice_data);
            } else {
                $invoice_id = 0;
            }
            $order_data["invoiceid"] = $invoice_id;
            $orderid = \think\Db::name("orders")->insertGetId($order_data);
            $upgrade_ids = [];
            foreach ($alloption_filter as $kkk => $vvv) {
                $upgrade_item_tmp = $vvv["upgrade_item"];
                if (!empty($upgrade_item_tmp)) {
                    $upgrade_data = ["uid" => $uid, "order_id" => $orderid, "type" => "configoptions", "date" => time(), "relid" => $hid, "original_value" => $upgrade_item_tmp["original_value"], "new_value" => $upgrade_item_tmp["new_value"], "new_cycle" => "", "amount" => $upgrade_item_tmp["amountdue"], "credit_amount" => "", "days_remaining" => "", "total_days_in_cycle" => "", "new_recurring_amount" => "", "recurring_change" => $upgrade_item_tmp["recurring_change"], "status" => "Pending", "paid" => $upgrade_item_tmp["paid"], "description" => $host["name"] . "(" . $host["domain"] . ")" . "\n" . $upgrade_item_tmp["upgrade_description"]];
                    $upgrade_id = \think\Db::name("upgrades")->insertGetId($upgrade_data);
                    $upgrade_ids[] = $upgrade_id;
                    $invoice_items_data = [];
                    if ($invoice_id) {
                        $invoice_items_data[] = ["invoice_id" => $invoice_id, "uid" => $uid, "type" => "upgrade", "rel_id" => intval($upgrade_id), "description" => $upgrade_item_tmp["invoices_item_description"], "amount" => $upgrade_item_tmp["amountdue"], "due_time" => time(), "payment" => $payment];
                        if ($upgrade_item_tmp["item_discount"] && $upgrade_item_tmp["item_discount"] >= 0 && $diff_pricing >= 0) {
                            $invoice_items_data[] = ["invoice_id" => $invoice_id, "uid" => $uid, "type" => "promo", "rel_id" => intval($upgrade_id), "description" => $upgrade_item_tmp["discount_description"] ?? "", "amount" => -$upgrade_item_tmp["item_discount"], "due_time" => time(), "payment" => $payment];
                        }
                    }
                    if (!empty($invoice_items_data[0])) {
                        \think\Db::name("invoice_items")->insertAll($invoice_items_data);
                    }
                }
            }
            if ($flag && !empty($upgrade_ids[0])) {
                $invoice_items_data = ["invoice_id" => $invoice_id, "uid" => $uid, "type" => "discount", "rel_id" => intval($upgrade_ids[0]), "description" => "客戶折扣", "amount" => -$data["saleproducts"], "due_time" => time(), "payment" => $payment];
                if (!empty($invoice_items_data)) {
                    \think\Db::name("invoice_items")->insert($invoice_items_data);
                }
            }
            active_log_final(sprintf("%s#User ID:%d - #Host ID:%d", "可配置项升级成功", $uid, $hid), $uid, 2, $hid);
            \think\Db::commit();
            $res = ["status" => 200, "msg" => "结算成功"];
        } catch (\Exception $e) {
            \think\Db::rollback();
            $res = ["status" => 400, "msg" => lang("CHECKOUT FAIL") . $e->getMessage()];
        }
        if ($res["status"] != 200) {
            return $res;
        }
        if ($total <= 0) {
            $credit_refund = -$total;
            if (configuration("upgrade_down_product_config") && $credit_refund > 0) {
                \think\Db::startTrans();
                try {
                    $invoice_refund = ["uid" => $uid, "create_time" => time(), "due_time" => time(), "subtotal" => $credit_refund, "credit" => "", "total" => $credit_refund, "status" => "Refunded", "payment" => $payment, "type" => "upgrade", "url" => "servicedetail?id=" . $hid];
                    $invoice_refund_id = \think\Db::name("invoices")->insertGetId($invoice_refund);
                    $account1 = ["uid" => $uid, "currency" => $currency, "gateway" => $payment, "create_time" => time(), "pay_time" => time(), "amount_in" => $credit_refund, "fees" => "", "amount_out" => 0, "rate" => 1, "trans_id" => "", "invoice_id" => $invoice_refund_id, "refund" => 0, "description" => "产品'{$product_name}'降级退款,充值至余额"];
                    $aid = \think\Db::name("accounts")->insertGetId($account1);
                    $account2 = ["uid" => $uid, "currency" => $currency, "gateway" => $payment, "create_time" => time(), "pay_time" => time(), "amount_in" => 0, "fees" => "", "amount_out" => $credit_refund, "rate" => 1, "trans_id" => "", "invoice_id" => $invoice_refund_id, "refund" => $aid, "description" => "产品'{$product_name}'降级退款"];
                    \think\Db::name("accounts")->insert($account2);
                    $invoice_refund_item = ["invoice_id" => $invoice_refund_id, "uid" => $uid, "type" => "upgrade", "rel_id" => 0, "description" => $new_description, "amount" => $credit_refund, "due_time" => time(), "payment" => $payment];
                    \think\Db::name("invoice_items")->insert($invoice_refund_item);
                    \think\Db::name("clients")->where("id", $uid)->setInc("credit", $credit_refund);
                    credit_log(["uid" => $uid, "desc" => $credit_refund > 0 ? "降级退款至余额" : "减少余额", "amount" => $credit_refund, "relid" => $invoice_id]);
                    \think\Db::commit();
                } catch (\Exception $e) {
                    \think\Db::rollback();
                }
            } else {
                $invoice_refund = ["uid" => $uid, "create_time" => time(), "due_time" => time(), "paid_time" => time(), "subtotal" => 0, "credit" => "", "total" => 0, "status" => "Paid", "payment" => $payment, "type" => "upgrade", "url" => "servicedetail?id=" . $hid];
                $invoice_refund_id = \think\Db::name("invoices")->insertGetId($invoice_refund);
                $invoice_refund_item = ["invoice_id" => $invoice_refund_id, "uid" => $uid, "type" => "upgrade", "rel_id" => 0, "description" => $new_description, "amount" => 0, "due_time" => time(), "payment" => $payment];
                \think\Db::name("invoice_items")->insert($invoice_refund_item);
            }
            foreach ($upgrade_ids as $upgrade_id) {
                $upgrade_logic->doUpgrade($upgrade_id);
            }
            return ["status" => 200, "msg" => lang("BUY SUCCESS"), "data" => ["orderid" => $orderid, 'invoiceid' => $invoice_refund_id]];
        } else {
            $response_data["invoiceid"] = $invoice_id;
            $response_data["orderid"] = $orderid;
            return ["status" => 200, "data" => $response_data];
        }
    }
    return ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data];
}

/**
 * 过滤升级选项
 * @param $pid
 * @param $configoptions
 * @param $admin
 * @return array
 * @throws \think\db\exception\DataNotFoundException
 * @throws \think\db\exception\ModelNotFoundException
 * @throws \think\exception\DbException
 */
function filterConfigOptions($pid, $configoptions, $admin = false)
{
    $allConfigArr = \think\Db::name("product_config_options")->alias("a")->field("a.*")->leftJoin("product_config_links b", "b.gid=a.gid")->where("b.pid", $pid)->where(function (\think\db\Query $query) use($admin, $configoptions) {
        if (!$admin) {
            $query->where("hidden", 0);
            if ($configoptions) {
                $query->whereIn("a.id", array_keys($configoptions))->whereOr("a.option_type", 3);
            }
        }
    })->order("a.order", "asc")->select()->toArray();
    $configoptions_filter = [];
    if (!empty($allConfigArr[0])) {
        foreach ($allConfigArr as $k => $v) {
            $option_type = $v["option_type"];
            $config_id = $v["id"];
            if (judgeQuantity($option_type)) {
                $qty_minimum = $v["qty_minimum"];
                $qty_maximum = $v["qty_maximum"];
                if ($configoptions[$config_id]) {
                    $qty = $configoptions[$config_id] < $qty_minimum ? $qty_minimum : $configoptions[$config_id];
                    $qty = $qty_maximum < $qty ? $qty_maximum : $qty;
                    $configoptions_filter[$v["id"]] = $qty;
                } else {
                    $configoptions_filter[$v["id"]] = $qty_minimum;
                }
            } else {
                if ($option_type == 3) {
                    $exists_data = \think\Db::name("product_config_options_sub")->where("config_id", $config_id)->where("id", $configoptions[$config_id])->find();
                    if (!empty($exists_data)) {
                        $configoptions_filter[$config_id] = $configoptions[$config_id];
                    } else {
                        $sub_data = \think\Db::name("product_config_options_sub")->where("config_id", $config_id)->order("sort_order asc")->find();
                        if (!empty($sub_data)) {
                            $configoptions_filter[$config_id] = $sub_data["id"];
                        } else {
                            $configoptions_filter[$config_id] = "";
                        }
                    }
                } else {
                    if ($option_type != 5 || $admin) {
                        if ($configoptions[$config_id]) {
                            $exists_data = \think\Db::name("product_config_options_sub")->where("config_id", $config_id)->where("id", $configoptions[$config_id])->find();
                            if (!empty($exists_data)) {
                                $configoptions_filter[$config_id] = $configoptions[$config_id];
                            } else {
                                $sub_data = \think\Db::name("product_config_options_sub")->where("config_id", $config_id)->order("sort_order asc")->find();
                                if (!empty($sub_data)) {
                                    $configoptions_filter[$config_id] = $sub_data["id"];
                                }
                            }
                        } else {
                            $sub_data = \think\Db::name("product_config_options_sub")->where("config_id", $config_id)->order("sort_order asc")->find();
                            if (!empty($sub_data)) {
                                $configoptions_filter[$config_id] = $sub_data["id"];
                            }
                        }
                    }
                }
            }
        }
    }
    return $configoptions_filter;
}

/**
 * 层级联动 补充要删除的配置项
 * @param $hid
 * @param $configOptions
 * @return mixed
 * @throws \think\db\exception\DataNotFoundException
 * @throws \think\db\exception\ModelNotFoundException
 * @throws \think\exception\DbException
 */
function subjoinConfigOptions($hid, $configOptions)
{
    $isLinkageConfig = false;
    $allMemorySubOptionIds = [];
    foreach ($configOptions as $k => $v) {
        $options = \think\Db::name("product_config_options")->where("id", $k)->find();
        $option_type = $options["option_type"];
        // 判断是核心 且是层级联动时 获取对应的核心的所有内存子项
        $tempOptionName = explode('|', $options["option_name"])[0];
        if ($option_type == 20 && $tempOptionName == "cpu_num") {
            $isLinkageConfig = true;
            $allMemorySubOptionIds = \think\Db::name("product_config_options_sub")->where("linkage_pid", $v)->column("id");
        }
    }
    if ($isLinkageConfig) {
        // 获取机器现在的内存配置
        $hostConfigOption = \think\Db::name("host")->alias("h")
            ->field("pco.linkage_pid,pco.linkage_top_pid")
            ->field("pco.option_name as option_name,pco.id as oid,pco.option_type,pcos.option_name as suboption_name,pcos.id as subid,hco.qty,h.billingcycle,h.flag,pco.qty_stage,pco.unit")
            ->leftJoin("host_config_options hco", "h.id = hco.relid")
            ->leftJoin("product_config_options pco", "pco.id = hco.configid")
            ->leftJoin("product_config_options_sub pcos", "pcos.id = hco.optionid")
            ->where("h.id", $hid)
            ->where("pco.option_name", 'like', 'memory%')
            ->find();
        // 判断机器当前旧内存 和升级的核心没有关联时 删除旧内存配置项
        if (!empty($hostConfigOption) && !in_array($hostConfigOption['subid'], $allMemorySubOptionIds)) {
            $configOptions[$hostConfigOption['oid']] = 0;
        }
    }

    return $configOptions;
}

/**
 * 生成升级带宽订单
 * @param $params
 * @return array|string[]
 * @throws \think\db\exception\DataNotFoundException
 * @throws \think\db\exception\ModelNotFoundException
 * @throws \think\exception\DbException
 * @author tuhx
 * @copyright https://www.kkidc.com 2025
 * @version 1.0
 * @modified at 2025/5/13 17:03
 */
function kkyunecs_upgradeBandwidthOrder($params)
{
    $post = input('post.');
    $instance_id = kkyunecs_GetInstanceID($params);
    if (empty($instance_id)) {
        return ["status" => "error", "msg" => "服务器信息错误"];
    }
    if (empty($post['config_options'])) {
        return ["status" => "error", "msg" => "获取升级参数错误"];
    }

    $configOptions = $post['config_options'];
    $bandwidth = 0;
    $optionData = kkyunecs_upgradeBandwidthParamsCheck($configOptions, $params);
    if (empty($optionData['status'])) {
        return ["status" => "error", "msg" => $optionData['msg'] ?? "升级配置不存在"];
    }
    foreach ($configOptions as $key => $value) {
        $bandwidth = $value;
    }
    $insBandwidth = $params['configoptions']['bandwidth'] ?? 0; // 当前实例带宽
    if ($insBandwidth >= $bandwidth) {
        return ["status" => "error", "msg" => "带宽不能小于等于当前带宽"];
    }
    // 检测是否允许升级
    $checkRes = kkyunecs_upgradeBandwidthCheck($instance_id, $bandwidth, $params);
    if (!isset($checkRes["code"]) || $checkRes["code"] != 200) {
        return ["status" => "error", "msg" => $checkRes["msg"] ?? "升级失败"];
    }

    $promo_code = $post["promo_code"] ?? "";
    $percent_value = $post["resource_percent_value"] ?: "";
    $currencyId = 1; // 货币类型
    $payment = \think\Db::name("host")->where("id", $params['hostid'])->value("payment");
    try {
        // 添加升级订单
        $re = upgradeConfigCommon($params['hostid'], $configOptions, $currencyId, false, $promo_code, $payment, true, $percent_value);
        if (!isset($re['status']) || $re['status'] != 200) {
            return ["status" => "error", "msg" => $re['msg'] ?? "提交失败"];
        }
        return ["status" => "success", "msg" => "提交成功，去支付", 'data' => $re['data'] ?? []];
    } catch (\Exception $ex) {
        return ["status" => "error", "msg" => $ex->getMessage()];
    }
}

/**
 * 升级带宽校验
 * @param $instance_id
 * @param $bandwidth
 * @param $params
 * @return array|mixed
 * @author tuhx
 * @copyright https://www.kkidc.com 2025
 * @version 1.0
 * @modified at 2025/5/13 17:04
 */
function kkyunecs_upgradeBandwidthCheck($instance_id, $bandwidth, $params)
{
    $header = ["Content-Type" => "application/json; charset=utf-8", "Identity" => $params["server_username"]];
    $url    = $params["server_host"] . "/api/v1/upgrade/upgrade_bandwidth_check";
    $args   = Sign::BuildRequestArgs([
        'instance_id' => $instance_id,
        'size'        => (int)$bandwidth,
    ], $params["server_password"]);
    return kkyunecs_Curl($url, $args, $header);
}

/**
 * 升级带宽参数校验
 * @param $configOptions
 * @param $params
 * @return array
 * @throws \think\db\exception\DataNotFoundException
 * @throws \think\db\exception\ModelNotFoundException
 * @throws \think\exception\DbException
 * @author tuhx
 * @copyright https://www.kkidc.com 2025
 * @version 1.0
 * @modified at 2025/5/15 11:48
 */
function kkyunecs_upgradeBandwidthParamsCheck($configOptions, $params)
{
    $optionData = [];
    foreach ($configOptions as $key => $value) {
        $field = [
            'pco.option_name,pco.linkage_pid,pco.linkage_top_pid,pco.id as oid,pco.option_type,pco.qty_maximum',
            'pcos.option_name as suboption_name,pcos.id as subid,pri.*,pco.qty_stage,pco.unit',
        ];
        $optionData = \think\Db::name("product_config_options")->alias("pco")
            ->leftJoin("product_config_options_sub pcos", "pcos.config_id = pco.id")
            ->leftJoin("pricing pri", "pri.relid = pcos.id")
            ->field($field)
            ->where("pco.id", $key)
            ->where("pri.type", "configoptions")
            ->find();
        if (empty($optionData)) {
            return ["status" => false, "msg" => "升级配置不存在"];
        }
        $optionName = explode("|", $optionData['option_name']);
        if ($optionName[0] != 'bandwidth') {
            return ["status" => false, "msg" => "升级配置不存在"];
        }
        $insBandwidth = $params['configoptions']['bandwidth'] ?? 0; // 当前实例带宽
        if (empty($insBandwidth)) {
            return ["status" => false, "msg" => "升级配置不存在"];
        }
        $step = $optionData['qty_stage'] <= 0 ? 1 : $optionData['qty_stage'];
        if ($value > $optionData['qty_maximum']) {
            return ["status" => false, "msg" => "带宽不能超过最大值"];
        }
        if ($value < $insBandwidth) {
            return ["status" => false, "msg" => "带宽不能小于当前带宽"];
        }
        if (($value - $insBandwidth) % $step !== 0) {
            return ["status" => false, "msg" => "请输入合理的带宽值"];
        }
    }

    return ["status" => true, "data" => $optionData];
}

/**
 * 生成防护升级订单
 * @param $params
 * @return array|mixed
 * @author linyj
 * @since 2025/5/11
 */
function kkyunecs_upgradeProtectOrder($params)
{
    $post = input('post.');
    $instance_id = kkyunecs_GetInstanceID($params);
    if (empty($instance_id)) {
        return ["status" => "error", "msg" => "服务器信息错误"];
    }
    if (empty($post['config_options'])) {
        return ["status" => "error", "msg" => "获取升级参数错误"];
    }

    $protect = 0;
    $configOptions = $post['config_options'];
    foreach ($configOptions as $key => $value) {
        $optionData = \think\Db::name("product_config_options")->alias("pco")
            ->leftJoin("product_config_options_sub pcos", "pcos.config_id = pco.id")
            ->leftJoin("pricing pri", "pri.relid = pcos.id")
            ->field("pco.linkage_pid,pco.linkage_top_pid")
            ->field("pco.option_name as option_name,pco.id as oid,pco.option_type,pcos.option_name as suboption_name,pcos.id as subid,pri.*,pco.qty_stage,pco.unit")
            ->where("pco.id", $key)
            ->where("pcos.id", $value)
            ->where("pri.type", "configoptions")
            ->find();
        if (empty($optionData)) {
            return ["status" => "error", "msg" => "升级配置不存在"];
        }
        $optionName = explode("|", $optionData['option_name']);
        $subOptionName = explode("|", $optionData['suboption_name']);
        if (empty($optionName[0]) || empty($subOptionName[0])) {
            return ["status" => "error", "msg" => "升级配置不存在"];
        }
        if ($optionName[0] == 'protect') {
            $protect = $subOptionName[0];
        }
    }
    if (empty($protect)) {
        return ["status" => "error", "msg" => "升级配置不存在"];
    }

    // 判断是否能升级
    $insProtect = $params['configoptions']['protect'] ?? 0;
    if ($protect <= $insProtect) {
        return ["status" => "error", "msg" => "请正确选择升级配置"];
    }

    // 检测是否允许升级
    $checkRes = kkyunecs_upgradeProtectCheck($instance_id, $protect, $params);
    if (!isset($checkRes["code"]) || $checkRes["code"] != 200) {
        return ["status" => "error", "msg" => $checkRes["msg"] ?? "升级失败"];
    }

    $promo_code = $post["promo_code"] ?? "";
    $percent_value = $post["resource_percent_value"] ?: "";
    $currencyId = 1; // 货币类型
    // 机器的支付类型：如UserCustom
    $payment = \think\Db::name("host")->where("id", $params['hostid'])->value("payment");

    try {
        // 添加升级订单
        $upgrade_logic = new \app\common\logic\Upgrade();
        $re = upgradeConfigCommon($params['hostid'], $configOptions, $currencyId, false, $promo_code, $payment, true, $percent_value);
        if (!isset($re['status']) || $re['status'] != 200) {
            return ["status" => "error", "msg" => $re['msg'] ?? "提交失败"];
        }
        return ["status" => "success", "msg" => "提交成功，去支付", 'data' => $re['data'] ?? []];
    } catch (\Exception $ex) {
        return ["status" => "error", "msg" => $ex->getMessage()];
    }
}

/**
 * 升级防护校验
 * @param $params
 * @return array|mixed
 * @author linyj
 * @since 2025/5/11
 */
function kkyunecs_upgradeProtectCheck($instance_id, $protect, $params)
{
    $header = ["Content-Type" => "application/json; charset=utf-8", "Identity" => $params["server_username"]];
    $url    = $params["server_host"] . "/api/v1/upgrade/upgrade_protect_check";
    $args   = Sign::BuildRequestArgs([
        'instance_id' => $instance_id,
        'size'        => (int)$protect,
    ], $params["server_password"]);
    return kkyunecs_Curl($url, $args, $header);
}

/**
 * 磁盘扩容升级订单
 * @param $params
 * @return array|mixed
 * @throws \think\db\exception\DataNotFoundException
 * @throws \think\db\exception\ModelNotFoundException
 * @throws \think\exception\DbException
 * @author tuhx
 * @since 2025/5/11
 */
function kkyunecs_upgradeExpandDiskOrder($params)
{
    $post = input('post.');
    $instance_id = kkyunecs_GetInstanceID($params);
    if (empty($instance_id)) {
        return ["status" => "error", "msg" => "服务器信息错误"];
    }
    if (empty($post['config_options']) || empty($post['identity'])) {
        return ["status" => "error", "msg" => "获取升级参数错误"];
    }

    $configOptions = $post['config_options'];
    $optionData = kkyunecs_upgradeExpandDiskParamsCheck($configOptions, $params, $post['identity']);
    if (empty($optionData['status'])) {
        return ["status" => "error", "msg" => $optionData['msg'] ?? "升级配置不存在"];
    }

    // 检测是否允许升级
    $checkRes = kkyunecs_upgradeExpandDiskCheck($instance_id, $post['identity'], $optionData['size'], $params);
    if (!isset($checkRes["code"]) || $checkRes["code"] != 200) {
        return ["status" => "error", "msg" => $checkRes["msg"] ?? "扩容失败"];
    }

    $promo_code = $post["promo_code"] ?? "";
    $percent_value = $post["resource_percent_value"] ?: "";
    $currencyId = 1; // 货币类型
    // 机器的支付类型：如UserCustom
    $payment = \think\Db::name("host")->where("id", $params['hostid'])->value("payment");

    try {
        // 添加升级订单
        $upgrade_logic = new \app\common\logic\Upgrade();
        $re = upgradeConfigCommon($params['hostid'], $configOptions, $currencyId, false, $promo_code, $payment, true, $percent_value);
        if (!isset($re['status']) || $re['status'] != 200) {
            return ["status" => "error", "msg" => $re['msg'] ?? "提交失败"];
        }
        return ["status" => "success", "msg" => "提交成功，去支付", 'data' => $re['data'] ?? []];
    } catch (\Exception $ex) {
        return ["status" => "error", "msg" => $ex->getMessage()];
    }
}

/**
 * 升级磁盘校验
 * @param $instance_id
 * @param $identity
 * @param $size
 * @param $params
 * @return array|mixed
 * @author tuhx
 * @since 2025/5/11
 */
function kkyunecs_upgradeExpandDiskCheck($instance_id, $identity, $size, $params)
{
    $header = ["Content-Type" => "application/json; charset=utf-8", "Identity" => $params["server_username"]];
    $url    = $params["server_host"] . "/api/v1/upgrade/expand_disk_check";
    $args   = Sign::BuildRequestArgs([
        'instance_id'   => $instance_id,
        'disk_identify' => trim($identity),
        'size'          => (int)$size,
    ], $params["server_password"]);
    return kkyunecs_Curl($url, $args, $header);
}

/**
 * 添加磁盘升级订单
 * @param $params
 * @return array|mixed
 * @author linyj
 * @since 2025/5/11
 */
function kkyunecs_addDiskOrder($params)
{
    $post = input('post.');
    $instance_id = kkyunecs_GetInstanceID($params);
    if (empty($instance_id)) {
        return ["status" => "error", "msg" => "服务器信息错误"];
    }
    if (empty($post['config_options'])) {
        return ["status" => "error", "msg" => "获取升级参数错误"];
    }

    $dataDisks = [];
    $configOptions = $post['config_options'];
    foreach ($configOptions as $key => $value) {
        $optionData = \think\Db::name("product_config_options")->alias("pco")
            ->leftJoin("product_config_options_sub pcos", "pcos.config_id = pco.id")
            ->leftJoin("pricing pri", "pri.relid = pcos.id")
            ->field("pco.linkage_pid,pco.linkage_top_pid")
            ->field("pco.option_name as option_name,pco.id as oid,pco.option_type,pcos.option_name as suboption_name,pcos.id as subid,pri.*,pco.qty_stage,pco.unit")
            ->where("pco.id", $key)
            ->where("pcos.id", $value)
            ->where("pri.type", "configoptions")
            ->find();
        if (empty($optionData)) {
            return ["status" => "error", "msg" => "升级配置不存在"];
        }
        $optionName = explode("|", $optionData['option_name']);
        $subOptionName = explode("|", $optionData['suboption_name']);
        if (empty($optionName[0]) || empty($subOptionName[0])) {
            return ["status" => "error", "msg" => "升级配置不存在"];
        }
        if ($optionName[0] == 'data_disks_data') {
            $dataDisks[] = [
                "type" => "SSD",
                'size' => (int)$subOptionName[0],
            ];
        }
    }
    if (empty($dataDisks)) {
        return ["status" => "error", "msg" => "请选择正确的升级配置"];
    }
    if (count($dataDisks) > 1) {
        return ["status" => "error", "msg" => "只支持添加一个数据盘"];
    }
    // 检测是否允许升级
    $checkRes = kkyunecs_addDiskCheck($instance_id, json_encode($dataDisks, 320), $params);
    if (!isset($checkRes["code"]) || $checkRes["code"] != 200) {
        return ["status" => "error", "msg" => $checkRes["msg"] ?? "升级失败"];
    }

    $promo_code = $post["promo_code"] ?? "";
    $percent_value = $post["resource_percent_value"] ?: "";
    $currencyId = 1; // 货币类型
    // 机器的支付类型：如UserCustom
    $payment = \think\Db::name("host")->where("id", $params['hostid'])->value("payment");

    try {
        // 添加升级订单
        $upgrade_logic = new \app\common\logic\Upgrade();
        $re = upgradeConfigCommon($params['hostid'], $configOptions, $currencyId, false, $promo_code, $payment, true, $percent_value);
        if (!isset($re['status']) || $re['status'] != 200) {
            return ["status" => "error", "msg" => $re['msg'] ?? "提交失败"];
        }
        return ["status" => "success", "msg" => "提交成功，去支付", 'data' => $re['data'] ?? []];
    } catch (\Exception $ex) {
        return ["status" => "error", "msg" => $ex->getMessage()];
    }
}

/**
 * 分配内网IP
 * @param $params
 * @return array|string
 * @author emin
 */
function kkyunecs_AddIntranetIp($params)
{
    $instance_id = kkyunecs_GetInstanceID($params);
    if (empty($instance_id)) {
        return '产品参数错误';
    }
    $header = ["Content-Type" => "application/json; charset=utf-8", "Identity" => $params["server_username"]];
    $url    = $params["server_host"] . "/api/v1/upgrade/add_intranet_ip";
    $args   = Sign::BuildRequestArgs([
        'instance_id' => $instance_id,
    ], $params["server_password"]);

    $res = kkyunecs_Curl($url, $args, $header);
    kkyunecs_writeLog($res);
    if (isset($res["code"]) && $res["code"] == 200) {
        return ["status" => "success", "msg" => "内网IP分配成功"];
    } else {
        return "内网IP分配失败，原因：" . (isset($res["msg"]) ? $res["msg"] : "未知错误");
    }
}

/**
 * 添加磁盘校验
 * @param $params
 * @return array|mixed
 * @author linyj
 * @since 2025/5/11
 */
function kkyunecs_addDiskCheck($instance_id, $disk, $params)
{
    $header = ["Content-Type" => "application/json; charset=utf-8", "Identity" => $params["server_username"]];
    $url    = $params["server_host"] . "/api/v1/upgrade/add_disk_check";
    $args   = Sign::BuildRequestArgs([
        'instance_id' => $instance_id,
        'disks'       => $disk,
    ], $params["server_password"]);
    return kkyunecs_Curl($url, $args, $header);
}

/**
 * 磁盘列表
 * @param $params
 * @return array|mixed|string|string[]
 * @author tuhx
 * @copyright https://www.kkidc.com 2025
 * @version 1.0
 * @modified at 2025/5/19 10:38
 */
function kkyunecs_diskList($params, $check = true)
{
    $vserverid = kkyunecs_GetInstanceID($params);
    if (empty($vserverid)) {
        return ["status" => "error", "msg" => "实例不存在"];
    }
    $post   = input('post.');
    $param  = [
        'page'          => (int)$post['page'] ?? 1,
        'page_num'      => 2,// 魔方财务暂时只支持1个系统盘和1个数据盘
        'instance_id'   => $vserverid,
        'disk_identity' => $post['disk_identity'] ?? '',
    ];
    $header = ["Content-Type" => "application/json; charset=utf-8", "Identity" => $params["server_username"]];
    $url    = $params["server_host"] . "/api/v1/disk/list";
    $args   = Sign::BuildRequestArgs($param, $params["server_password"]);
    $result = kkyunecs_Curl($url, $args, $header);
    if (isset($result['code']) && $result['code'] == 200) {
        $pager     = "";
        $result['data']['total'] = min($result['data']['total'], 2);
        $totalPage = ceil($result['data']['total'] / 10);
        for ($i = 1; $i <= $totalPage; $i++) {
            $active = $i == $result['data']['page'] ? 'active' : '';
            $pager  .= "<li class='page-item {$active}'><a class='page-link' href='javascript:;' data-page='{$i}'>{$i}</a></li>";
        }

        $result['status']        = "success";
        $result['data']['pager'] = $pager;
        foreach ($result['data']['list'] as &$v) {
            $v['can_operate'] = true;
            if ($check) {
                [$dataDiskCount, $diskSize] = kkyunecs_getLocalDiskData($params, $v['disk_property']);
                if (($v['disk_property'] == 2 && $dataDiskCount == 0) || $diskSize != $v['disk_size']) {
                    $v['can_operate'] = false;
                }
            }
        }
        return $result;
    } else {
        $errorMessage = $result["msg"] ?? "";
        return ["status" => "error", "msg" => "磁盘列表获取失败：" . $errorMessage];
    }
}

/**
 * 磁盘信息
 * @param $params
 * @param $disk_identity
 * @return array|mixed|string
 * @author tuhx
 * @copyright https://www.kkidc.com 2025
 * @version 1.0
 * @modified at 2025/5/19 15:49
 */
function kkyunecs_diskInfo($params, $disk_identity)
{
    $vserverid = kkyunecs_GetInstanceID($params);
    if (empty($vserverid)) {
        return "产品参数错误";
    }
    $param = [
        'instance_id' => $vserverid,
        'disk_identity' => $disk_identity,
    ];
    $header = ["Content-Type" => "application/json; charset=utf-8", "Identity" => $params["server_username"]];
    $url = $params["server_host"] . "/api/v1/disk/get_instance_disk";
    $args = Sign::BuildRequestArgs($param, $params["server_password"]);
    return kkyunecs_Curl($url, $args, $header);
}

/**
 * 磁盘扩容参数校验
 * @param $configOptions
 * @param $params
 * @param $identity
 * @return array
 * @throws \think\db\exception\DataNotFoundException
 * @throws \think\db\exception\ModelNotFoundException
 * @throws \think\exception\DbException
 * @author tuhx
 * @copyright https://www.kkidc.com 2025
 * @version 1.0
 * @modified at 2025/5/19 15:49
 */
function kkyunecs_upgradeExpandDiskParamsCheck($configOptions, $params, $identity)
{
    // 获取磁盘信息
    $diskRes = kkyunecs_diskInfo($params, $identity);
    if (!isset($diskRes["code"]) || $diskRes["code"] != 200) {
        return ["status" => false, "msg" => $diskRes["msg"] ?? "磁盘信息不存在"];
    }
    $diskInfo = $diskRes['data'];
    if (empty($diskInfo['disk_property']) || empty($diskInfo['disk_size'])) {
        return ["status" => false, "msg" => $diskRes["msg"] ?? "磁盘信息不存在"];
    }
    [$dataDiskCount, $diskSize] = kkyunecs_getLocalDiskData($params, $diskInfo['disk_property']);
    if ($diskInfo['disk_property'] == 2 && $dataDiskCount == 0) {
        return ["status" => "error", "msg" => "暂无可升级的磁盘"];
    }
    if ($diskInfo['disk_size'] != $diskSize) {
        return ["status" => "error", "msg" => "暂无可升级的磁盘"];
    }

    $optionData = [];
    foreach ($configOptions as $key => $value) {
        $optionData = \think\Db::name("product_config_options")->alias("pco")
            ->leftJoin("product_config_options_sub pcos", "pcos.config_id = pco.id")
            ->leftJoin("pricing pri", "pri.relid = pcos.id")
            ->field("pco.linkage_pid,pco.linkage_top_pid")
            ->field("pco.option_name as option_name,pco.id as oid,pco.option_type,pcos.option_name as suboption_name,pcos.id as subid,pri.*,pco.qty_stage,pco.unit")
            ->where("pco.id", $key)
            ->where("pcos.id", $value)
            ->where("pri.type", "configoptions")
            ->find();
        if (empty($optionData)) {
            return ["status" => "error", "msg" => "升级配置不存在"];
        }
        $optionName = explode("|", $optionData['option_name']);
        $subOptionName = explode("|", $optionData['suboption_name']);
        if (empty($optionName[0]) || empty($subOptionName[0])) {
            return ["status" => "error", "msg" => "升级配置不存在"];
        }
        if ($diskInfo['disk_property'] == 1 && $optionName[0] == 'system_disk_data') {
            $size = $subOptionName[0];
        }
        if ($diskInfo['disk_property'] == 2 && $optionName[0] == 'data_disks_data') {
            $size = $subOptionName[0];
        }
    }
    if (!isset($size)) {
        return ["status" => false, "msg" => "升级配置不存在"];
    }

    // 判断是否能升级
    if ($size <= $diskInfo['disk_size']) {
        return ["status" => false, "msg" => "请正确选择升级配置"];
    }

    return ["status" => true, 'data' => $optionData, 'size' => $size];
}

/**
 * 系统盘标识
 * @param $params
 * @return mixed|string
 * @author tuhx
 * @copyright https://www.kkidc.com 2025
 * @version 1.0
 * @modified at 2025/5/21 10:32
 */
function kkyunecs_getSystemDiskId($params)
{
    $res = kkyunecs_diskList($params, false);
    if (empty($res) || $res['status'] != 'success' || empty($res['data']) || empty($res['data']['list'])) {
        return '';
    }
    $list = $res['data']['list'];
    foreach ($list as $disk) {
        if ($disk['disk_property'] == 1) {
            return $disk['disk_identity'];
        }
    }
    return '';
}

/**
 * 数据盘标识
 * @param $params
 * @return mixed|string
 * @author tuhx
 * @copyright https://www.kkidc.com 2025
 * @version 1.0
 * @modified at 2025/5/21 10:32
 */
function kkyunecs_getDataDiskId($params)
{
    $res = kkyunecs_diskList($params, false);
    if (empty($res) || $res['status'] != 'success' || empty($res['data']) || empty($res['data']['list'])) {
        return '';
    }
    $list = $res['data']['list'];
    foreach ($list as $disk) {
        if ($disk['disk_property'] == 2) {
            return $disk['disk_identity'];
        }
    }
    return '';
}

/**
 * 获取本地数据盘数量
 * @param $params
 * @param int $diskProperty
 * @return array
 * @throws \think\db\exception\DataNotFoundException
 * @throws \think\db\exception\ModelNotFoundException
 * @throws \think\exception\DbException
 * @author tuhx
 * @copyright https://www.kkidc.com 2025
 * @version 1.0
 * @modified at 2025/5/23 11:46
 */
function kkyunecs_getLocalDiskData($params, $diskProperty = 1)
{
    // 获取当前实例配置信息
    $field = [
        'hco.configid,hco.optionid,hco.qty',
        'pco.linkage_pid,pco.linkage_top_pid,pco.option_name as option_name,pco.id as oid,pco.option_type,pco.qty_maximum',
        'pcos.option_name as suboption_name,pcos.id as subid,h.billingcycle,h.flag,pri.*,pco.qty_stage,pco.unit',
    ];
    $insConfigOption = \think\Db::name("host")->alias("h")
        ->field($field)
        ->leftJoin("host_config_options hco", "h.id = hco.relid")
        ->leftJoin("product_config_options pco", "pco.id = hco.configid")
        ->leftJoin("product_config_options_sub pcos", "pcos.id = hco.optionid")
        ->leftJoin("pricing pri", "pri.relid = pcos.id")
        ->where("h.id", $params['hostid'])
        ->where("h.uid", $params['uid'])
        ->where("pri.type", "configoptions")
        ->select()
        ->toArray();
    $dataDiskCount = $diskSize = 0;
    foreach( $insConfigOption as $value) {
        $optionName = isset($value['option_name']) ? explode('|', $value['option_name']) : [];
        if (empty($optionName[0])) {
            continue;
        }
        if ($diskProperty == 1 && $optionName[0] == "system_disk_data") {
            $subOptionName = isset($value['suboption_name']) ? explode('|', $value['suboption_name']) : [];
            if (isset($subOptionName[0]) && $subOptionName[0] > 0) {
                $diskSize = intval($subOptionName[0]);
            }
        }
        if ($diskProperty == 2 && $optionName[0] == "data_disks_data") {
            $subOptionName = isset($value['suboption_name']) ? explode('|', $value['suboption_name']) : [];
            if (isset($subOptionName[0]) && $subOptionName[0] > 0) {
                $dataDiskCount++;
                $diskSize = intval($subOptionName[0]);
            }
        }
    }
    return [$dataDiskCount, $diskSize];
}


/**
 * 监控
 * @param $params
 * @return array|mixed|string|string[]
 * @author ly
 * @copyright https://www.kkidc.com 2025
 * @version 1.0
 * @modified at 2025/12/09 16:38
 */
function kkyunecs_getProductMonitoring($params)
{
    $vserverid = kkyunecs_GetInstanceID($params);
    if (empty($vserverid)) {
        return ["status" => "error", "msg" => "实例不存在"];
    }

    $post = input('post.');
    $param = [
        'instance_id' => $vserverid,
        'start_date'  => $post['start_date'] ?? date('Y-m-d H:i:s', strtotime('-1 hour')),
        'end_date'    => $post['end_date'] ?? date('Y-m-d H:i:s', time()),
    ];

    $header = ["Content-Type" => "application/json; charset=utf-8", "Identity" => $params["server_username"]];
    $url    = $params["server_host"] . "/api/v1/instance/monitor";
    $args   = Sign::BuildRequestArgs($param, $params["server_password"]);
    $result = kkyunecs_Curl($url, $args, $header);

    if (isset($result['code']) && $result['code'] == 200) {
        // 处理监控数据
        $monitorData = kkyunecs_dealMonitor($result['data'] ?? []);
        return [
            'status' => 'success',
            'data'   => $monitorData,
            'msg'    => '成功',
        ];
    } else {
        $errorMessage = $result["msg"] ?? "";
        return ["status" => "error", "msg" => "监控数据获取失败：" . $errorMessage];
    }
}

/**
 * 监控数据处理
 * @param $data
 * @return array
 * @author ly
 * @copyright https://www.kkidc.com 2025
 * @version 1.0
 * @modified at 2025/12/09 16:38
 */
function kkyunecs_dealMonitor($data)
{
    $result = $data ?? [];

    foreach ($result as $key => $item) {
        $result[$key]['cpu_used']      = round($item['cpu_used'] ?? 0, 2);
        $result[$key]['network_read']  = round($item['network_read'] ?? 0, 2);
        $result[$key]['network_write'] = round($item['network_write'] ?? 0, 2);
    }

    $return = [
        'cpu'       => [
            [
                'title' => 'CPU使用率',
                'name'  => 'cpu_used',
                'value' => array_column($result, 'cpu_used'),
            ],
        ],
        'disk'      => [
            [
                'title' => '磁盘IO（读）',
                'name'  => 'disk_kbs_read',
                'value' => array_column($result, 'disk_kbs_read'),
            ],
            [
                'title' => '磁盘IO（写）',
                'name'  => 'disk_kbs_write',
                'value' => array_column($result, 'disk_kbs_write'),
            ],
        ],
        'memory'    => [
            [
                'title' => '空闲内存',
                'name'  => 'memory_int_free_kbs',
                'value' => array_column($result, 'memory_int_free_kbs'),
            ],
            [
                'title' => '内存分配',
                'name'  => 'memory_kbs',
                'value' => array_column($result, 'memory_kbs'),
            ],
        ],
        'network'   => [
            [
                'title' => '下载',
                'name'  => 'network_kbs_read',
                'value' => array_column($result, 'network_kbs_read'),
            ],
            [
                'title' => '上传',
                'name'  => 'network_kbs_write',
                'value' => array_column($result, 'network_kbs_write'),
            ],
        ],
        'bandwidth' => [
            [
                'title' => '下载',
                'name'  => 'bps_read',
                'value' => array_column($result, 'bandwidth_read'),
            ],
            [
                'title' => '上传',
                'name'  => 'bps_write',
                'value' => array_column($result, 'bandwidth_write'),
            ],
        ],
    ];

    $interval = ''; //周期
    foreach ($result as $item) {
        $currTime = strtotime($item['timestamp']);
        $return['sample_info'][] = [
            'timestamp' => stripos($item['interval'], 'd') !== false ? date('Y-m-d', $currTime)
                : date('Y-m-d H:i:s', $currTime),
        ];
        $interval = $item['interval'];
    }
    $return['interval'] = $interval;

    return $return;
}
