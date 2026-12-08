<?php

namespace Tests\Fixtures;

use app\common\logic\DcimCloud;
use app\common\logic\RunMap;
use app\common\model\HostModel;
use App\Services\Cron\CronEffects;
use App\Services\Cron\CronTaskContext;
use App\Services\Logic\HostUpstreamBinding;
use App\Support\ThinkDbBridge;

final class CloudTrafficBeforeConfigReads
{
    public function __construct(private readonly CronTaskContext $context) {}

    public function updateDcimCloudHostFlow()
    {
        $time = CronEffects::time();
        $hostQuery = ThinkDbBridge::name('host')->alias('a')->leftJoin('products b', 'a.productid=b.id')->leftJoin('servers c', 'a.serverid=c.id')->where('a.dcimid', '>', 0)->whereIn('a.domainstatus', 'Active,Suspended')->whereRaw('a.nextduedate=0 OR a.nextduedate>?', [$time]);
        HostUpstreamBinding::where($hostQuery, 'a', 'b', 'api_type', 'normal');
        HostUpstreamBinding::where($hostQuery, 'a', 'b', 'type', 'dcimcloud');
        $host_count = $hostQuery->count();
        $pagelimit = 50;
        $dcimcloud_hostflow = intval(CronEffects::configuration('cron_update_dcimcloud_hostflow')) ?? 1;
        $page_sum = ceil($host_count / $pagelimit);
        if ($dcimcloud_hostflow <= 0 || $page_sum < $dcimcloud_hostflow) {
            $dcimcloud_hostflow = 1;
        }
        $hostQuery = ThinkDbBridge::name('host')->alias('a')->field('a.id,a.uid,a.serverid,a.dcimid,a.regdate,a.domainstatus,a.suspendreason,c.hostname,c.username,c.password,c.secure,c.port,c.accesshash')->leftJoin('products b', 'a.productid=b.id')->leftJoin('servers c', 'a.serverid=c.id')->where('a.dcimid', '>', 0)->whereIn('a.domainstatus', 'Active,Suspended')->whereRaw('a.nextduedate=0 OR a.nextduedate>?', [$time])->page($dcimcloud_hostflow, $pagelimit);
        HostUpstreamBinding::where($hostQuery, 'a', 'b', 'api_type', 'normal');
        HostUpstreamBinding::where($hostQuery, 'a', 'b', 'type', 'dcimcloud');
        $host = $hostQuery->select()->toArray();
        $page = $dcimcloud_hostflow + 1;
        CronEffects::updateConfiguration('cron_update_dcimcloud_hostflow', $page);
        $dcimcloud = new DcimCloud;
        $dcimcloud->is_admin = true;
        $serverid = array_unique(array_column($host, 'serverid'));
        $token = [];
        foreach ($serverid as $k => $v) {
            $dcimcloud->setUrl($v);
            $access_token = $dcimcloud->login();
            if (! empty($access_token)) {
                $token[$v] = $access_token;
            }
        }
        $host_obj = new \app\common\logic\Host;
        $data = [];
        $host_status = [];
        foreach ($host as $v) {
            if (! empty($token[$v['serverid']])) {
                $url = $v['secure'] == 1 ? 'https://' : 'http://';
                $url .= $v['hostname'];
                if (! empty($v['port'])) {
                    $url .= ':'.$v['port'];
                }
                $host_status[$v['id']]['domainstatus'] = $v['domainstatus'];
                $host_status[$v['id']]['suspendreason'] = $v['suspendreason'];
                $data[$v['id']] = ['url' => $url.'/v1/net_info?host_id='.$v['dcimid'], 'data' => [], 'header' => ['access-token: '.$token[$v['serverid']]]];
            }
        }
        $res = CronEffects::batch_curl($data, 'GET', 300);
        foreach ($res as $k => $v) {
            if ($v['status'] == 200 && $v['http_code'] == 200 && ! empty($v['data']['meta'])) {
                if ($v['data']['meta']['traffic_quota'] != 0) {
                    $v['data']['meta']['traffic_quota'] += $v['data']['meta']['tmp_traffic'];
                }
                $update['bwlimit'] = \intval($v['data']['meta']['traffic_quota']);
                $usage = 0;
                if ($v['data']['meta']['traffic_type'] == 1) {
                    $usage = round($v['data']['info']['30_day']['accept'] / pow(1024, 3), 2);
                } elseif ($v['data']['meta']['traffic_type'] == 2) {
                    $usage = round($v['data']['info']['30_day']['send'] / pow(1024, 3), 2);
                } elseif ($v['data']['meta']['traffic_type'] == 3) {
                    $usage = round($v['data']['info']['30_day']['total'] / pow(1024, 3), 2);
                }
                $update['bwusage'] = $usage;
                $update['lastupdate'] = CronEffects::time();
                ThinkDbBridge::name('host')->where('id', $k)->update($update);
                if ($host_status[$k]['domainstatus'] == 'Active' && $v['data']['info']['30_day']['float'] > 100) {
                    $host_obj->is_admin = true;
                    $result = $host_obj->suspend($k, 'flow', '流量使用超额');
                    $logic_run_map = new RunMap;
                    $model_host = new HostModel;
                    $data_i = [];
                    $data_i['host_id'] = $k;
                    $data_i['active_type_param'] = [$k, 'flow', '流量使用超额', 0];
                    $is_zjmf = $model_host->isZjmfApi($data_i['host_id']);
                    if ($result['status'] == 200) {
                        $data_i['description'] = " 流量使用超额 - 暂停 Host ID:{$data_i['host_id']}的产品成功";
                        if ($is_zjmf) {
                            $logic_run_map->saveMap($data_i, 1, 400, 2);
                        }
                        if (! $is_zjmf) {
                            $logic_run_map->saveMap($data_i, 1, 100, 2);
                        }
                    } else {
                        $data_i['description'] = " 流量使用超额 - 暂停 Host ID:{$data_i['host_id']}的产品失败：{$result['msg']}";
                        if ($is_zjmf) {
                            $logic_run_map->saveMap($data_i, 0, 400, 2);
                        }
                        if (! $is_zjmf) {
                            $logic_run_map->saveMap($data_i, 0, 100, 2);
                        }
                    }
                }
                if ($host_status[$k]['domainstatus'] == 'Suspended' && $v['data']['info']['30_day']['float'] < 100 && (explode('-', $host_status[$k]['suspendreason'])[0] == '用量超额' || explode('-', $host_status[$k]['suspendreason'])[0] == 'flow')) {
                    $host_obj->is_admin = true;
                    $result = $host_obj->unsuspend($k);
                    $logic_run_map = new RunMap;
                    $model_host = new HostModel;
                    $data_i = [];
                    $data_i['host_id'] = $k;
                    $data_i['active_type_param'] = [$k, 0, '', 0];
                    $is_zjmf = $model_host->isZjmfApi($data_i['host_id']);
                    if ($result['status'] == 200) {
                        $data_i['description'] = " 满足超额解除暂停条件 - 解除暂停 Host ID:{$data_i['host_id']}的产品成功";
                        if ($is_zjmf) {
                            $logic_run_map->saveMap($data_i, 1, 400, 3);
                        }
                        if (! $is_zjmf) {
                            $logic_run_map->saveMap($data_i, 1, 100, 3);
                        }
                    } else {
                        $data_i['description'] = " 满足超额解除暂停条件 - 解除暂停 Host ID:{$data_i['host_id']}的产品失败：{$result['msg']}";
                        if ($is_zjmf) {
                            $logic_run_map->saveMap($data_i, 0, 400, 3);
                        }
                        if (! $is_zjmf) {
                            $logic_run_map->saveMap($data_i, 0, 100, 3);
                        }
                    }
                }
            }
        }
    }

    public function dcimCloudFlowCls()
    {
        $time = CronEffects::time();
        $date = CronEffects::date('Y-m-d');
        $month = CronEffects::date('Y-m-01');
        $today = CronEffects::strtotime(CronEffects::date('Y-m-d 00:00:00'));
        $hostQuery = ThinkDbBridge::name('host')->alias('a')->field('a.id,a.productid,a.dcimid,a.domainstatus,a.regdate,a.nextduedate,c.secure,c.hostname,c.username,c.password,c.port,c.accesshash,d.bill_type,d.flow_remind,e.percent,e.send_email')->leftJoin('products b', 'a.productid=b.id')->leftJoin('servers c', 'a.serverid=c.id')->leftJoin('dcim_servers d', 'a.serverid=d.serverid')->leftJoin('dcim_percent e', 'a.id=e.hostid')->where('a.dcimid', '>', 0)->whereRaw('a.domainstatus="Active" OR a.domainstatus="Suspended"')->whereRaw('a.nextduedate=0 OR a.nextduedate>?', [$time]);
        HostUpstreamBinding::where($hostQuery, 'a', 'b', 'api_type', 'normal');
        HostUpstreamBinding::where($hostQuery, 'a', 'b', 'type', 'dcimcloud');
        $host = $hostQuery->select()->toArray();
        $dcimcloud = new DcimCloud;
        $dcimcloud->is_admin = true;
        $config_option_ids = [];
        $options = [];
        foreach ($host as $v) {
            $dcimcloud->setUrlByServer($v);
            if (! isset($config_option_ids[$v['productid']])) {
                $gids = ThinkDbBridge::name('product_config_links')->where('pid', $v['productid'])->column('gid');
                if (empty($gids)) {
                    $config_option_ids[$v['productid']] = 0;
                } else {
                    $config_option_ids[$v['productid']] = ThinkDbBridge::name('product_config_options')->whereIn('gid', $gids)->whereLike('option_name', 'traffic_bill_type|%')->value('id') ?? 0;
                }
            }
            $traffic_bill_type_config_options = [];
            if (! empty($config_option_ids[$v['productid']])) {
                $optionid = ThinkDbBridge::name('host_config_options')->where('relid', $v['id'])->where('configid', $config_option_ids[$v['productid']])->value('optionid');
                if (! empty($optionid)) {
                    if (isset($options[$optionid])) {
                        $traffic_bill_type_config_options = $options[$optionid];
                    } else {
                        $traffic_bill_type_config_options = ThinkDbBridge::name('product_config_options_sub')->where('id', $optionid)->value('option_name');
                        $traffic_bill_type_config_options = explode('|', $traffic_bill_type_config_options);
                        $traffic_bill_type_config_options = $traffic_bill_type_config_options[0];
                        $options[$optionid] = $traffic_bill_type_config_options;
                    }
                }
            }
            if ($traffic_bill_type_config_options == 'last_30days') {
                $diff = $today - $v['regdate'];
                $diff = floor($diff / 24 / 3600 / 30) - 1;
                $i = $diff >= 1 ? $diff : 1;
                $max = $i + 30;
                while ($i < $max) {
                    $target = CronEffects::date('Y-m-d', CronEffects::strtotime(CronEffects::date('Y-m-d', $v['regdate']).' +'.$i.' month'));
                    if ($target == $date) {
                        $result = $dcimcloud->resetFlow($v['id'], $v['dcimid'], $v['nextduedate'], $v['domainstatus']);
                        $logic_run_map = new RunMap;
                        $data_i = [];
                        $data_i['host_id'] = $v['id'];
                        $data_i['active_type_param'] = [$v, $v['id'], $v['dcimid'], $v['nextduedate'], $v['domainstatus']];
                        if ($result['status'] == 200) {
                            $data_i['description'] = "魔方云流量 - 周期重置 Host ID:{$data_i['host_id']}的产品成功";
                            $logic_run_map->saveMap($data_i, 1, 100, 8);
                            $this->context->audit(8, 8, 1, $v['id']);
                            $logic_run_map->cronSuccess(CronEffects::time(), 8, $v['id']);
                        } else {
                            $data_i['description'] = "魔方云流量 - 周期重置 Host ID:{$data_i['host_id']}的产品失败：{$result['msg']}";
                            $logic_run_map->saveMap($data_i, 0, 100, 8);
                            $this->context->audit(8, 8, 0, $v['id']);
                        }
                    }
                    $i++;
                }
            } else {
                if ($date == $month) {
                    $result = $dcimcloud->resetFlow($v['id'], $v['dcimid'], $v['nextduedate'], $v['domainstatus']);
                    $logic_run_map = new RunMap;
                    $data_i = [];
                    $data_i['host_id'] = $v['id'];
                    $data_i['active_type_param'] = [$v, $v['id'], $v['dcimid'], $v['nextduedate'], $v['domainstatus']];
                    if ($result['status'] == 200) {
                        $data_i['description'] = "魔方云流量 - 自然月重置 Host ID:{$data_i['host_id']}的产品成功";
                        $logic_run_map->saveMap($data_i, 1, 100, 8);
                        $this->context->audit(8, 8, 1, $v['id']);
                        $logic_run_map->cronSuccess(CronEffects::time(), 8, $v['id']);
                    } else {
                        $data_i['description'] = "魔方云流量 - 自然月重置 Host ID:{$data_i['host_id']}的产品失败：{$result['msg']}";
                        $logic_run_map->saveMap($data_i, 0, 100, 8);
                        $this->context->audit(8, 8, 0, $v['id']);
                    }
                }
            }
        }
        unset($config_option_ids);
        unset($options);
    }
}
